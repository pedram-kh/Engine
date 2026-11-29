<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Middleware;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Models\ClientDevice;
use App\Modules\Portal\Models\ClientPerson;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gate on every portal route that needs a person (PL-4.1 ruling 4, checked on EVERY request): the `web_portal` guard
 * holds a person, that person is not removed or erased, this exact browser has a live remembered device (not revoked, not
 * past its 30 days), the brand is not archived, the agency is not suspended and the flag is on. Anything else is the same
 * neutral 401 and the session is dropped. It reads only the `web_portal` guard: an agency or creator session is not a person.
 */
final class EnsurePortalAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web_portal');
        $person = $guard->user();
        $device = null;

        if ($person instanceof ClientPerson && PortalEnabled::active()) {
            $device = ClientDevice::query()
                ->where('client_person_id', $person->id)
                ->where('session_id', $request->session()->getId())
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->first();
        }

        if (! $person instanceof ClientPerson || $device === null || ! $this->reachable($person)) {
            if ($person !== null) {
                $guard->logout();
                $request->session()->invalidate();
            }

            return ErrorResponse::single($request, Response::HTTP_UNAUTHORIZED, 'unauthenticated', 'Sign in to continue.');
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->save();
        }
        $request->attributes->set('client_person', $person);

        return $next($request);
    }

    private function reachable(ClientPerson $person): bool
    {
        if ($person->status === ClientPerson::STATUS_REMOVED || $person->erased_at !== null) {
            return false;
        }
        $brand = Brand::withTrashed()->find($person->brand_id);
        $agency = Agency::query()->find($person->agency_id);

        return $brand !== null && ! $brand->trashed() && $agency !== null && $agency->suspended_at === null;
    }
}
