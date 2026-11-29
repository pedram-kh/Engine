<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Middleware;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Portal\Models\ClientPerson;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PL-4.2 S2, the FIRST layer against a cross-agency read on a portal route (docs/security/tenancy.md, "Portal requests").
 * `BelongsToAgencyScope` filters nothing when no agency context is set, and a portal request has none (the person is not
 * a user and the URL names no agency). This puts the signed-in person's agency into the context, so every tenant model read
 * for the rest of the request is filtered by it. It runs AFTER {@see EnsurePortalAccess} (which has set `client_person`).
 *
 * The SECOND layer is explicit and lives in the portal queries: every wave is found by the person's `brand_id` AND
 * `agency_id`. Either layer alone stops a cross-brand or cross-agency read; each is break-reverted on its own.
 *
 * The context is put back when the request ends, so a long-lived process (and the next test request) never inherits it.
 */
final class SetPortalTenancy
{
    public function __construct(private readonly TenancyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            // EnsurePortalAccess did not run first: fail closed rather than read with no context.
            abort(Response::HTTP_UNAUTHORIZED);
        }

        $previous = $this->context->agencyId();
        $this->context->setAgencyId($person->agency_id);

        try {
            return $next($request);
        } finally {
            $this->context->setAgencyId($previous);
        }
    }
}
