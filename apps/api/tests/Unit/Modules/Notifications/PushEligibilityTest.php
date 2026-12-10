<?php

declare(strict_types=1);

use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Push\PushEligibility;
use Tests\TestCase;

uses(TestCase::class);

/**
 * AH-102 — the push eligibility policy, pinned to the ruled sets (Q2 + Q11).
 * 16 eligible: 12 toggleable (job_posted among them, default OFF per type; AH-118
 * adds assignment.offer_edited, default ON; PL-6.1 adds assignment.not_selected) and 4 always-on. Everything else is out.
 */
function pushValues(array $types): array
{
    $values = array_map(static fn (NotificationType $t): string => $t->value, $types);
    sort($values);

    return $values;
}

it('the toggleable set is exactly the ruled twelve plus the four creator hand-off types of PL-6.2', function (): void {
    expect(pushValues(PushEligibility::TOGGLEABLE))->toBe([
        'assignment.completed_on_approval',
        'assignment.draft_approved',
        'assignment.draft_rejected',
        'assignment.invited',
        'assignment.manually_verified',
        'assignment.not_selected',
        'assignment.offer_edited',
        'assignment.revision_requested',
        'campaign.job_posted',
        'campaign_application.accepted',
        'handoff.ack_overdue',
        'handoff.brief_sent',
        'handoff.brief_updated',
        'handoff.footage_creator',
        'handoff.reminder_sent',
        'message.received_by_creator',
        'message.relationship_received_by_creator',
    ]);
});

it('the always-on set is exactly the ruled four', function (): void {
    expect(pushValues(PushEligibility::ALWAYS_ON))->toBe([
        'agency_creator_relation.admin_connected',
        'agency_creator_relation.disconnected',
        'creator.approved',
        'creator.rejected',
    ]);
});

it('the two sets are disjoint and together make twenty-one eligible types', function (): void {
    $both = array_intersect(pushValues(PushEligibility::TOGGLEABLE), pushValues(PushEligibility::ALWAYS_ON));
    $eligible = array_filter(NotificationType::cases(), PushEligibility::isEligible(...));

    expect($both)->toBe([])
        ->and($eligible)->toHaveCount(21);
});

it('every NOT-eligible type is out — agency-only, live_verified, application.rejected, the non-live cases', function (): void {
    $out = [
        // ruled out (Q2)
        NotificationType::AssignmentLiveVerified,
        NotificationType::CampaignApplicationRejected,
        // agency-only recipients — no agency app, no token
        NotificationType::AssignmentDraftSubmitted,
        NotificationType::AssignmentContracted,
        NotificationType::AssignmentCancelled, // AH-104b-del: live, agency-only, in-app only
        NotificationType::MessageReceivedByAgency,
        // PL-5.1 S10: agency-only client-activity types — in-app and email, never push
        NotificationType::WaveClientAnswerRecorded,
        NotificationType::WaveClientCommentPosted,
        NotificationType::WaveClientCardNotMoved,
        // PL-6X.1: the questionnaire, agency-only: in-app and email, never push
        NotificationType::QuestionnaireSubmitted,
        NotificationType::QuestionnaireChangedAfterSubmit,
        NotificationType::QuestionnaireCommentPosted,
        // PL-6X.2: the team and files news, agency-only: in-app only, never push
        NotificationType::ClientTeamPersonAdded,
        NotificationType::ClientFileUploaded,
        NotificationType::FileRequestFulfilled,
        NotificationType::MessageRelationshipReceivedByAgency,
        NotificationType::CampaignApplicationSubmitted,
        // PL-6.2: the agency alert on a decline (agency-only: in-app, no token)
        NotificationType::HandoffAgencyAlert,
        // PL-7.1: video editing, agency side (editors and the team): the bell, and mail for "job assigned" only; never push
        NotificationType::EditingJobAssigned,
        NotificationType::EditingJobUnassigned,
        NotificationType::EditingJobClaimed,
        NotificationType::EditingQuestionPosted,
        NotificationType::EditingAnswerPosted,
        NotificationType::EditingPoolGrew,
        NotificationType::EditingScriptChanged,
        NotificationType::EditingJobSubmitted,
        NotificationType::EditingAdChangesRequested,
        NotificationType::EditingJobResubmitted,
        NotificationType::EditingJobApproved,
        NotificationType::EditingCommentReplied,
        // PL-8 Stage 1 Part 2: client ad review, agency side: the bell (and the feedback mail); never push
        NotificationType::ClientAdBatchSubmitted,
        NotificationType::ClientAdBatchCardNotMoved,
        // not live
        NotificationType::AssignmentDeclined,
        NotificationType::AssignmentCountered,
        NotificationType::AssignmentAccepted,
        NotificationType::AssignmentPaymentFunded,
        NotificationType::AssignmentPaymentReleased,
    ];

    foreach ($out as $type) {
        expect(PushEligibility::isEligible($type))->toBeFalse("{$type->value} must not be push-eligible")
            ->and(PushEligibility::isAlwaysOn($type))->toBeFalse()
            ->and(PushEligibility::isToggleable($type))->toBeFalse();
    }

    // every case is either eligible (21) or in the list above: the enumeration is complete.
    expect(count(NotificationType::cases()))->toBe(21 + count($out));
});

it('always-on and toggleable are mutually exclusive per type', function (): void {
    foreach (NotificationType::cases() as $type) {
        expect(PushEligibility::isAlwaysOn($type) && PushEligibility::isToggleable($type))->toBeFalse();
    }
});
