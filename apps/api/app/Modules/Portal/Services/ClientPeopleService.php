<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Models\ClientAdDraft;
use App\Modules\Editing\Services\EditingCommentScope;
use App\Modules\Erasure\ClientPeople\ClientPersonAuditScrub;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Events\ClientPersonInvited;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientLoginCode;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Services\QuestionnairePersonScrub;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The agency side of client access (PL-4.1): add, resend, remove access, restore access, delete person.
 *
 * Every write runs in one transaction holding the brand row lock (so two staff members adding the same address, or one
 * removing while another restores, are serialised). Mail is announced with an event AFTER COMMIT, carrying ids only. Audit
 * payloads are literal arrays of ids and enum words.
 */
final class ClientPeopleService
{
    public function __construct(private readonly BrandPortalAddress $addresses) {}

    public function add(Agency $agency, Brand $brand, User $actor, string $name, string $email): ClientPerson
    {
        $this->assertBrandOpen($brand);
        $normalised = ClientEmail::normalise($email);
        $name = trim($name);
        if ($normalised === null || $name === '' || mb_strlen($name) > 160) {
            throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'client_person.invalid', 'Check the name and the email address.');
        }
        $this->throttleInvitations($agency, $brand);

        $person = DB::transaction(function () use ($agency, $brand, $actor, $name, $email, $normalised): ClientPerson {
            $this->lockBrand($brand);

            $existing = ClientPerson::query()
                ->where('brand_id', $brand->id)
                ->where('email_normalized', $normalised)
                ->first();
            if ($existing !== null) {
                throw new ClientAccessViolation(
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    'client_person.already_listed',
                    'This person is already on the list.',
                    ['status' => $existing->status, 'client_person' => $existing->ulid],
                );
            }

            $this->addresses->ensure($brand);

            $person = ClientPerson::query()->create([
                'agency_id' => $agency->id,
                'brand_id' => $brand->id,
                'name' => $name,
                'email' => trim($email),
                'email_normalized' => $normalised,
                'status' => ClientPerson::STATUS_INVITED,
                'invited_at' => now(),
                'added_by_user_id' => $actor->id,
            ]);

            Audit::log(
                action: AuditAction::ClientPersonAdded,
                actor: $actor,
                subject: $person,
                // Literal keys on purpose (AuditPayloadKeysGuardTest reads them statically): ids only.
                after: ['client_person' => $person->ulid, 'brand' => $brand->ulid],
            );
            Audit::log(
                action: AuditAction::ClientPersonInvitationSent,
                actor: $actor,
                subject: $person,
                after: ['client_person' => $person->ulid],
            );

            DB::afterCommit(static fn () => event(new ClientPersonInvited($person->id, false)));

            return $person;
        });

