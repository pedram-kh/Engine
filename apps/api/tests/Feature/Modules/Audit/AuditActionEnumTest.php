<?php

declare(strict_types=1);

use App\Modules\Audit\Enums\AuditAction;
use Tests\TestCase;

uses(TestCase::class);

it('AuditAction catalogue lists every Sprint 1-6 auth + user + mfa + brand + invitation + settings + creator + bulk_invite verb', function (): void {
    $expected = [
        // Sprint 1 — auth
        'auth.signup',
        'auth.login.succeeded',
        'auth.login.failed',
        'auth.logout',
        'auth.password.reset_requested',
        'auth.password.reset_completed',
        'auth.password.changed',
        'auth.email.verification_sent',
        'auth.email.verified',
        'auth.account_locked.suspended',
        'auth.account_unlocked',
        // Sprint 1 — MFA
        'mfa.enabled',
        'mfa.confirmed',
        'mfa.disabled',
        'mfa.recovery_codes_regenerated',
        'mfa.recovery_code_consumed',
        'mfa.enrollment_suspended',
        // Sprint 1 — user
        'user.created',
        'user.updated',
        'user.deleted',
        'user.suspended',
        'user.unsuspended',
        // Sprint 2 — brands
        'brand.created',
        'brand.updated',
        'brand.archived',
        'brand.restored',
        // Sprint 2 — invitations
        'invitation.created',
        'invitation.accepted',
        'invitation.expired_on_attempt',
        // AH-095 — invite acceptance that also creates the account (the
        // stranger path). Independently queryable from a plain accept.
        'invitation.accepted_with_new_account',
        // Sprint 2 — agency settings
        'agency_settings.updated',
        // Sprint 3 — creator domain
        'creator.created',
        'creator.updated',
        'creator.deleted',
        'creator.wizard.profile_completed',
        'creator.wizard.social_completed',
        'creator.wizard.portfolio_completed',
        'creator.wizard.kyc_initiated',
        'creator.wizard.tax_completed',
        'creator.wizard.payout_initiated',
        'creator.wizard.contract_initiated',
        'creator.submitted',
        'creator.invited',
        'bulk_invite.started',
        'bulk_invite.completed',
        'bulk_invite.failed',
        // Sprint 3 Chunk 4 — magic-link invitation acceptance
        'creator.invitation_accepted',
        // Sprint 3 Chunk 4 — admin per-field edit + approve / reject
        'creator.admin.field_updated',
        'creator.approved',
        'creator.rejected',
        // Sprint 4 Chunk 3 — manual KYC verify (D-c3-3) + resubmit reopen (D-c3-9)
        'creator.kyc.manually_verified',
        'creator.application.reopened',
        // Sprint 3 — auto-emitted by Audited trait on related models
        'creator_tax_profile.created',
        'creator_tax_profile.updated',
        'creator_tax_profile.deleted',
        'creator_payout_method.created',
        'creator_payout_method.updated',
        'creator_payout_method.deleted',
        'agency_creator_relation.created',
        'agency_creator_relation.updated',
        'agency_creator_relation.deleted',
        // Sprint 6 Chunk 2a — redacted notes-edit event (D-2a-5)
        'agency_creator_relation.notes_updated',
        // AH-119 A3 — the owner reassign (ids only).
        'agency_creator_relation.owner_changed',
        // AH-119 B2 — a sender edited or deleted their own message (ids only).
        'message.edited',
        'message.deleted',
        // AH-051 (D-7) — admin-initiated relation verbs (Door 1 / Door 2 /
        // disconnect). admin_connected + disconnected require a reason.
        'agency_creator_relation.admin_requested',
        'agency_creator_relation.admin_connected',
        'agency_creator_relation.disconnected',
        // Sprint 7 — creator blacklisting (D-5)
        'creator.blacklisted',
        'brand_creator_blacklist.created',
        'brand_creator_blacklist.deleted',
        // Sprint 6 Chunk 2b — talent pools CRUD + membership
        'talent_pool.created',
        'talent_pool.updated',
        'talent_pool.archived',
        'talent_pool.restored',
        'talent_pool.creator_added',
        'talent_pool.creator_removed',
        // Sprint 3 Chunk 2 — wizard completion-pairs (status-poll + webhook)
        'creator.wizard.kyc_completed',
        'creator.wizard.contract_completed',
        'creator.wizard.payout_completed',
        'creator.wizard.click_through_accepted',
        // Sprint 3 Chunk 2 — inbound webhook lifecycle
        'integration.webhook.received',
        'integration.webhook.processed',
        'integration.webhook.signature_failed',
        // Sprint 8 Chunk 1 — campaign CRUD
        'campaign.created',
        'campaign.updated',
        // Sprint 8 Chunk 1 — campaign-assignment state-machine transitions
        // (the board's future event vocabulary — matches 10-BOARD-AUTOMATION §2).
        'assignment.invited',
        'assignment.declined',
        'assignment.countered',
        'assignment.accepted',
        'assignment.contracted',
        'assignment.producing',
        'assignment.draft_submitted',
        'assignment.revision_requested',
        'assignment.draft_approved',
        // Sprint 9 Chunk 2 — the agency's dedicated draft-rejection terminal.
        'assignment.draft_rejected',
        // AH-069 (D3) — the approval that ENDED the assignment, on a campaign
        // whose creators do not post the deliverable. A distinct verb from
        // `assignment.draft_approved` because every listener in the fan-out gates
        // on the verb: sharing one would have made the completion invisible to
        // the listeners that must react and indistinguishable to the rest.
        'assignment.completed_on_approval',
        // AH-118 — the agency edited the offer amount (not a transition).
        'assignment.offer_edited',
        'assignment.not_selected',
        'assignment.declined_after_confirmed',
        'handoff.brief_sent',
        'handoff.brief_resent',
        'handoff.brief_updated',
        'handoff.dates_changed',
        'handoff.brief_viewed',
        'handoff.brief_acknowledged',
        'handoff.brief_declined',
        'handoff.settings_updated',
        'handoff.reminder_sent',
        'handoff.ack_overdue',
        'handoff.agency_alert',
        'handoff.footage_creator',
        'handoff.footage_uploaded',
        'handoff.footage_submitted',
        'handoff.footage_resubmitted',
        'handoff.footage_clip_approved',
        'handoff.footage_refilm_asked',
        'handoff.footage_clip_downloaded',
        'handoff.footage_approved',
        'handoff.footage_slots_changed',
        'assignment.posted_by_creator',
        'assignment.live_verified',
        'assignment.payment_funded',
        'assignment.payment_released',
        'assignment.cancelled',
        // Sprint 8 Chunk 2 — the agency re-offer after a creator counter (D-7).
        'assignment.re_invited',
        // Verification-resolution chunk — the agency's resolution of a FAILED
        // auto-verification (manual override + the two resubmit movements) +
        // the creator's in-place posted-content edit.
        'assignment.manually_verified',
        'assignment.resubmit_requested',
        'assignment.resubmit_requested_in_place',
        'assignment.posted_content_updated',
        // Sprint 11 (D-7) — the dual-recipient message-notification verbs (no
        // audit row written; they exist for the NotificationType vocabulary tie).
        'message.received_by_creator',
        'message.received_by_agency',
        // AH-010 — the dual-recipient RELATIONSHIP-message verbs (no audit row;
        // they exist for the NotificationType vocabulary tie).
        'message.relationship_received_by_creator',
        'message.relationship_received_by_agency',
        // Sprint 12 Chunk 1 (D-9) — the manual board-card move verb (audit-only;
        // NOT a NotificationType, so it does not join the one-vocabulary tie).
        'board.card_moved_manually',
        // Sprint 12 Chunk 3 (D-1) — the two time-triggered overdue event keys
        // (no audit row — they ride processEvent, movement-only) + the
        // destructive reset-to-defaults verb (the only one that writes a row).
        // All audit-only — NONE join the NotificationType one-vocabulary tie.
        'assignment.posting_overdue',
        'assignment.draft_overdue',
        'board.reset',
        // Sprint 13 — Admin panel core. Net-new platform-admin verbs.
        'agency.suspended',
        'agency.reactivated',
        'admin.impersonation_started',
        'admin.impersonation_ended',
        'feature_flag.toggled',
        // AH-056 (Jobs Board chunk 3) — a creator applied to a listed campaign.
        // Audit-only in chunk 3; AH-058 added its agency-facing NotificationType
        // against the same live verb (the arc deploys as one release, so nothing
        // was missed in between).
        'campaign_application.submitted',
        // AH-058 (Jobs Board chunk 4, D2/D4) — the agency's two answers. Both
        // are also NotificationTypes. `rejected` covers the agency's reject AND
        // the campaign-terminal auto-reject, with the cause in the metadata
        // rather than in a second verb.
        'campaign_application.accepted',
        'campaign_application.rejected',
        // AH-056 — the job-posted fan-out verb. Unlike the apply verb, this one
        // IS a NotificationType (creator-facing), so it joins the
        // one-vocabulary tie and both notification tripwires.
        'campaign.job_posted',
        // AH-087 — admin acting on another user's 2FA. `user.*`-rooted (the
        // user.suspended precedent), NOT mfa.* (which means self-service).
        // Email-only, so none of the three is a NotificationType.
        'user.mfa_reset',
        'user.mfa_exempted',
        'user.mfa_exemption_removed',
        // AH-090 — platform automation-rule CONFIG verbs. Audit-only (nobody is
        // notified that an operator edited a rule), so none is a
        // NotificationType. A rule FIRING reuses
        // agency_creator_relation.admin_connected with actor_type=system rather
        // than minting an automation-specific verb: "how did this relation come
        // to exist" should have one verb to look up, with the actor saying who
        // decided.
        'automation_rule.created',
        'automation_rule.updated',
        'automation_rule.deleted',
        'automation_rule.toggled',
        // AH-091, chunk A — the agency Files library's upload/delete verbs.
        // Audit-only (nobody is notified); no NotificationType tie.
        'agency_file.uploaded',
        'agency_file.deleted',
        'wave.created',
        'wave.updated',
        'brand_file.uploaded',
        'brand_file.deleted',
        // PL-1.3 — the wave project tracker (one row per request; ids only for a user).
        'wave_steps.provisioned',
        'wave_step.added',
        'wave_step.updated',
        'wave_step.removed',
        'wave_stream.removed',
        'wave_stream.added',
        // PL-2.1 — the strategy workspace (USPs).
        'wave_usp.created',
        'wave_usp.updated',
        'wave_usp.reordered',
        'wave_usp.deleted',
        'wave.audience_title_updated',
        'wave_persona.created',
        'wave_persona.updated',
        'wave_persona.deleted',
        'wave_persona.copied',
        'wave_persona_angle.added',
        'wave_persona_angle.updated',
        'wave_persona_angle.removed',
        // PL-2.2 — the messaging matrix (one row per write request; ids, counts, levels, field names).
        'wave_matrix_cell.saved',
        'wave_persona_angle.matrix_line_used',
        // PL-2.3 — concepts (ids, counts, field names, flags; never a text, a URL or a client's words).
        'wave_concept.created',
        'wave_concept.updated',
        'wave_concept.duplicated',
        'wave_concept.deleted',
        'wave_concept.decided',
        'wave_concept_image.added',
        'wave_concept_image.removed',
        'wave_concept_link.added',
        'wave_concept_link.updated',
        'wave_concept_link.removed',
        'wave_strategy.completed',
        'wave_strategy.reopened',
        'wave_strategy_note.created',
        'wave_strategy_note.updated',
        'wave_strategy_note.deleted',
        'wave_creator.added',
        'wave_creator.updated',
        'wave_creator.replaced',
        'wave_creator.removed',
        'wave_creator.decided',
        'wave_creator.card_moved',
        'wave_script.created',
        'wave_script.updated',
        'wave_script.deleted',
        'wave_script.archived',
        'wave_script.restored',
        'wave_script_hook.created',
        'wave_script_hook.updated',
        'wave_script_hook.duplicated',
        'wave_script_hook.deleted',
        'wave_market_script_languages.updated',
        'wave_script_hook.reordered',
        'wave_script_line.created',
        'wave_script_line.updated',
        'wave_script_line.duplicated',
        'wave_script_line.deleted',
        'wave_script_line.reordered',
        'wave_script_broll.created',
        'wave_script_broll.deleted',
        'wave_script_broll.reordered',
        'wave_script_image.added',
        'wave_script_image.removed',
        'wave_script_image.reordered',
        'wave_script.status_changed',
        'wave_script_version.sent',
        'wave_script.decided',
        'wave.copied',
        // AH-092, chunk B — campaign attachments (linking a Files-library
        // file to a campaign). Audit-only; no NotificationType tie.
        'campaign_attachment.added',
        'campaign_attachment.visibility_changed',
        'campaign_attachment.removed',
        // PL-4.1 — client people and their sign-in.
        'client_person.added',
        'client_person.invitation_sent',
        'client_person.reinvited',
        'client_person.access_removed',
        'client_person.erased',
        'client_person.signed_in',
        'client_person.signed_out',
        'client_person.sign_in_failed',
        // PL-4.2 — sharing with a brand's people, and Notify client.
        'wave_client_share.on',
        'wave_client_share.off',
        'wave_client_creator.put_forward',
        'wave_client_creator.withdrawn',
        'wave_client_concept.put_forward',
        // PL-5.1 — client answers, frozen concept copies, comments, note replies.
        'wave_client_answer.recorded',
        'wave_client_answer.withdrawn',
        'wave_client_answer.recorded_on_behalf',
        'wave_client_answer.card_not_moved',
        'wave_concept_version.made',
        'wave_client_comment.posted',
        'wave_client_comment.edited',
        'wave_client_comment.deleted',
        'wave_client_comment.resolved',
        'wave_client_comment.reopened',
        'wave_client_comment.text_removed',
        'questionnaire.sent',
        'questionnaire.submitted',
        'questionnaire.changed_after_submit',
        'questionnaire.file_added',
        'questionnaire.file_removed',
        'questionnaire.usps_used',
        'questionnaire_comment.posted',
        'questionnaire_comment.edited',
        'questionnaire_comment.deleted',
        'questionnaire_comment.resolved',
        'questionnaire_comment.reopened',
        'questionnaire_comment.text_removed',
        'brand_client_settings.updated',
        'footage_extra.added',
        'footage_extra.removed',
        'footage_extra.downloaded',
        'client_team.person_added',
        'client_file.uploaded',
        'client_file.removed',
        'file_request.created',
        'file_request.withdrawn',
        'file_request.fulfilled',
        // PL-7.1 — video editing (ids and codes only).
        'editing.job_created',
        'editing.job_changed',
        'editing.job_assigned',
        'editing.job_unassigned',
        'editing.job_claimed',
        'editing.job_released',
        'editing.job_released_to_pool',
        'editing.job_notes_saved',
        'editing.job_due_changed',
        'editing.wave_settings_saved',
        'editing.footage_downloaded',
        'editing.question_posted',
        'editing.answer_posted',
        'editing.job_message_edited',
        'editing.job_message_removed',
        'editing.pool_grew',
        'editing.script_changed',
        'editing.kit_file_added',
        'editing.kit_file_removed',
        'editing.kit_file_downloaded',
        'editing.ad_version_uploaded',
        'editing.ad_downloaded',
        'editing.job_submitted',
        // PL-7.3 — the review player and the revision round (ids, times, lengths and counts; never a comment or note text).
        'editing.comment_added',
        'editing.comment_edited',
        'editing.comment_removed',
        'editing.comment_replied',
        'editing.ad_approved',
        'editing.ad_changes_requested',
        'editing.round_opened',
        'editing.job_resubmitted',
        'editing.job_approved',
        // PL-8 Stage 1 Part 1 — client ad review: a batch sent, its downloads switch, its withdrawal (ids, counts, a flag).
        'client_ad_batch.sent',
        'client_ad_batch.downloads_changed',
        'client_ad_batch.withdrawn',
        // PL-8 Stage 1 Part 2 — Submit, send again, Send to editor, a client download, a card a batch could not move.
        'client_ad_batch.submitted',
        'client_ad_batch.sent_again',
        'client_ad_submission.forwarded',
        'client_ad.downloaded',
        'client_ad_batch.card_not_moved',
        // PL-7.1 Part R — a platform admin removed a member (reason required); a removed member came back by a new invitation.
        'agency.member_removed',
        'agency.member_returned',
        'wave_strategy_note.replied',
        'wave_client_concept.withdrawn',
        'client.notified',
        // AH-104a — one row per completed account erasure run.
        'account.erased',
        // AH-104b-del — the creator's own request and its cancellation.
        'account.deletion_requested',
        'account.deletion_cancelled',
        // AH-104c — the erasure claim and its release.
        'account.erasure_started',
        'account.erasure_claim_released',
        // AH-104c C2 — an admin's legal hold and its release.
        'account.erasure_held',
        'account.erasure_hold_released',
        // PL-9.1 — AI drafts: asked, accepted, thrown away (ids and words, never a text); the spending limits set and removed by a platform admin.
        'ai_run.asked',
        'ai_drafts.accepted',
        'ai_drafts.thrown_away',
        'ai_limit.set',
        'ai_limit.removed',
    ];

    $actual = array_map(fn (AuditAction $case): string => $case->value, AuditAction::cases());

    sort($expected);
    sort($actual);

    expect($actual)->toBe($expected, 'AuditAction enum drifted from Sprint 1-3 catalogue.');
});

