<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\ClientPersonInvited;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientPersonInviter;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * PL-6X.2 Team: a client person invites a colleague of the SAME brand (rulings 2 to 5 of 2026-12-06).
 *
 * One transaction holding the brand row lock (the same lock the agency's add and remove take, in the same order: brand, then person), so
 * two people inviting the same address, or the 25th and 26th colleague, or one person's 10th and 11th invitation, are serialised and the
 * counts below are exact. The inviter is re-read under a shared lock first: a person removed a moment ago can invite nobody.
 *
 * Refusals never say where else an address is known: an address already on THIS brand (in any state, removed included), the inviter's own
 * address and an address over the per-day limit across all brands are ONE answer, `team_cannot_add`. The mail carries no typed name.
 * A client can neither resend nor remove: only the agency can. Audit payloads: ids only.
 */
final class ClientTeamService
{
    public const NOT_FOUND = 404;

    public function __construct(private readonly BrandPortalAddress $addresses) {}

    /**
     * The people of the brand a client person may see: invited and active ones, never a removed one.
     *
     * @return Collection<int, ClientPerson>
     */
    public function list(ClientPerson $person): Collection
    {
        return ClientPerson::query()->withoutGlobalScopes()
            ->where('brand_id', $person->brand_id)
            ->whereIn('status', [ClientPerson::STATUS_INVITED, ClientPerson::STATUS_ACTIVE])
            ->whereNull('erased_at')
            ->orderBy('id')
            ->get();
    }

    /** @return list<int> ids of the people in the list that were added by a client person */
    public function addedByClient(ClientPerson $person): array
    {
        return array_values(ClientPersonInviter::query()->withoutGlobalScopes()->where('brand_id', $person->brand_id)->pluck('client_person_id')->map(static fn ($id): int => (int) $id)->all());
    }

    /** @throws ClientAccessViolation */
    public function invite(ClientPerson $inviter, string $name, string $email): ClientPerson
    {
        $normalised = ClientEmail::normalise($email);
        $name = trim($name);
        if ($normalised === null || $name === '' || mb_strlen($name) > 160) {
            throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'team_invalid', 'Check the name and the email address.');
        }

        return DB::transaction(function () use ($inviter, $name, $email, $normalised): ClientPerson {
            $brand = Brand::withTrashed()->whereKey($inviter->brand_id)->lockForUpdate()->first();
            if ($brand === null || $brand->trashed()) {
                throw self::notFound();
            }
            $this->live($inviter);

            $max = (int) config('portal.team.max_people');
            $people = ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)
                ->whereIn('status', [ClientPerson::STATUS_INVITED, ClientPerson::STATUS_ACTIVE])->count();
            if ($people >= $max) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'team_full', 'This team is full. Ask your agency to add more people.');
            }

            $since = now()->subDay();
            $mine = ClientPersonInviter::query()->withoutGlobalScopes()->where('invited_by_client_person_id', $inviter->id)->where('created_at', '>=', $since)->count();
            $theBrands = ClientPersonInviter::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('created_at', '>=', $since)->count();
            if ($mine >= (int) config('portal.team.invites_per_person_day') || $theBrands >= (int) config('portal.team.invites_per_brand_day')) {
                throw self::tooMany();
            }

            // One answer for "already on this brand (in any state)", "your own address" and (below) "too many to this address".
            $listed = ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('email_normalized', $normalised)->exists();
            if ($listed) {
                throw self::cannotAdd();
            }

            // Counters in the cache, hit LAST and compared with the count the hit returns (atomic), so two brands cannot both slip under.
            $agencyHits = RateLimiter::hit('portal:team:agency:'.$brand->agency_id, 86400);
            if ($agencyHits > (int) config('portal.team.invites_per_agency_day')) {
                throw self::tooMany();
            }
            $addressHits = RateLimiter::hit('portal:team:address:'.hash('sha256', $normalised), 86400);
            if ($addressHits > (int) config('portal.team.invites_per_address_day')) {
                throw self::cannotAdd();
            }

            $this->addresses->ensure($brand);
            $person = ClientPerson::query()->create([
                'agency_id' => $brand->agency_id,
                'brand_id' => $brand->id,
                'name' => $name,
                'email' => trim($email),
                'email_normalized' => $normalised,
                'status' => ClientPerson::STATUS_INVITED,
                'invited_at' => now(),
                'added_by_user_id' => null,
            ]);
            ClientPersonInviter::query()->create([
                'agency_id' => $brand->agency_id,
                'brand_id' => $brand->id,
                'client_person_id' => $person->id,
                'invited_by_client_person_id' => $inviter->id,
            ]);

            Audit::log(
                action: AuditAction::ClientTeamInvited,
                actor: $inviter,
                actorType: 'client_person',
                subject: $person,
                agencyId: $brand->agency_id,
                // Literal keys on purpose (AuditPayloadKeysGuardTest reads them statically): ids only.
                metadata: ['client_person' => $person->ulid, 'invited_by' => $inviter->ulid, 'brand' => $brand->ulid],
            );

            DB::afterCommit(static fn () => event(new ClientPersonInvited($person->id, false, true)));
            $brandId = $brand->id;
            $personUlid = $person->ulid;
            DB::afterCommit(static fn () => app(ClientTeamFilesNotifier::class)->teamPersonAdded($brandId, $personUlid));

            return $person;
        });
    }

    public static function notFound(): ClientAccessViolation
    {
        return new ClientAccessViolation(self::NOT_FOUND, 'not_found', 'Not found.');
    }

    /** The inviter, read again under a shared lock (as the questionnaire does): removed, erased or moved means the fixed 404. */
    private function live(ClientPerson $inviter): void
    {
        try {
            app(QuestionnaireService::class)->livePerson($inviter);
        } catch (QuestionnaireRefused) {
            throw self::notFound();
        }
    }

    private static function cannotAdd(): ClientAccessViolation
    {
        return new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'team_cannot_add', 'We could not add that address. Check it, or ask your agency.');
    }

    private static function tooMany(): ClientAccessViolation
    {
        return new ClientAccessViolation(Response::HTTP_TOO_MANY_REQUESTS, 'team_too_many_invitations', 'Too many invitations just now. Try again tomorrow, or ask your agency.');
    }
}
