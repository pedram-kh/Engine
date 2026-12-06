<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\ClientAccessViolation;
use App\Modules\Portal\Services\ClientTeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * PL-6X.2 Team (rulings 3 and 5): the people of the signed-in person's OWN brand (name, e-mail address, state) and the one write, "invite a
 * colleague". With the flag off every answer is the portal's one fixed 404 before the body is looked at. The person is only the signed-in one;
 * the brand is theirs and never a parameter. A client has no remove, resend or role call: only the agency does (Client access).
 */
final class PortalTeamController
{
    public function __construct(private readonly ClientTeamService $team) {}

    public function index(Request $request): JsonResponse
    {
        $person = $this->person($request);
        if ($person === null) {
            return PortalResponse::notFound();
        }

        return PortalResponse::data(['data' => $this->payload($person)]);
    }

    public function invite(Request $request): JsonResponse
    {
        $person = $this->person($request);
        if ($person === null) {
            return PortalResponse::notFound();
        }
        $data = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:1', 'max:160'],
            'email' => ['required', 'string', 'max:320'],
        ])->validate();

        try {
            $added = $this->team->invite($person, $data['name'], $data['email']);
        } catch (ClientAccessViolation $e) {
            if ($e->status === ClientTeamService::NOT_FOUND) {
                return PortalResponse::notFound();
            }

            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), headers: ['Cache-Control' => PortalResponse::NO_STORE]);
        }

        return new JsonResponse(['data' => ['person' => self::row($added, $person, true), 'team' => $this->payload($person)['people']]], 201, ['Cache-Control' => PortalResponse::NO_STORE]);
    }

    private function person(Request $request): ?ClientPerson
    {
        if (! ClientOnboardingEnabled::active()) {
            return null;
        }
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            abort(401);
        }

        return $person;
    }

    /** @return array{people: list<array<string, mixed>>, max_people: int} */
    private function payload(ClientPerson $me): array
    {
        $byClient = array_flip($this->team->addedByClient($me));

        return [
            'people' => array_values($this->team->list($me)->map(static fn (ClientPerson $p): array => self::row($p, $me, isset($byClient[$p->id])))->all()),
            'max_people' => (int) config('portal.team.max_people'),
        ];
    }

    /** @return array<string, mixed> */
    private static function row(ClientPerson $p, ClientPerson $me, bool $byClient): array
    {
        return [
            'id' => $p->ulid,
            'name' => $p->getAttributeValue('name'),
            'email' => $p->getAttributeValue('email'),
            'status' => $p->status,
            'you' => $p->id === $me->id,
            'added_by_client' => $byClient,
        ];
    }
}
