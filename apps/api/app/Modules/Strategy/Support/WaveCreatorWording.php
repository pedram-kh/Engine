<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Support;

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\AssignmentNotSelectedNotice;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;

/**
 * PL-6.1 (rulings 4, 11): what a creator is called on a for-a-wave campaign, and what status is served to them.
 *
 * Creator words: Invited, Candidate (said yes, by accepting an invitation or by applying), Not selected, Declined.
 * "Confirmed" arrives with PL-6.2 (brief sent). The words "Accepted" and "Contracted" are never served to a creator of a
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

    /** The `cancelled_reason` PL-6.1's "not selected" writes. */
    public const REASON_NOT_SELECTED = 'not_selected';

    public static function status(CampaignAssignment $assignment): string
    {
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
        $status = self::status($assignment);
        $out = ['wave_wording' => true, 'wave_status' => $status];
        if ($status === self::NOT_SELECTED) {
            $out['not_selected_note'] = AssignmentNotSelectedNotice::query()
                ->where('assignment_id', $assignment->id)->orderByDesc('id')->value('note');
        }

        return $out;
    }
}
