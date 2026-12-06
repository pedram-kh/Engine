<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Http\Resources\ClientPersonResource;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\ClientAccessViolation;
use App\Modules\Portal\Services\ClientPeopleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Agency side of client access on one brand (PL-4.1): the list with the portal address, add, resend, remove access,
 * restore access, delete person. Every action starts with the portal flag (404), then the brand ownership (404), then the
 * role (403). A person is always looked up by agency, brand AND ulid, so another brand's person is a 404.
 */
final class ClientAccessController
{
    public function __construct(private readonly ClientPeopleService $people) {}

    public function index(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        Gate::authorize('viewAny', ClientPerson::class);

        $rows = ClientPerson::query()
            ->where('agency_id', $agency->id)
            ->where('brand_id', $brand->id)
            ->orderByRaw("CASE status WHEN 'removed' THEN 1 ELSE 0 END")
            ->orderBy('id')
            ->when(ClientOnboardingEnabled::active(), static fn ($q) => $q->with('inviterRow.invitedBy'))
            ->get();
        $portal = ClientPeopleService::portalOf($brand);

        return response()->json([
            'data' => ClientPersonResource::collection($rows),
            'meta' => [
                'total' => $rows->count(),
                'portal_url' => $portal === null ? null : BrandPortalAddress::url($portal->public_key),
                // PL-6.2 F10: false when the server has no portal address at all (then no link and no invitation mail can exist).
                'portal_configured' => (string) config('portal.url', '') !== '',
            ],
        ]);
    }

    public function store(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        Gate::authorize('manage', ClientPerson::class);

        $data = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:1', 'max:160'],
            'email' => ['required', 'string', 'max:320'],
        ])->validate();

        return $this->run($request, fn () => (new ClientPersonResource(
            $this->people->add($agency, $brand, $this->actor($request), $data['name'], $data['email']),
        ))->response()->setStatusCode(Response::HTTP_CREATED));
    }

    public function resend(Request $request, Agency $agency, Brand $brand, string $person): JsonResponse
    {
        return $this->act($request, $agency, $brand, $person, 'manage', fn (ClientPerson $p) => $this->people->resend($agency, $brand, $this->actor($request), $p));
    }

    public function restore(Request $request, Agency $agency, Brand $brand, string $person): JsonResponse
    {
        return $this->act($request, $agency, $brand, $person, 'manage', fn (ClientPerson $p) => $this->people->restoreAccess($agency, $brand, $this->actor($request), $p));
    }

    public function removeAccess(Request $request, Agency $agency, Brand $brand, string $person): JsonResponse
    {
        return $this->act($request, $agency, $brand, $person, 'manage', fn (ClientPerson $p) => $this->people->removeAccess($agency, $brand, $this->actor($request), $p));
    }

    public function destroy(Request $request, Agency $agency, Brand $brand, string $person): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->find($person, $agency, $brand);
        Gate::authorize('delete', $model);

        return $this->run($request, function () use ($agency, $brand, $request, $model): JsonResponse {
            $this->people->delete($agency, $brand, $this->actor($request), $model);

            return response()->json(null, Response::HTTP_NO_CONTENT);
        });
    }

    /** @param callable(ClientPerson): ClientPerson $do */
    private function act(Request $request, Agency $agency, Brand $brand, string $person, string $ability, callable $do): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->find($person, $agency, $brand);
        Gate::authorize($ability, ClientPerson::class);

        return $this->run($request, fn () => (new ClientPersonResource($this->withInviter($do($model))))->response());
    }

    /** PL-6X.2: with the flag on, the answer also says whether the person was added by a client person (the list does the same). */
    private function withInviter(ClientPerson $person): ClientPerson
    {
        return ClientOnboardingEnabled::active() ? $person->load('inviterRow.invitedBy') : $person;
    }

    private function run(Request $request, callable $do): JsonResponse
    {
        try {
            return $do();
        } catch (ClientAccessViolation $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        }
    }

    private function find(string $ulid, Agency $agency, Brand $brand): ClientPerson
    {
        return ClientPerson::query()
            ->where('ulid', $ulid)
            ->where('agency_id', $agency->id)
            ->where('brand_id', $brand->id)
            ->firstOrFail();
    }

    private function flagOff(Request $request): ?JsonResponse
    {
        if (PortalEnabled::active()) {
            return null;
        }

        return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
    }

    private function assertBrand(Brand $brand, Agency $agency): void
    {
        if ($brand->agency_id !== $agency->id) {
            abort(Response::HTTP_NOT_FOUND);
        }
    }

    /** The signed-in agency user (the route's `auth:web` has already refused anyone else). */
    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(Response::HTTP_UNAUTHORIZED);
        }

        return $user;
    }
}
