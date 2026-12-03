<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Support;

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\AssignmentNotSelectedNotice;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Strategy\Features\HandoffEnabled;

/**
 * PL-6.1 (rulings 4, 11): what a creator is called on a for-a-wave campaign, and what status is served to them.
 *
 * Creator words: Invited, Candidate (said yes, by accepting an invitation or by applying), Not selected, Declined.
Confirmed (PL-6.2: the brief was sent). The words "Accepted" and "Contracted" are never served to a creator of a
 * wave campaign: a candidate has not been confirmed and there is no contract.
 *
 * Only called when {@see WaveWording::applies()} is true; a normal campaign never reaches this class.
 */
final class WaveCreatorWording
{
    public const INVITED = 'invited';

    public const CANDIDATE = 'candidate';

    public const NOT_SELECTED = 'not_selected';

    public const DECLINED = 'declined';

    /** PL-6.2: the brief was sent (the marker's `confirmed_at` is set). The creator is booked for the work. */
    public const CONFIRMED = 'confirmed';

    /** The `cancelled_reason` PL-6.1's "not selected" writes. */
    public const REASON_NOT_SELECTED = 'not_selected';

    public static function status(CampaignAssignment $assignment, bool $confirmed = false): string
    {
        if ($confirmed && in_array($assignment->status, [AssignmentStatus::Accepted, AssignmentStatus::Contracted], true)) {
            return self::CONFIRMED;
        }

        return match ($assignment->status) {
            AssignmentStatus::Invited, AssignmentStatus::Countered => self::INVITED,
            AssignmentStatus::Declined, AssignmentStatus::Rejected => self::DECLINED,
            AssignmentStatus::Cancelled => $assignment->cancelled_reason === self::REASON_NOT_SELECTED ? self::NOT_SELECTED : self::DECLINED,
            default => self::CANDIDATE,
        };
    }

    /**
     * The raw `status` served to the creator on a wave campaign: `contracted` is served as `accepted`, because "Contracted"
     * is never shown to a creator here. Every other status is unchanged.
     */
    public static function servedStatus(AssignmentStatus $status): string
    {
        return $status === AssignmentStatus::Contracted ? AssignmentStatus::Accepted->value : $status->value;
    }

    /**
     * The additive keys a wave campaign's row carries. A normal campaign's row never has them.
     *
     * `not_selected_note` (the agency's optional personal note, plain text, shown in the app only) is present ONLY on a not-selected row.
     *
     * @return array<string, mixed>
     */
    public static function attributesFor(Campaign $campaign, CampaignAssignment $assignment): array
    {
        // PL-6.2: only an accepted or contracted row can be confirmed, and only with the hand-off flag on. One cheap read, only then.
        $confirmed = HandoffEnabled::active()
            && in_array($assignment->status, [AssignmentStatus::Accepted, AssignmentStatus::Contracted], true)
            && AssignmentCandidateMarker::query()->where('assignment_id', $assignment->id)->whereNotNull('confirmed_at')->exists();
        $status = self::status($assignment, $confirmed);
        $out = ['wave_wording' => true, 'wave_status' => $status];
        if ($status === self::CONFIRMED) {
            $out['has_brief'] = true;
        }
        if ($status === self::NOT_SELECTED) {
            $out['not_selected_note'] = AssignmentNotSelectedNotice::query()
                ->where('assignment_id', $assignment->id)->orderByDesc('id')->value('note');
        }

        return $out;
    }
}
