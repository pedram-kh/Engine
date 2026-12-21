<?php

declare(strict_types=1);

namespace App\Modules\Editing\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Progress\WaveAdsApproved;
use App\Modules\Editing\Progress\WaveProgressFacts;
use App\Modules\Editing\Progress\WaveProgressPicture;
use App\Modules\Editing\Services\EditingAccess;
use App\Modules\Editing\Services\EditingRefused;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * PL-8X (pl-8x-plan.md §3): the whole picture of one wave, in one read that writes nothing. The order of every editing action: the flag
 * first (`editing_enabled` and everything it needs: off is 404 `not_found` before anything is read), then the role (admin, manager or staff;
 * an editor already got the wall's 404), then the brand and the wave by ulid INSIDE the agency: anything else is the same 404. An archived
 * brand's wave can be read, like the wave page itself.
 */
final class WaveProgressController
{
    public function show(Request $request, Agency $agency, string $brand, string $wave): JsonResponse
    {
        if (! EditingEnabled::active()) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }
        /** @var User $user */
        $user = $request->user();
        try {
            EditingAccess::assertTeam($user);
            $b = Brand::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $brand)->first() ?? throw EditingRefused::notFound();
            $w = Wave::query()->where('agency_id', $agency->id)->where('brand_id', $b->id)->where('ulid', $wave)->first() ?? throw EditingRefused::notFound();
        } catch (EditingRefused $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage());
        }

        $facts = WaveProgressFacts::read($w, $b);
        $picture = WaveProgressPicture::build($facts, EditingAccess::canManage($user));

        return response()->json(['data' => [
            'wave' => ['id' => $w->ulid, 'name' => $w->name],
            'brand' => ['id' => $b->ulid, 'name' => $b->name],
        ] + $picture
            // Staging walk C15: "All N ads approved by the client on <date>", only while the client's review of ads is on.
            + (ClientAdReviewEnabled::active() ? ['client_approved' => WaveAdsApproved::from($facts, $picture)] : [])]);
    }
}