it('reason-mandatory actions match docs/05-SECURITY-COMPLIANCE.md §3.3', function (): void {
    $required = array_values(array_filter(
        AuditAction::cases(),
        fn (AuditAction $case): bool => $case->requiresReason(),
    ));

    $requiredValues = array_map(fn (AuditAction $a): string => $a->value, $required);

    expect($requiredValues)->toEqualCanonicalizing([
        'auth.account_unlocked',
        'user.deleted',
        // AH-104a — an erasure run answers "why" (the reason names the ledger row).
        'account.erased',
        // AH-104c — the claim answers "who took this account, and why". Its release is a system act.
        'account.erasure_started',
        // AH-104c C2 — a hold and its release both answer "why" (the reason is the only record of it).
        'account.erasure_held',
        'account.erasure_hold_released',
        'user.suspended',
        'user.unsuspended',
        'assignment.cancelled',
        // Sprint 9 Chunk 2 — reject carries a mandatory reason (the review feedback).
        'assignment.draft_rejected',
        // Verification-resolution chunk — the manual override must answer "why
        // was this paid despite failing verification" (D-4).
        'assignment.manually_verified',
        // Sprint 13 — admin panel. Suspend / impersonation-start / flag-toggle
        // each carry a mandatory reason (reactivate + impersonation-end do not).
        'agency.suspended',
        'admin.impersonation_started',
        'feature_flag.toggled',
        // AH-051 (D-7) — direct-connect + disconnect are the consent/termination
        // paper-trail; Door 1 (admin_requested) does NOT require a reason.
        'agency_creator_relation.admin_connected',
        'agency_creator_relation.disconnected',
        // AH-087 — all three admin 2FA operations answer "why", including the
        // un-exempt direction. Deliberately divergent from agency.reactivated:
        // restoring a requirement on a PERSON is not restoring an org's default
        // state, so both directions carry a reason.
        'user.mfa_reset',
        'user.mfa_exempted',
        'user.mfa_exemption_removed',
        // AH-090 — all four automation-rule config verbs, both toggle directions.
        // The feature_flag.toggled shape, for the same reason: arming a rule that
        // writes relationship rows and silently stopping one the business depends
        // on both have to answer "why". Delete most of all — once the row is gone
        // the audit `before` snapshot plus this reason is the only record left.
        'automation_rule.created',
        'automation_rule.updated',
        'automation_rule.deleted',
        'automation_rule.toggled',
        // PL-7.1 R-6 — removing a member from an agency says why (the reason lives only in this entry). The return does not.
        'agency.member_removed',
        // PL-9.1 (ruling Q2 of 2026-12-13) — a spending limit for AI drafts, set or taken away, says why, like a feature flag.
        'ai_limit.set',
        'ai_limit.removed',
    ]);
});