        return $person;
    }

    public function resend(Agency $agency, Brand $brand, User $actor, ClientPerson $person): ClientPerson
    {
        $this->assertBrandOpen($brand);
        $this->throttleInvitations($agency, $brand);

        return DB::transaction(function () use ($brand, $actor, $person): ClientPerson {
            $this->lockBrand($brand);
            $fresh = ClientPerson::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            if ($fresh->isRemoved()) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'client_person.access_removed', 'This person\'s access was removed. Give access again first.');
            }

            $fresh->forceFill(['invited_at' => now()])->save();
            Audit::log(
                action: AuditAction::ClientPersonInvitationSent,
                actor: $actor,
                subject: $fresh,
                after: ['client_person' => $fresh->ulid],
            );
            DB::afterCommit(static fn () => event(new ClientPersonInvited($fresh->id, true)));

            return $fresh;
        });
    }

    public function removeAccess(Agency $agency, Brand $brand, User $actor, ClientPerson $person): ClientPerson
    {
        return DB::transaction(function () use ($brand, $actor, $person): ClientPerson {
            $this->lockBrand($brand);
            $fresh = ClientPerson::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            if ($fresh->isRemoved()) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'client_person.already_removed', 'Access was already removed.');
            }

            [$sessions, $codes] = $this->endEverything($fresh, 'access_removed');
            $fresh->forceFill([
                'status' => ClientPerson::STATUS_REMOVED,
                'removed_at' => now(),
                'removed_by_user_id' => $actor->id,
            ])->save();

            Audit::log(
                action: AuditAction::ClientPersonAccessRemoved,
                actor: $actor,
                subject: $fresh,
                after: [
                    'client_person' => $fresh->ulid,
                    'brand' => $brand->ulid,
                    'sessions_ended' => $sessions,
                    'codes_voided' => $codes,
                ],
            );

            return $fresh;
        });
    }

    public function restoreAccess(Agency $agency, Brand $brand, User $actor, ClientPerson $person): ClientPerson
    {
        $this->assertBrandOpen($brand);
        $this->throttleInvitations($agency, $brand);

        return DB::transaction(function () use ($brand, $actor, $person): ClientPerson {
            $this->lockBrand($brand);
            $fresh = ClientPerson::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isRemoved()) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'client_person.not_removed', 'This person has access.');
            }

            $was = $fresh->status;
            $fresh->forceFill([
                'status' => ClientPerson::STATUS_INVITED,
                'removed_at' => null,
                'removed_by_user_id' => null,
                'activated_at' => null,
                'invited_at' => now(),
            ])->save();

            Audit::log(
                action: AuditAction::ClientPersonReinvited,
                actor: $actor,
                subject: $fresh,
                after: ['client_person' => $fresh->ulid, 'was_status' => $was],
            );
            DB::afterCommit(static fn () => event(new ClientPersonInvited($fresh->id, true)));

            return $fresh;
        });
    }

    /** Delete person (admin only, ruling 6): the row goes, everything under it goes, the audit rows lose the person's IP. */
    public function delete(Agency $agency, Brand $brand, User $actor, ClientPerson $person): void
    {
        DB::transaction(function () use ($brand, $actor, $person): void {
            $this->lockBrand($brand);
            $fresh = ClientPerson::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isRemoved()) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'client_person.remove_access_first', 'Remove access before deleting the person.');
            }

            $this->endEverything($fresh, 'person_deleted');
            ClientPersonAuditScrub::run($fresh->id);
            QuestionnairePersonScrub::run($fresh);   // PL-6X.1: the person's own contact row inside a questionnaire answer
            // PL-8, RQ14: the person's UNSUBMITTED drafts (decisions and comments) go; submitted ones stay with the person column NULL.
            ClientAdDraft::query()->withoutGlobalScopes()->where('client_person_id', $fresh->id)->delete();
            EditingCommentScope::forgetClientDrafts($fresh->id);

            Audit::log(
                action: AuditAction::ClientPersonErased,
                actor: $actor,
                subject: $fresh,
                after: ['client_person' => $fresh->ulid, 'brand' => $brand->ulid],
            );

            // Codes and devices go with the row (ON DELETE CASCADE).
            $fresh->delete();
        });
    }

    /**
     * Sessions deleted, devices revoked, live codes voided. Returns [sessions ended, codes voided].
     *
     * @return array{0: int, 1: int}
     */
    public function endEverything(ClientPerson $person, string $reason): array
    {
        $ids = DB::table('client_devices')
            ->where('client_person_id', $person->id)
            ->whereNull('revoked_at')
            ->whereNotNull('session_id')
            ->pluck('session_id')
            ->all();
        $sessions = $ids === [] ? 0 : DB::table('portal_sessions')->whereIn('id', $ids)->delete();

        DB::table('client_devices')
            ->where('client_person_id', $person->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoke_reason' => $reason, 'session_id' => null]);

        $codes = ClientLoginCode::query()
            ->where('client_person_id', $person->id)
            ->whereNull('consumed_at')
            ->whereNull('voided_at')
            ->update(['voided_at' => now()]);

        return [$sessions, $codes];
    }

    public static function portalOf(Brand $brand): ?BrandPortal
    {
        return BrandPortal::query()->where('brand_id', $brand->id)->first();
    }

    private function lockBrand(Brand $brand): void
    {
        Brand::withTrashed()->whereKey($brand->id)->lockForUpdate()->first();
    }

    private function assertBrandOpen(Brand $brand): void
    {
        if ($brand->trashed()) {
            throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'client_person.brand_archived', 'This brand is archived.');
        }
    }

    /** 30 invitation mails per brand per hour, 300 per agency per day (a runaway loop or a pasted list cannot flood a mailbox). */
    private function throttleInvitations(Agency $agency, Brand $brand): void
    {
        $brandKey = 'portal:invite:brand:'.$brand->id;
        $agencyKey = 'portal:invite:agency:'.$agency->id;
        if (RateLimiter::tooManyAttempts($brandKey, 30) || RateLimiter::tooManyAttempts($agencyKey, 300)) {
            throw new ClientAccessViolation(Response::HTTP_TOO_MANY_REQUESTS, 'client_person.too_many_invitations', 'Too many invitations just now. Try again later.');
        }
        RateLimiter::hit($brandKey, 3600);
        RateLimiter::hit($agencyKey, 86400);
    }
}
