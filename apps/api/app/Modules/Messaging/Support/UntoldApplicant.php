<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Creators\Models\Creator;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.2 A3: is this creator accepted on one of the agency's wave campaigns and NOT told yet (a hidden, unrevealed candidate marker)?
 * Read for the agency's own direct thread only, to show the quiet line "This creator has not been told they were accepted."
 * With the hand-off flag off nothing is read and the answer is false, so a flag-off page is what it was.
 */
final class UntoldApplicant
{
    public static function is(Agency $agency, Creator $creator): bool
    {
        if (! HandoffEnabled::active()) {
            return false;
        }

        return DB::table('campaign_assignments as a')
            ->join('campaigns as c', 'c.id', '=', 'a.campaign_id')
            ->join('assignment_candidate_markers as m', 'm.assignment_id', '=', 'a.id')
            ->where('a.agency_id', $agency->id)
            ->where('a.creator_id', $creator->id)
            ->where('c.campaign_type', 'for_wave')
            ->where('m.hidden', true)->whereNull('m.revealed_at')
            ->exists();
    }
}
