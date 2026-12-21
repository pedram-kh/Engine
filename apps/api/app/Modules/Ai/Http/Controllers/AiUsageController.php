<?php

declare(strict_types=1);

namespace App\Modules\Ai\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Http\Resources\AiPresenter;
use App\Modules\Ai\Services\AiLedger;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What the agency spent on AI drafts this month (staging walk C3): a line in Settings for the agency's ADMIN only. Order: flag (404), role
 * (403). Read only. A manager and staff never get an amount: the ask box says only when the month is nearly used or used up.
 */
final class AiUsageController
{
    public function __construct(private readonly AiLedger $ledger) {}

    public function show(Request $request, Agency $agency): JsonResponse
    {
        if (! AiEnabled::active()) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }
        $user = $request->user();
        abort_unless($user instanceof User && CurrentAgencyRole::for($user) === AgencyRole::AgencyAdmin, Response::HTTP_FORBIDDEN);

        return response()->json(['data' => AiPresenter::usage($this->ledger->overview($agency->id))]);
    }
}
