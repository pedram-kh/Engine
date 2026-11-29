<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers\Concerns;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The first lines of every agency-side portal sharing route (PL-4.2), in this order: all four flags (404), the brand
 * ownership check (404, never 403), the wave looked up by ulid in this agency AND brand. Then the policy (403).
 */
trait ResolvesPortalAgencyRoute
{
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

    private function findWave(string $ulid, Agency $agency, Brand $brand): Wave
    {
        return Wave::query()->where('ulid', $ulid)->where('agency_id', $agency->id)->where('brand_id', $brand->id)->firstOrFail();
    }
}
