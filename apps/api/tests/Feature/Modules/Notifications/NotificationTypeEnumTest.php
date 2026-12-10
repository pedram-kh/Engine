<?php

declare(strict_types=1);

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Notifications\Enums\NotificationType;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Catalogue tripwire (S11.0 Chunk 1, D-5) — the AuditActionEnumTest /
 * CampaignEnumsTest precedent. NotificationType is a CURATED subset of the
 * AuditAction vocabulary; adding or removing a case must be a deliberate edit
 * that updates this hardcoded list, never an accidental drift.
 */
it('NotificationType catalogue lists exactly the curated membership', function (): void {
    $expected = [
        // Assignment lifecycle (creator + agency facing).
        'assignment.invited',
        'assignment.declined',
        'assignment.countered',
        'assignment.accepted',
        'assignment.contracted',
        'assignment.draft_submitted',
        'assignment.revision_requested',
        'assignment.draft_approved',
        'assignment.draft_rejected',
        // AH-069 (D5) — creator-facing, single-direction. Rides ALONGSIDE the
        // draft-approved row rather than replacing it; the email asymmetry
        // (Q3 — this type mails, the approval does not, on this campaign type)
        // lives in the listener, not in the catalogue.
        'assignment.completed_on_approval',
        // AH-118 — creator-facing, the agency edited the offer amount.
        'assignment.offer_edited',
        'assignment.not_selected',
        'handoff.brief_sent',
        'handoff.brief_updated',
        'handoff.reminder_sent',
        'handoff.footage_creator',
        'handoff.ack_overdue',
        'handoff.agency_alert',
        'assignment.manually_verified',
        // AH-101 (⑦) — the silent success branch of verification, now creator-facing.
        'assignment.live_verified',
        'assignment.cancelled',
        // Forward payment verbs — deferred-S10 escrow alerts drop-in.
        'assignment.payment_funded',
        'assignment.payment_released',
        // Creator lifecycle (S11.0 Chunk 2) — admin approve/reject in-app.
        'creator.approved',
        'creator.rejected',
        // Messaging (Sprint 11, D-7) — the dual-recipient new-message types.
        'message.received_by_creator',
        'message.received_by_agency',
        // Relationship messaging (AH-010) — the dual-recipient 1:1 DM types.
        'message.relationship_received_by_creator',
        'message.relationship_received_by_agency',
        // AH-051 (D-7) — admin-initiated relation events. Door 2 direct-connect
        // notifies the creator; disconnect notifies both parties (one type).
        'agency_creator_relation.admin_connected',
        'agency_creator_relation.disconnected',
        // AH-056 (Jobs Board chunk 3, D8) — a rostered agency listed a new job.
        // Single-direction (creator): the agency did the listing, so there is
        // no agency-facing counterpart to pair it with.
        'campaign.job_posted',
        // AH-058 (Jobs Board chunk 4, D6) — the three application verbs.
        // `submitted` reaches the AGENCY (its AuditAction shipped in chunk 3;
        // only the type is new here); `accepted` / `rejected` reach the CREATOR.
        // `rejected` has two emit sites — the agency's answer and the
        // campaign-terminal auto-reject — separated by `data.cause`, not by a
        // fourth verb.
        'campaign_application.submitted',
        'campaign_application.accepted',
        'campaign_application.rejected',
        'wave_client_answer.recorded',
        'wave_client_comment.posted',
        'wave_client_answer.card_not_moved',
        'questionnaire.submitted',
        'questionnaire.changed_after_submit',
        'questionnaire_comment.posted',
        'client_team.person_added',
        'client_file.uploaded',
        'file_request.fulfilled',
        // PL-7.1: video editing.
        'editing.job_assigned',
        'editing.job_unassigned',
        'editing.job_claimed',
        'editing.question_posted',
        'editing.answer_posted',
        'editing.pool_grew',
        'editing.script_changed',
        'editing.job_submitted',
        // PL-7.3: the review round.
        'editing.ad_changes_requested',
        'editing.job_resubmitted',
        'editing.job_approved',
        // PL-7.3 walk C1: a reply under a comment.
        'editing.comment_replied',
        // PL-8 Stage 1 Part 2: the brand submitted feedback on a batch; a batch could not move a card.
        'client_ad_batch.submitted',
        'client_ad_batch.card_not_moved',
    ];

    $actual = array_map(fn (NotificationType $case): string => $case->value, NotificationType::cases());

    sort($expected);
    sort($actual);

    expect($actual)->toBe($expected, 'NotificationType enum drifted from the curated catalogue.');
});

it('every NotificationType value is a live AuditAction value (one-vocabulary discipline)', function (): void {
    foreach (NotificationType::cases() as $case) {
        expect(AuditAction::tryFrom($case->value))
            ->not->toBeNull("NotificationType::{$case->name} ({$case->value}) is not a valid AuditAction.")
            ->and($case->auditAction())->toBe(AuditAction::from($case->value));
    }
});

it('includes the forward payment verbs so deferred-S10 alerts are drop-in', function (): void {
    expect(NotificationType::tryFrom('assignment.payment_funded'))->toBe(NotificationType::AssignmentPaymentFunded)
        ->and(NotificationType::tryFrom('assignment.payment_released'))->toBe(NotificationType::AssignmentPaymentReleased);
});