it('non-destructive actions do not require a reason', function (): void {
    expect(AuditAction::AuthLoginSucceeded->requiresReason())->toBeFalse()
        ->and(AuditAction::AuthLoginFailed->requiresReason())->toBeFalse()
        ->and(AuditAction::UserCreated->requiresReason())->toBeFalse()
        ->and(AuditAction::UserUpdated->requiresReason())->toBeFalse()
        ->and(AuditAction::AuthAccountLockedSuspended->requiresReason())->toBeFalse()
        ->and(AuditAction::MfaEnabled->requiresReason())->toBeFalse()
        ->and(AuditAction::MfaConfirmed->requiresReason())->toBeFalse()
        ->and(AuditAction::MfaDisabled->requiresReason())->toBeFalse();
});

it('flags mfa state-mutating verbs as sensitive credential actions', function (): void {
    $sensitive = array_values(array_filter(
        AuditAction::cases(),
        fn (AuditAction $case): bool => $case->isSensitiveCredentialAction(),
    ));

    $sensitiveValues = array_map(fn (AuditAction $a): string => $a->value, $sensitive);

    expect($sensitiveValues)->toEqualCanonicalizing([
        'mfa.enabled',
        'mfa.confirmed',
        'mfa.disabled',
        'mfa.recovery_codes_regenerated',
        'mfa.recovery_code_consumed',
        'auth.password.changed',
        'auth.password.reset_completed',
        // AH-087 — the admin reset nulls the secret + recovery codes, so it
        // inherits the no-plaintext discipline. The exemption pair does not
        // appear here: it never touches credential material.
        'user.mfa_reset',
    ]);
});

it('non-credential actions are not flagged sensitive', function (): void {
    expect(AuditAction::AuthLoginSucceeded->isSensitiveCredentialAction())->toBeFalse()
        ->and(AuditAction::AuthLogout->isSensitiveCredentialAction())->toBeFalse()
        ->and(AuditAction::UserCreated->isSensitiveCredentialAction())->toBeFalse()
        ->and(AuditAction::MfaEnrollmentSuspended->isSensitiveCredentialAction())->toBeFalse()
        ->and(AuditAction::UserMfaExempted->isSensitiveCredentialAction())->toBeFalse()
        ->and(AuditAction::UserMfaExemptionRemoved->isSensitiveCredentialAction())->toBeFalse();
});
