<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Events\AssignmentTransitioned;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Http\Controllers\CreatorAssignmentController;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Support\WaveWording;

/**
 * PL-6.1 R-A: on a for-a-wave campaign (flag on) APPLYING counts as the creator's yes. When the agency accepts the
 * application the creator becomes a candidate directly: the assignment is created in the state an invited creator reaches
 * after accepting (`contracted`, contract-less, as {@see CreatorAssignmentController}
 * advances a wave accept), with NO offer (no fee, deliverables, dates, attachment: ruling 5, R-G), a reveal marker that
 * hides it from the creator (R-B), and NO notice of any kind.
 *
 * Callers ask {@see WaveWording::applies()} first; this class is never reached for a normal
 * campaign. Call inside the caller's transaction.
 */
final class WaveApplicantCandidates
{
    public function create(Campaign $campaign, Creator $creator, User $actor): CampaignAssignment
    {
        $assignment = CampaignAssignment::query()->create([
            'agency_id' => $campaign->agency_id,
            'campaign_id' => $campaign->id,
            'brand_id' => $campaign->brand_id,
            'creator_id' => $creator->id,
            'status' => AssignmentStatus::Contracted,
            'invited_at' => now(),
            'invited_by_user_id' => $actor->id,
            'accepted_at' => now(),
        ]);

        AssignmentCandidateMarker::query()->create([
            'agency_id' => $campaign->agency_id,
            'assignment_id' => $assignment->id,
            'creator_id' => $creator->id,
            'hidden' => true,
        ]);

        Audit::log(
            action: AuditAction::AssignmentInvited,
            subject: $assignment,
            metadata: [
                'from' => null,
                'to' => AssignmentStatus::Contracted->value,
                'agreed_fee_minor_units' => null,
                'agreed_fee_currency' => null,
                'via' => 'application',
            ],
        );

        // `silent`: the creator-facing listeners (notice, thread, chat line) return on it. The board card and the wave
        // tracker still run: the agency counts this creator as accepted.
        AssignmentTransitioned::dispatch(
            $assignment,
            AssignmentStatus::Invited,
            AssignmentStatus::Contracted,
            AuditAction::AssignmentInvited,
            $actor->id,
            ['silent' => true],
        );

        return $assignment;
    }
}
