<?php

declare(strict_types=1);

namespace App\Modules\Audit\Enums;

use App\Modules\Audit\Concerns\Audited;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;

/**
 * Catalogue of audit-loggable actions.
 *
 * Sprint 1 / chunk 2 ships only the auth-related verbs needed by the
 * Identity, Audit, and Authorization modules plus the minimum `user.*`
 * verbs required to exercise the {@see Audited}
 * trait on the {@see User} model.
 *
 * Subsequent chunks (3-8) extend this enum with their own verbs (creator.*,
 * agency.*, campaign.*, payment.*, etc.) when they implement those modules.
 *
 * Naming convention (docs/03-DATA-MODEL.md §12, docs/05-SECURITY-COMPLIANCE.md §3.2):
 * `<subject>.<verb>` in lowercase dot notation. Subject is the singular,
 * lower-case form of the model or domain noun the action operates on.
 */
enum AuditAction: string
{
    case AuthSignedUp = 'auth.signup';
    case AuthLoginSucceeded = 'auth.login.succeeded';
    case AuthLoginFailed = 'auth.login.failed';
    case AuthLogout = 'auth.logout';
    case AuthPasswordResetRequested = 'auth.password.reset_requested';
    case AuthPasswordResetCompleted = 'auth.password.reset_completed';
    case AuthPasswordChanged = 'auth.password.changed';
    case AuthEmailVerificationSent = 'auth.email.verification_sent';
    case AuthEmailVerified = 'auth.email.verified';
    case AuthAccountLockedSuspended = 'auth.account_locked.suspended';
    case AuthAccountUnlocked = 'auth.account_unlocked';

    // MFA verbs (chunk 5). Per-attempt TOTP verification is intentionally
    // NOT audited — the LoginSucceeded row carries `mfa: true` metadata
    // when 2FA was used, and only the more interesting state changes
    // (enable/confirm/disable/regenerate/consume/enrollment-suspend) emit
    // their own audit rows.
    case MfaEnabled = 'mfa.enabled';
    case MfaConfirmed = 'mfa.confirmed';
    case MfaDisabled = 'mfa.disabled';
    case MfaRecoveryCodesRegenerated = 'mfa.recovery_codes_regenerated';
    case MfaRecoveryCodeConsumed = 'mfa.recovery_code_consumed';
    case MfaEnrollmentSuspended = 'mfa.enrollment_suspended';

    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserDeleted = 'user.deleted';
    // AH-104a: one row per completed erasure run (counts only, reason mandatory).
    // A new verb on purpose: the Audited trait already emits `user.deleted` for
    // any Eloquent delete of a User, and "erased" must never be mistaken for it.
    case AccountErased = 'account.erased';
    // AH-104b-del: the creator's own request and its cancellation. The actor is the
    // subject. Neither needs a reason (the person is acting on their own account).
    case AccountDeletionRequested = 'account.deletion_requested';
    case AccountDeletionCancelled = 'account.deletion_cancelled';
    // AH-104c: the claim (an admin's Erase, or the shell command, took the account; the
    // actor is the operator and the reason is mandatory) and its release (the run was
    // refused or its data had moved, so the creator may cancel again; a system act).
    case AccountErasureStarted = 'account.erasure_started';
    case AccountErasureClaimReleased = 'account.erasure_claim_released';
    // AH-104c C2: an admin's legal hold on an account, and its release. The actor is the admin,
    // the reason is mandatory and is the only place the hold's why is kept (no personal details).
    case AccountErasureHeld = 'account.erasure_held';
    case AccountErasureHoldReleased = 'account.erasure_hold_released';
    case UserSuspended = 'user.suspended';
    case UserUnsuspended = 'user.unsuspended';

    // Brand verbs (Sprint 2 Chunk 1).
    case BrandCreated = 'brand.created';
    case BrandUpdated = 'brand.updated';
    case BrandArchived = 'brand.archived';
    case BrandRestored = 'brand.restored';

    // Agency user invitation verbs (Sprint 2 Chunk 1).
    case InvitationCreated = 'invitation.created';
    case InvitationAccepted = 'invitation.accepted';
    case InvitationExpiredOnAttempt = 'invitation.expired_on_attempt';

    // AH-095 — invite acceptance that ALSO creates the account (the
    // stranger path: no account existed for the invited email). A
    // dedicated verb, not a payload flag on `invitation.accepted`,
    // because review priority #6 wants this row independently
    // queryable — a WHERE on the action beats a JSON-path filter on
    // metadata. `UserSignedUp` is deliberately NOT dispatched for this
    // path: its own docblock asserts a creator-typed, unverified
    // account, both false here, so reusing it would either go stale or
    // mislead the next reader. This verb is the sole record of "an
    // account was born from an invitation, not self-serve sign-up."
    case InvitationAcceptedWithNewAccount = 'invitation.accepted_with_new_account';

    // Agency settings verbs (Sprint 2 Chunk 1).
    case AgencySettingsUpdated = 'agency_settings.updated';

    // Creator domain (Sprint 3 Chunk 1).
    // Bootstrap on sign-up — emitted by CreatorBootstrapService.
    case CreatorCreated = 'creator.created';
    case CreatorUpdated = 'creator.updated';
    case CreatorDeleted = 'creator.deleted';

    // Wizard step completions — emitted on first-successful state transition
    // (#6 idempotency: re-submitting a completed step does NOT re-emit).
    case CreatorWizardProfileCompleted = 'creator.wizard.profile_completed';
    case CreatorWizardSocialCompleted = 'creator.wizard.social_completed';
    case CreatorWizardPortfolioCompleted = 'creator.wizard.portfolio_completed';
    case CreatorWizardKycInitiated = 'creator.wizard.kyc_initiated';
    case CreatorWizardTaxCompleted = 'creator.wizard.tax_completed';
    case CreatorWizardPayoutInitiated = 'creator.wizard.payout_initiated';
    case CreatorWizardContractInitiated = 'creator.wizard.contract_initiated';
    case CreatorSubmitted = 'creator.submitted';

    // Wizard step completion-pairs — emitted by status-poll / webhook
    // processing on the FIRST successful state transition to the
    // terminal "done" value. Idempotent (#6) — re-polling after
    // completion does not re-emit. Sprint 3 Chunk 2 sub-step 6
    // (status-poll) + sub-step 7 (Process*WebhookJob).
    case CreatorWizardKycCompleted = 'creator.wizard.kyc_completed';
    case CreatorWizardContractCompleted = 'creator.wizard.contract_completed';
    case CreatorWizardPayoutCompleted = 'creator.wizard.payout_completed';

    // Click-through contract acceptance — emitted by sub-step 9's
    // `/wizard/contract/click-through-accept` endpoint when the
    // `contract_signing_enabled` flag is OFF and the creator
    // accepts terms via the fallback flow. Distinct from
    // CreatorWizardContractCompleted (envelope-mode); the two
    // are mutually exclusive per wizard run.
    case CreatorWizardClickThroughAccepted = 'creator.wizard.click_through_accepted';

    // Inbound webhook lifecycle — emitted by the webhook handler
    // controllers + Process*WebhookJob. Sprint 3 Chunk 2 sub-step
    // 7. The `signature_failed` case is a security event — admins
    // surface these in the audit-review queue; the response body
    // intentionally does NOT differentiate failure modes (single
    // error code per the chunk-2 plan's "Decisions documented for
    // future chunks" section). Distinct from IntegrationEvent
    // rows (which are vendor-payload archaeology, not audit
    // history) per Refinement 5.
    case IntegrationWebhookReceived = 'integration.webhook.received';
    case IntegrationWebhookProcessed = 'integration.webhook.processed';
    case IntegrationWebhookSignatureFailed = 'integration.webhook.signature_failed';

    // Bulk roster invitation (Sprint 3 Chunk 1, agency-side).
    case CreatorInvited = 'creator.invited';
    case BulkInviteStarted = 'bulk_invite.started';
    case BulkInviteCompleted = 'bulk_invite.completed';
    case BulkInviteFailed = 'bulk_invite.failed';

    // Magic-link invitation acceptance (Sprint 3 Chunk 4). Emitted by
    // SignUpService::acceptInvitationOnSignUp() when an invitee completes
    // sign-up via the magic-link path: User row gains a real password +
    // email_verified_at; AgencyCreatorRelation transitions prospect → roster.
    case CreatorInvitationAccepted = 'creator.invitation_accepted';

    // Admin per-field edit + approve / reject (Sprint 3 Chunk 4).
    // CreatorAdminFieldUpdated is emitted by AdminCreatorUpdateService
    // once per state-flipping field change. Same-value updates are
    // no-ops per #6 idempotency — they neither touch updated_at nor
    // emit this row. Metadata: {field, old_value, new_value, reason?}.
    case CreatorAdminFieldUpdated = 'creator.admin.field_updated';
    case CreatorApproved = 'creator.approved';
    case CreatorRejected = 'creator.rejected';

    // Manual KYC clearance + creator-driven resubmit (Sprint 4 Chunk 3).
    // CreatorKycManuallyVerified is emitted by the admin verify-identity
    // endpoint (D-c3-3) — a permanent compliance-sensitive identity
    // override. Metadata: {note?} and the actor is the acting admin;
    // the verified_by_user_id column carries the same attribution on the
    // row itself. CreatorApplicationReopened is emitted when a creator
    // reopens their own rejected application (D-c3-9), flipping
    // rejected → incomplete to re-enter the wizard.
    case CreatorKycManuallyVerified = 'creator.kyc.manually_verified';
    case CreatorApplicationReopened = 'creator.application.reopened';

    // Auto-emitted by Audited trait on related models. Each model
    // overrides auditAction() to produce snake_case subject naming
    // (the trait's default class_basename lowercase produces
    // unreadable names like 'creatortaxprofile.created').
    case CreatorTaxProfileCreated = 'creator_tax_profile.created';
    case CreatorTaxProfileUpdated = 'creator_tax_profile.updated';
    case CreatorTaxProfileDeleted = 'creator_tax_profile.deleted';
    case CreatorPayoutMethodCreated = 'creator_payout_method.created';
    case CreatorPayoutMethodUpdated = 'creator_payout_method.updated';
    case CreatorPayoutMethodDeleted = 'creator_payout_method.deleted';
    case AgencyCreatorRelationCreated = 'agency_creator_relation.created';
    case AgencyCreatorRelationUpdated = 'agency_creator_relation.updated';
    case AgencyCreatorRelationDeleted = 'agency_creator_relation.deleted';

    // Redacted notes-edit event (Sprint 6 Chunk 2a, D-2a-5). `internal_notes`
    // is deliberately EXCLUDED from AgencyCreatorRelation::auditableAllowlist()
    // (free-text, GDPR-sensitive), so the trait's auto `*.updated` row never
    // carries it. This event records the FACT of a notes change (actor +
    // timestamp via the subject + the acting guard) with NO before/after
    // content — accountability for edits to a sensitive field without copying
    // that content into the audit store. Emitted manually by
    // AgencyCreatorDetailController::update ONLY when the notes actually
    // changed (never on a rating-only edit). `internal_rating` edits keep the
    // trait's normal allowlisted before/after diff (AgencyCreatorRelationUpdated).
    case AgencyCreatorRelationNotesUpdated = 'agency_creator_relation.notes_updated';

    // AH-119 A3 — an admin or manager reassigned the member who owns a creator relationship (the
    // inbox "Mine" filter). Ids only (`from_user`, `to_user`); owner_user_id is deliberately NOT in
    // the relation's audit allowlist, so the trait's auto `*.updated` row never fires for it.
    case AgencyCreatorRelationOwnerChanged = 'agency_creator_relation.owner_changed';

    // AH-119 B2 — a sender edited or deleted their own message (either message table). Metadata is ids
    // only (`message_ulid`, `thread_ulid`), NEVER the text: the message row itself holds the original
    // and the withdrawn body, and no audit row ever copies them.
    case MessageEdited = 'message.edited';
    case MessageDeleted = 'message.deleted';

    // AH-051 (D-7) — admin-initiated relation verbs. These make an admin-driven
    // connection/termination FOREVER distinguishable from an agency-initiated
    // one (D-8 provenance — the distinct verb IS the record; invited_by_user_id
    // additionally stores the acting admin).
    //   - admin_requested: admin Door 1 (send-request on the creator's behalf) —
    //     mirrors the agency send path (rides the existing ConnectionRequestMail,
    //     no reason). NOT a NotificationType (the creator sees it in their
    //     connection-requests inbox, exactly like an agency-sent request).
    //   - admin_connected: admin Door 2 (direct-connect, records an offline
    //     agreement) — MANDATORY reason (the consent paper-trail). A
    //     NotificationType (the creator is notified immediately, dual-emit).
    //   - disconnected: admin disconnect (the platform's first termination,
    //     roster → ended) — MANDATORY reason. A NotificationType (both parties
    //     notified, dual-emit). The `reason` content is REDACTED from the audit
    //     store (carried in the audit `reason` field, never in before/after).
    case AgencyCreatorRelationAdminRequested = 'agency_creator_relation.admin_requested';
    case AgencyCreatorRelationAdminConnected = 'agency_creator_relation.admin_connected';
    case AgencyCreatorRelationDisconnected = 'agency_creator_relation.disconnected';

    // Creator blacklisting (Sprint 7, D-5). `creator.blacklisted` is the
    // dedicated semantic verb emitted MANUALLY by CreatorBlacklistController
    // on every blacklist write (agency-wide OR brand-scoped). It records the
    // FACT + actor + scope/type in metadata, with the `reason` content
    // REDACTED (never in before/after/metadata) — mirroring the
    // AgencyCreatorRelationNotesUpdated redaction pattern. `blacklist_reason`
    // is already absent from AgencyCreatorRelation::auditableAllowlist(), so
    // the trait's auto agency_creator_relation.updated row is redacted by
    // construction; this verb adds the named, queryable event on top.
    case CreatorBlacklisted = 'creator.blacklisted';

    // Auto-emitted by the Audited trait on BrandCreatorBlacklist (the brand-
    // scoped write path). `.created` on blacklist, `.deleted` on un-blacklist
    // (soft-delete, D-3). `reason` is excluded from the model's allowlist, so
    // neither row carries the free-text justification.
    case BrandCreatorBlacklistCreated = 'brand_creator_blacklist.created';
    case BrandCreatorBlacklistDeleted = 'brand_creator_blacklist.deleted';

    // Talent pools (Sprint 6 Chunk 2b). CRUD mirrors the brand.* verbs;
    // membership add/remove are net-new (the pivot-write surface has no
    // controller precedent — MembershipController is read-only and agency
    // adds go through invitations, not a direct pivot write).
    case TalentPoolCreated = 'talent_pool.created';
    case TalentPoolUpdated = 'talent_pool.updated';
    case TalentPoolArchived = 'talent_pool.archived';
    case TalentPoolRestored = 'talent_pool.restored';
    case TalentPoolCreatorAdded = 'talent_pool.creator_added';
    case TalentPoolCreatorRemoved = 'talent_pool.creator_removed';

    // Campaign CRUD (Sprint 8 Chunk 1, D-9). Logged MANUALLY by
    // CampaignController (the Brand precedent) — the free-text `brief` blob
    // is never snapshotted.
    case CampaignCreated = 'campaign.created';
    case CampaignUpdated = 'campaign.updated';

    // CampaignAssignment state-machine transitions (Sprint 8 Chunk 1, D-9).
    // These verbs ARE the board's future event vocabulary (the deferral
    // discipline) — they match the docs/10-BOARD-AUTOMATION.md §2 event-key
    // catalogue EXACTLY, so the board sprint stays purely additive. Note the
    // verb is NOT always the landing-state name: the transition INTO `approved`
    // fires `assignment.draft_approved`, INTO `posted` fires
    // `assignment.posted_by_creator`, INTO `payment_held` fires
    // `assignment.payment_funded`. `assignment.producing` is a campaign-module
    // transition verb (no board automation maps to it — the card waits for
    // draft_submitted). Logged at transition time by
    // CampaignAssignmentStateMachine; `assignment.cancelled` requires a reason.
    case AssignmentInvited = 'assignment.invited';
    // Sprint 8 Chunk 2 (D-7) — the agency re-offers after a creator counter.
    // A distinct verb (not a re-used `assignment.invited`) so the re-offer is
    // legible in the trail, carrying the new agreed-fee in metadata. Logged by
    // CampaignAssignmentStateMachine::reinvite() (`countered → invited`).
    case AssignmentReInvited = 'assignment.re_invited';
    case AssignmentDeclined = 'assignment.declined';
    case AssignmentCountered = 'assignment.countered';
    case AssignmentAccepted = 'assignment.accepted';
    case AssignmentContracted = 'assignment.contracted';
    case AssignmentProducing = 'assignment.producing';
    case AssignmentDraftSubmitted = 'assignment.draft_submitted';
    case AssignmentRevisionRequested = 'assignment.revision_requested';
    case AssignmentDraftApproved = 'assignment.draft_approved';
    // Sprint 9 Chunk 2 (D-3) — the agency REJECTS a submitted draft, a new
    // dedicated terminal edge (`draft_submitted → rejected`, mandatory reason).
    // Distinct from `assignment.cancelled`: rejection is the review-time
    // outcome, routed by the board catalogue to a distinct "stalled" column
    // (docs/10-BOARD-AUTOMATION.md). The board sprint consumes this verb (the
    // deferral discipline). Logged by CampaignAssignmentStateMachine::rejectDraft().
    case AssignmentDraftRejected = 'assignment.draft_rejected';
    // AH-069 (D3) — the approval COMPLETED the assignment, because the campaign
    // hands off at approval (`creator_posts_content = false`). A distinct verb
    // rather than a re-used `assignment.draft_approved`, for two reasons that
    // both bite: the trail has to distinguish "approved, now waiting on a post"
    // from "approved, and that was the end", and every listener in the fan-out
    // gates on the VERB — so a shared verb would have made the completion
    // invisible to the ones that need it and indistinguishable to the rest.
    // Logged by CampaignAssignmentStateMachine::completeOnApproval(), chained
    // from the approve path inside the SAME transaction.
    case AssignmentCompletedOnApproval = 'assignment.completed_on_approval';
    // AH-118 — the agency edited the offer amount of an assignment that has no
    // contract yet. NOT a transition (the status does not move), so it is logged
    // by AssignmentOfferEditor and never goes through the state machine.
    case AssignmentOfferEdited = 'assignment.offer_edited';
    // PL-6.1 — the agency told a wave candidate they were NOT SELECTED. A transition of its own (the assignment ends with the reason
    // `not_selected`); deliberately not `assignment.cancelled`, which erasure and the Dropped automation key on. Payload: ids and
    // codes only, `has_note` as a boolean, never the note.
    case AssignmentNotSelected = 'assignment.not_selected';
    // PL-6.2 — a creator who was Confirmed (the brief was sent) declined with a reason. A transition of its own (the assignment ends with
    // the reason `declined_after_confirmed`), not `assignment.cancelled`. Payload: ids and codes, never the reason.
    case AssignmentDeclinedAfterConfirmed = 'assignment.declined_after_confirmed';
    // PL-6.2 — sending the brief (Stage 1). Every payload is literal keys: ids, a version number, counts, words and flags. NEVER the
    // creator's reason, the notes for creators, a name or a script text. `handoff.brief_sent`, `.brief_updated`, `.reminder_sent`,
    // `.ack_overdue` and `.agency_alert` are also notification types (a NotificationType value must be a live audit verb).
    case HandoffBriefSent = 'handoff.brief_sent';
    case HandoffBriefResent = 'handoff.brief_resent';
    case HandoffBriefUpdated = 'handoff.brief_updated';
    case HandoffDatesChanged = 'handoff.dates_changed';
    case HandoffBriefViewed = 'handoff.brief_viewed';
    case HandoffBriefAcknowledged = 'handoff.brief_acknowledged';
    case HandoffBriefDeclined = 'handoff.brief_declined';
    case HandoffSettingsUpdated = 'handoff.settings_updated';
    case HandoffReminderSent = 'handoff.reminder_sent';
    case HandoffAckOverdue = 'handoff.ack_overdue';
    case HandoffAgencyAlert = 'handoff.agency_alert';
    case HandoffFootageCreator = 'handoff.footage_creator';

    // PL-6.3 footage. Metadata: ids, counts and codes only. Never a file name, the creator's "what I said" text, a re-film note or any
    // link to a clip. `handoff.footage_uploaded`, `.footage_submitted`, `.footage_resubmitted`, `.footage_clip_approved`,
    // `.footage_refilm_asked`, `.footage_clip_downloaded`, `.footage_approved`, `.footage_slots_changed`.
    case HandoffFootageUploaded = 'handoff.footage_uploaded';
    case HandoffFootageSubmitted = 'handoff.footage_submitted';
    case HandoffFootageResubmitted = 'handoff.footage_resubmitted';
    case HandoffFootageClipApproved = 'handoff.footage_clip_approved';
    case HandoffFootageRefilmAsked = 'handoff.footage_refilm_asked';
    case HandoffFootageClipDownloaded = 'handoff.footage_clip_downloaded';
    case HandoffFootageApproved = 'handoff.footage_approved';
    case HandoffFootageSlotsChanged = 'handoff.footage_slots_changed';
    case AssignmentPostedByCreator = 'assignment.posted_by_creator';
    case AssignmentLiveVerified = 'assignment.live_verified';
    // Verification-resolution chunk — the agency's resolution of a FAILED
    // auto-verification (a `posted`/`not_found`|`mismatch` assignment).
    //   - ManuallyVerified (ACT1): the human OVERRIDE — `posted → manually_verified`
    //     (mandatory reason). EXPLICITLY distinct from `assignment.live_verified`
    //     ("a real pass"): this verb is the audit trail answering "why was this
    //     paid despite failing verification". Logged by the machine's manuallyVerify().
    //   - ResubmitRequested (ACT2): the agency sends the assignment BACK for a
    //     FRESH post — the `posted → approved` machine edge (the creator re-uses
    //     the existing approved→submit-post-URL surface). Logged by the machine.
    //   - ResubmitRequestedInPlace (ACT3): the agency NUDGES the creator to fix
    //     the post URL in place — NO state transition (the card stays in
    //     posted/failed). A self-describing verb distinct from the fresh-resubmit
    //     edge (different board movement). Hand-written by the resolution endpoint;
    //     the creator's actual in-place URL edit audits separately
    //     (PostedContentUpdated) as its own mutation.
    //   - PostedContentUpdated: the creator's in-place posted-content edit — the
    //     free-text post_url is NOT snapshotted (the hand-written-audit discipline);
    //     the row records the FACT + the posted-content id. Re-arms verification.
    case AssignmentManuallyVerified = 'assignment.manually_verified';
    case AssignmentResubmitRequested = 'assignment.resubmit_requested';
    case AssignmentResubmitRequestedInPlace = 'assignment.resubmit_requested_in_place';
    case AssignmentPostedContentUpdated = 'assignment.posted_content_updated';
    case AssignmentPaymentFunded = 'assignment.payment_funded';
    case AssignmentPaymentReleased = 'assignment.payment_released';
    case AssignmentCancelled = 'assignment.cancelled';

    // AH-056 (Jobs Board chunk 3, D1/D5) — a creator applied to a campaign
    // listed on the jobs board.
    //
    // ⚠ The noun is `campaign_application`, NOT `application`. Two reasons:
    // the house convention is <subject-keyed-to-table>.<verb> and the table is
    // `campaign_applications`; and a bare `application.*` would read as the
    // CREATOR ONBOARDING application (`creator.submitted`'s subject, and the
    // thing `Creator::application_status` refers to), which is an entirely
    // different domain object. The kickoff wrote `application.*` as shorthand;
    // this is the §5.32 reinterpretation of it.
    //
    // Audit-only — deliberately NOT a NotificationType this chunk. The agency
    // side of the loop (a notification telling the agency someone applied) is
    // owned by chunk 4, which adds the type against this already-live verb; the
    // arc deploys as one release, so no production gap exists where an agency
    // could miss an application. Adding an unconsumed type now would put a dead
    // row in the LIVE_TYPES allowlist, which is not a dumping ground.
    //
    // The free-text apply `note` is NEVER snapshotted — the hand-written-audit
    // discipline the assignment `notes`/`cancelled_reason` columns established.
    // The row records the FACT plus the campaign/creator ids.
    case CampaignApplicationSubmitted = 'campaign_application.submitted';

    // AH-058 (Jobs Board chunk 4, D2/D4) — the agency's two answers to an
    // application. Both are hand-written by their controller (the application
    // status enum has no state machine — its docblock puts the source guard at
    // the call site) and both are also NotificationTypes, so the creator hears
    // the answer they were waiting for.
    //
    // `accepted` is the audit row for the APPLICATION's flip only. The
    // assignment the accept also creates writes its OWN `assignment.invited`
    // row through the shared invitation service, so the two facts stay
    // separately auditable: one campaign_application row moved to accepted, and
    // one campaign_assignment row was born.
    //
    // `rejected` covers BOTH causes — an agency rejecting a pending application
    // and a campaign going terminal with pending applications on it (D5). The
    // cause travels in the metadata (`cause`), not in a second verb: the fact
    // recorded is identical and a `campaign_application.auto_rejected` sibling
    // would double the vocabulary, both tripwires and 24 locales of copy to
    // record who pressed the button — which the actor column already says.
    case CampaignApplicationAccepted = 'campaign_application.accepted';
    case CampaignApplicationRejected = 'campaign_application.rejected';

    // AH-056 (Jobs Board chunk 3, D6/D8) — a campaign was listed on the jobs
    // board and its rostered creators were told. Single-direction: it reaches
    // CREATORS only (the agency performed the action, so it is not news to
    // them), which is why it is one verb and not a directional pair.
    //
    // Subject is the CAMPAIGN, so the noun is `campaign.*` rather than
    // `campaign_application.*` — the application does not exist yet when this
    // fires, and cannot: the stamp precedes any application row (D7).
    //
    // This one IS a NotificationType (unlike the apply verb above), so it joins
    // the one-vocabulary tie and rides both tripwires.
    case CampaignJobPosted = 'campaign.job_posted';

    // Sprint 11 (D-7) — the two dual-recipient message-notification verbs. They
    // exist ONLY to satisfy NotificationType's one-vocabulary tie (a notification
    // type's value must be a live AuditAction value); NO audit row is ever
    // written on message-send (D-17 — messages are their own append-only log).
    // Two verbs (not one) so each recipient direction carries its own type +
    // its own prefs toggle (no "receive-but-can't-toggle" dead control).
    case MessageReceivedByCreator = 'message.received_by_creator';
    case MessageReceivedByAgency = 'message.received_by_agency';

    // AH-010 — the two dual-recipient RELATIONSHIP-message verbs (1:1 connected
    // agency↔creator messaging, distinct from the campaign-assignment thread
    // above). Same rationale as the campaign pair: they exist ONLY to satisfy
    // NotificationType's one-vocabulary tie; NO audit row is written on send
    // (relationship messages are their own append-only log). Two verbs so each
    // direction carries its own type + prefs toggle.
    case MessageRelationshipReceivedByCreator = 'message.relationship_received_by_creator';
    case MessageRelationshipReceivedByAgency = 'message.relationship_received_by_agency';

    // Sprint 12 Chunk 1 (D-9) — a human dragged a card to another column on the
    // campaign board. The one net-new board verb (the messaging-verb precedent +
    // its tripwire ripple). Board state is a VISUALIZATION layer (§4.4): a manual
    // move records the FACT (this row) + a board_card_movements row
    // (triggered_by=user), but drives NO business logic — moving a card to "Paid"
    // does NOT release payment. Audit-only: it is NOT a NotificationType (no
    // notification fires on a manual move), so it does not join the one-vocabulary
    // tie. `reason` is OPTIONAL (NOT requiresReason()). Automation moves are
    // system-driven and record ONLY the movement row (no audit row).
    case BoardCardMovedManually = 'board.card_moved_manually';

    // Sprint 12 Chunk 3 — the two time-triggered overdue event keys + the
    // reset-to-defaults verb. ⚠ The two overdue verbs write NO audit row: they
    // ride BoardAutomationService::processEvent (movement-only — the Ch1
    // dual-trail invariant that automation moves never write an audit row). They
    // exist as the board event-key vocabulary (to seed/reference an automation +
    // satisfy the one-vocabulary tie). Like board.card_moved_manually, all three
    // are audit-only — NOT NotificationType cases (no NotificationTypeEnumTest
    // ripple). Only board.reset writes an audit row: a deliberate destructive
    // config action (D-7), not an automation move.
    case AssignmentPostingOverdue = 'assignment.posting_overdue';
    case AssignmentDraftOverdue = 'assignment.draft_overdue';
    case BoardReset = 'board.reset';

    // Sprint 13 — Admin panel core. Platform-admin-only verbs (NOT
    // NotificationType cases — admin actions notify through the admin
    // consumer shell, not the creator/agency notification vocabulary).
    //   - agency.suspended / agency.reactivated: the net-new agency
    //     lifecycle controls (D-3). Suspend carries a MANDATORY reason;
    //     reactivate clears the suspension (reason optional).
    //   - admin.impersonation_started / admin.impersonation_ended: the
    //     dual-session support tool (D-9). Start carries a MANDATORY
    //     reason (no reason → no impersonation); the persistent
    //     admin_impersonation_sessions row is the §6.8 log of record.
    //     Every action taken WHILE impersonating is dual-audited via the
    //     audit_logs.impersonator_user_id column, NOT via these two
    //     start/end verbs.
    //   - feature_flag.toggled: the DB-backed Pennant toggle UI (D-6).
    //     Carries a MANDATORY reason on every flip (activate OR
    //     deactivate); metadata records {flag, enabled}.
    case AgencySuspended = 'agency.suspended';
    case AgencyReactivated = 'agency.reactivated';
    case AdminImpersonationStarted = 'admin.impersonation_started';
    case AdminImpersonationEnded = 'admin.impersonation_ended';
    case FeatureFlagToggled = 'feature_flag.toggled';

    // AH-087 — admin acting on another user's 2FA, from the agency-members
    // drill-in. `user.*`-rooted rather than `mfa.*` DELIBERATELY: every
    // existing mfa.* verb means "the user did this to themself" (the
    // self-service enable/confirm/disable/regenerate path), and the closest
    // existing precedent for "an admin changed a named user's account state"
    // is the user.suspended / user.unsuspended pair — which is already
    // reason-gated below, the exact treatment these need. Keeping the admin
    // verbs out of mfa.* leaves that namespace's meaning intact and makes an
    // admin-driven reset FOREVER distinguishable from a self-service disable
    // (the AH-051 admin_connected-vs-created distinction, same reasoning).
    //
    // NOT NotificationType cases: the affected user is reached by EMAIL only
    // (three mailables — reset / exempted / exemption-removed), the
    // deliberately email-only posture the blacklist notice established. There
    // is no in-app half to toggle and no preference row to own.
    case UserMfaReset = 'user.mfa_reset';
    case UserMfaExempted = 'user.mfa_exempted';
    case UserMfaExemptionRemoved = 'user.mfa_exemption_removed';

    // AH-090 — the platform automation-rule CRUD (D6). Configuring a rule that
    // auto-connects creators to an agency is a platform-BEHAVIOUR change, the
    // same class feature_flag.toggled covers, so all four are reason-gated
    // below — including delete and the disable direction of toggle, because the
    // reason is the only record of intent once the row is gone.
    //
    // These are the CONFIGURATION verbs. A rule FIRING writes
    // agency_creator_relation.admin_connected (unchanged, already reason-gated)
    // with actor_type=system — deliberately the same verb a human Door 2 write
    // uses, so "how did this relation come to exist" has one answer to look up
    // and the actor tells you who decided.
    //
    // Audit-only: NOT NotificationType cases (nobody is notified that an
    // operator edited a rule), so no NotificationTypeEnumTest ripple — the
    // board.* automation verbs already establish that shape.
    //
    // ⚠ Divergence from board_automations, deliberately: board automation MOVES
    // write no audit row at all (the Ch1 movement-only dual-trail invariant),
    // while these fires do. The board precedent governs the table shape, not the
    // audit posture: the subject here is a cross-tenant commercial relationship,
    // not a card's position inside one agency's board.
    case AutomationRuleCreated = 'automation_rule.created';
    case AutomationRuleUpdated = 'automation_rule.updated';
    case AutomationRuleDeleted = 'automation_rule.deleted';
    case AutomationRuleToggled = 'automation_rule.toggled';

    // AH-091 — Agency Files library chunk A. Mirrors the brand.* verbs (no
    // reason required — an ordinary content-management action, not an
    // accountability-critical override). `agency_file.deleted` is written
    // AFTER the object-first delete has already succeeded (D5) — never on a
    // failed delete, since a failed delete throws before the row soft-deletes.
    case AgencyFileUploaded = 'agency_file.uploaded';
    case AgencyFileDeleted = 'agency_file.deleted';

    // PL-1.1 — brand client files and waves. Ordinary content management: no reason required, no notification tie.
    // `wave.updated` is written only when something changed; the brand_file rows only after the object-first work succeeded.
    case WaveCreated = 'wave.created';
    case WaveUpdated = 'wave.updated';
    case BrandFileUploaded = 'brand_file.uploaded';
    case BrandFileDeleted = 'brand_file.deleted';

    // PL-1.3 — the wave project tracker. One audit row per request, literal payload keys, ids only for a user
    // (`from_user`, `to_user`, the AH-119 A3 precedent). `wave_steps.provisioned` is written once, by the
    // provisioner, when a wave gets its default steps (at creation or on first open).
    case WaveStepsProvisioned = 'wave_steps.provisioned';
    case WaveStepAdded = 'wave_step.added';
    case WaveStepUpdated = 'wave_step.updated';
    case WaveStepRemoved = 'wave_step.removed';
    case WaveStreamRemoved = 'wave_stream.removed';
    case WaveStreamAdded = 'wave_stream.added';

    // PL-2.1 — the strategy workspace (USPs). One audit row per request, literal payload keys: ids (ulids), colour keys,
    // counts and field NAMES, never the card text. `wave_usp.updated` is written only when a field changed.
    case WaveUspCreated = 'wave_usp.created';
    case WaveUspUpdated = 'wave_usp.updated';
    case WaveUspReordered = 'wave_usp.reordered';
    case WaveUspDeleted = 'wave_usp.deleted';
    case WaveAudienceTitleUpdated = 'wave.audience_title_updated';

    // PL-2.1 — personas and their angles. Same rules: ids (market ulids), counts and field NAMES; never the persona name
    // or any card text. `wave_persona.updated` and `wave_persona_angle.updated` only when a field changed.
    case WavePersonaCreated = 'wave_persona.created';
    case WavePersonaUpdated = 'wave_persona.updated';
    case WavePersonaDeleted = 'wave_persona.deleted';
    case WavePersonaCopied = 'wave_persona.copied';
    case WavePersonaAngleAdded = 'wave_persona_angle.added';
    case WavePersonaAngleUpdated = 'wave_persona_angle.updated';
    case WavePersonaAngleRemoved = 'wave_persona_angle.removed';

    // PL-2.2 — the messaging matrix. ONE audit row per write request (one cell or up to 48): ids (ulids), the market ulid,
    // code, counts, the levels written (counts by level) and field NAMES; never the rationale or the message line.
    // Erasure decision: none needed. The metadata holds no creator, user or personal data (ids and counts only), as the
    // `wave_persona.*` actions; the table `wave_matrix_cells` is NotApplicable in the ErasureRegistry. Written only when
    // something changed.
    case WaveMatrixCellSaved = 'wave_matrix_cell.saved';

    // PL-2.2 ruling change R2 — "Use the matrix line": a hand-written angle becomes the synced one of its cell. One row
    // per conversion; ids, market ulid, the cell's level and a count; never a text. Written only when it converted.
    case WavePersonaAngleMatrixLineUsed = 'wave_persona_angle.matrix_line_used';

    // PL-2.3 — concepts. One row per request; ids (ulids), the market ulid, counts, field NAMES, flags and, for an image,
    // its MIME type and size. NEVER a title or card text, a link URL or title, or what a client contact said: the
    // decision row says only that a decision was made, its status and whether a note or comment exists
    // (`has_note`, `has_comment`). Erasure: the payloads hold no creator or user data (ids and counts); the five tables
    // are decided in the ErasureRegistry. `wave_concept.updated`, `wave_concept_link.updated` only when something changed.
    case WaveConceptCreated = 'wave_concept.created';
    case WaveConceptUpdated = 'wave_concept.updated';
    case WaveConceptDuplicated = 'wave_concept.duplicated';
    case WaveConceptDeleted = 'wave_concept.deleted';
    case WaveConceptDecided = 'wave_concept.decided';
    case WaveConceptImageAdded = 'wave_concept_image.added';
    case WaveConceptImageRemoved = 'wave_concept_image.removed';
    case WaveConceptLinkAdded = 'wave_concept_link.added';
    case WaveConceptLinkUpdated = 'wave_concept_link.updated';
    case WaveConceptLinkRemoved = 'wave_concept_link.removed';

    // PL-2.5 — strategy completion marks and internal notes. One row per request, literal payload keys: ids (ulids), the
    // step name, a market ulid, a reason word and counts. NEVER a note body: a note row carries only its length.
    // `wave_strategy.reopened` is written for a person's Reopen (`reason` manual) and for a mark dropped because the step's
    // last record went (`reason` emptied). Erasure: ids and counts only; both tables are decided in the ErasureRegistry.
    case WaveStrategyCompleted = 'wave_strategy.completed';
    case WaveStrategyReopened = 'wave_strategy.reopened';
    case WaveStrategyNoteCreated = 'wave_strategy_note.created';
    case WaveStrategyNoteUpdated = 'wave_strategy_note.updated';
    case WaveStrategyNoteDeleted = 'wave_strategy_note.deleted';

    // PL-3.1 — a wave's creators. One row per request (an add of several creators writes one row per creator); LITERAL payload
    // keys: ids (ulids), the market ulid, the slot, counts, an enum value and a list of changed FIELD NAMES. NEVER the client's
    // name, note or comment (`has_note`, `has_comment` only) and never a creator's name. Erasure: ids and counts only; both
    // tables are decided in the ErasureRegistry (the decision's note and comment are scrubbed when the creator is erased).
    case WaveCreatorAdded = 'wave_creator.added';
    case WaveCreatorUpdated = 'wave_creator.updated';
    case WaveCreatorReplaced = 'wave_creator.replaced';
    case WaveCreatorRemoved = 'wave_creator.removed';
    case WaveCreatorDecided = 'wave_creator.decided';
    case WaveCreatorCardMoved = 'wave_creator.card_moved';

    // PL-3.2a — a creator's scripts. LITERAL payload keys: the wave, market and script ulids, the script number, the creator id,
    // counts and a list of changed FIELD NAMES. NEVER the angle, a hook's text or a description (no script text in any audit
    // row). Erasure: ids and counts only; the three tables are decided in the ErasureRegistry.
    case WaveScriptCreated = 'wave_script.created';
    case WaveScriptUpdated = 'wave_script.updated';
    case WaveScriptDeleted = 'wave_script.deleted';
    case WaveScriptArchived = 'wave_script.archived';
    case WaveScriptRestored = 'wave_script.restored';
    case WaveScriptHookCreated = 'wave_script_hook.created';
    case WaveScriptHookUpdated = 'wave_script_hook.updated';
    case WaveScriptHookDuplicated = 'wave_script_hook.duplicated';
    case WaveScriptHookDeleted = 'wave_script_hook.deleted';

    // PL-3.2b — lines, B-roll, reference images and the market's script languages. LITERAL payload keys: ids (wave, market,
    // script, line, broll, image, owner), the script number, positions and counts, the language CODES added or removed, a block
    // kind, a MIME type and a byte size, and a list of changed FIELD NAMES. NEVER a script text, a B-roll description or an image
    // file name. Erasure: ids and counts only; the five new tables are decided in the ErasureRegistry (scripts and their images
    // are KEPT as agency work when a creator is erased: ruling 5).
    case WaveMarketScriptLanguagesUpdated = 'wave_market_script_languages.updated';
    case WaveScriptHookReordered = 'wave_script_hook.reordered';
    case WaveScriptLineCreated = 'wave_script_line.created';
    case WaveScriptLineUpdated = 'wave_script_line.updated';
    case WaveScriptLineDuplicated = 'wave_script_line.duplicated';
    case WaveScriptLineDeleted = 'wave_script_line.deleted';
    case WaveScriptLineReordered = 'wave_script_line.reordered';
    case WaveScriptBrollCreated = 'wave_script_broll.created';
    case WaveScriptBrollDeleted = 'wave_script_broll.deleted';
    case WaveScriptBrollReordered = 'wave_script_broll.reordered';
    case WaveScriptImageAdded = 'wave_script_image.added';
    case WaveScriptImageRemoved = 'wave_script_image.removed';
    case WaveScriptImageReordered = 'wave_script_image.reordered';

    // PL-3.3 — script review. LITERAL payload keys: ids (wave, market, script), the version number, the two STATUS values of a
    // move, counts, flags. NEVER a client name, note, comment or any script text (`has_note`, `has_comment` only). Erasure: ids,
    // numbers and counts only; the three new tables are decided in the ErasureRegistry.
    case WaveScriptStatusChanged = 'wave_script.status_changed';
    case WaveScriptVersionSent = 'wave_script_version.sent';

    /** PL-3.3: an agency user recorded the client's decision on a script version. Literal keys, never the name, note or comment. */
    case WaveScriptDecided = 'wave_script.decided';

    /** PL-3.3: a new wave started from an earlier one (option A: strategy rows now, concept images by a queued job). Counts only. */
    case WaveCopied = 'wave.copied';

    // Campaign attachments from the Files library, chunk B (AH-092). A
    // linkage action on the campaign, not a library action on the file — the
    // file's own audit trail (above) is unaffected by any of these. No
    // reason required, mirroring agency_file.* (ordinary content management,
    // not an accountability-critical override).
    case CampaignAttachmentAdded = 'campaign_attachment.added';
    case CampaignAttachmentVisibilityChanged = 'campaign_attachment.visibility_changed';
    case CampaignAttachmentRemoved = 'campaign_attachment.removed';

    // PL-4.1 — client people of a brand and their sign-in. Literal payload keys, ids and enum words only: never a name, an
    // email, a code or a token. Client actors are written with `actor_type = 'client_person'` and the person id as `actor_id`;
    // staff actions have the staff user as actor and the person as the subject. Failures are written only for a person who
    // is on the brand's list. No reason required (ordinary list management).
    case ClientPersonAdded = 'client_person.added';
    case ClientPersonInvitationSent = 'client_person.invitation_sent';
    case ClientPersonReinvited = 'client_person.reinvited';
    case ClientPersonAccessRemoved = 'client_person.access_removed';
    case ClientPersonErased = 'client_person.erased';
    case ClientPersonSignedIn = 'client_person.signed_in';
    case ClientPersonSignedOut = 'client_person.signed_out';
    case ClientPersonSignInFailed = 'client_person.sign_in_failed';

    // PL-4.2 — what an agency shares with a brand's people, and the "Notify client" press. Literal payload keys, ids and enum
    // words and counts only: never a name, an email, a text or a count of people by name. A client's VIEW of a section is not an
    // audit row (volume); it lives in `client_section_views`. No reason required (ordinary content management).
    case WaveClientShareOn = 'wave_client_share.on';
    case WaveClientShareOff = 'wave_client_share.off';
    case WaveClientCreatorPutForward = 'wave_client_creator.put_forward';
    case WaveClientCreatorWithdrawn = 'wave_client_creator.withdrawn';
    case WaveClientConceptPutForward = 'wave_client_concept.put_forward';
    case WaveClientConceptWithdrawn = 'wave_client_concept.withdrawn';
    case ClientNotified = 'client.notified';

    // PL-5.1 — what the brand's people answer and write, and what the agency records for them. Literal payload keys, ids and enum words
    // only: NEVER a name, a reason, a comment or a note (a third party's words). No reason is required at the audit layer (the
    // on-behalf reason is a stored column, checked by the service).
    case WaveClientAnswerRecorded = 'wave_client_answer.recorded';
    case WaveClientAnswerWithdrawn = 'wave_client_answer.withdrawn';
    case WaveClientAnswerRecordedOnBehalf = 'wave_client_answer.recorded_on_behalf';
    /** A client's creator answer could not move a card that is already past Selected; the agency is warned (ids only). */
    case WaveClientCardNotMoved = 'wave_client_answer.card_not_moved';
    case WaveConceptVersionMade = 'wave_concept_version.made';
    case WaveClientCommentPosted = 'wave_client_comment.posted';
    case WaveClientCommentEdited = 'wave_client_comment.edited';
    case WaveClientCommentDeleted = 'wave_client_comment.deleted';
    case WaveClientCommentResolved = 'wave_client_comment.resolved';
    case WaveClientCommentReopened = 'wave_client_comment.reopened';
    case WaveClientCommentTextRemoved = 'wave_client_comment.text_removed';
    case WaveStrategyNoteReplied = 'wave_strategy_note.replied';
    // PL-6X.1: the client onboarding questionnaire, its files and comments, the brand's booking link, and the creator's extra files.
    // Ids and codes only: never an answer, a file name, a link or an e-mail address.
    case QuestionnaireSent = 'questionnaire.sent';
    case QuestionnaireSubmitted = 'questionnaire.submitted';
    case QuestionnaireChangedAfterSubmit = 'questionnaire.changed_after_submit';
    case QuestionnaireFileAdded = 'questionnaire.file_added';
    case QuestionnaireFileRemoved = 'questionnaire.file_removed';
    case QuestionnaireUspsUsed = 'questionnaire.usps_used';
    case QuestionnaireCommentPosted = 'questionnaire_comment.posted';
    case QuestionnaireCommentEdited = 'questionnaire_comment.edited';
    case QuestionnaireCommentDeleted = 'questionnaire_comment.deleted';
    case QuestionnaireCommentResolved = 'questionnaire_comment.resolved';
    case QuestionnaireCommentReopened = 'questionnaire_comment.reopened';
    case QuestionnaireCommentTextRemoved = 'questionnaire_comment.text_removed';
    case BrandClientSettingsUpdated = 'brand_client_settings.updated';
    case FootageExtraAdded = 'footage_extra.added';
    case FootageExtraRemoved = 'footage_extra.removed';
    case FootageExtraDownloaded = 'footage_extra.downloaded';
    // PL-6X.2: a client person invites a colleague; a client person adds a file; the agency asks for a file. Ids and codes only: no name, address,
    // file name, title or link.
    case ClientTeamInvited = 'client_team.person_added';
    case ClientFileAdded = 'client_file.uploaded';
    case ClientFileRemoved = 'client_file.removed';
    case FileRequestCreated = 'file_request.created';
    case FileRequestWithdrawn = 'file_request.withdrawn';
    case FileRequestFulfilled = 'file_request.fulfilled';
    // PL-7.1: video editing. Ids and codes only: never the editing notes, a message, a file name, an address or a link. Some values are also
    // notification types (the one-vocabulary tie): `job_assigned`, `job_unassigned`, `job_claimed`, `question_posted`, `answer_posted`,
    // `pool_grew` and `script_changed`; the last two are the bell's words for what `job_created` and `job_changed` record.
    case EditingJobCreated = 'editing.job_created';
    case EditingJobChanged = 'editing.job_changed';
    case EditingJobAssigned = 'editing.job_assigned';
    case EditingJobUnassigned = 'editing.job_unassigned';
    case EditingJobClaimed = 'editing.job_claimed';
    case EditingJobReleased = 'editing.job_released';
    // Staging walk, part 4: the agency gave a held job out (`job_released`, above, is the editor giving a job back).
    case EditingJobReleasedToPool = 'editing.job_released_to_pool';
    case EditingJobNotesSaved = 'editing.job_notes_saved';
    case EditingJobDueChanged = 'editing.job_due_changed';
    case EditingWaveSettingsSaved = 'editing.wave_settings_saved';
    case EditingFootageDownloaded = 'editing.footage_downloaded';
    case EditingQuestionPosted = 'editing.question_posted';
    case EditingAnswerPosted = 'editing.answer_posted';
    case EditingMessageEdited = 'editing.job_message_edited';
    case EditingMessageRemoved = 'editing.job_message_removed';
    case EditingPoolGrew = 'editing.pool_grew';
    case EditingScriptChanged = 'editing.script_changed';
    case EditingKitFileAdded = 'editing.kit_file_added';
    case EditingKitFileRemoved = 'editing.kit_file_removed';
    case EditingKitFileDownloaded = 'editing.kit_file_downloaded';
    // PL-7.2: final ads. Ids, numbers and the container word only: never a file name or a link. `job_submitted` is also the bell's word.
    case EditingAdVersionUploaded = 'editing.ad_version_uploaded';
    case EditingAdDownloaded = 'editing.ad_downloaded';
    case EditingJobSubmitted = 'editing.job_submitted';
    // PL-7.3: review and revision rounds. Ids, numbers and words only: never a comment, a note, a drawing or a file name.
    // `ad_changes_requested`, `job_resubmitted` and `job_approved` are also the bell's words.
    case EditingCommentAdded = 'editing.comment_added';
    case EditingCommentEdited = 'editing.comment_edited';
    case EditingCommentRemoved = 'editing.comment_removed';
    // PL-7.3 walk C1: a reply under a comment (its edit and removal use the two cases above).
    case EditingCommentReplied = 'editing.comment_replied';
    case EditingAdApproved = 'editing.ad_approved';
    case EditingAdChangesRequested = 'editing.ad_changes_requested';
    case EditingRoundOpened = 'editing.round_opened';
    case EditingJobResubmitted = 'editing.job_resubmitted';
    case EditingJobApproved = 'editing.job_approved';
    // PL-8 Stage 1 Part 1: client ad review. A batch sent to the brand, its downloads switch, its withdrawal. Ids, counts and a flag only:
    // never a batch name, a note, a comment or a link. Client comments reuse `editing.comment_*` with the `audience` word.
    case ClientAdBatchSent = 'client_ad_batch.sent';
    case ClientAdBatchDownloadsChanged = 'client_ad_batch.downloads_changed';
    case ClientAdBatchWithdrawn = 'client_ad_batch.withdrawn';
    // PL-8 Stage 1 Part 2: the brand's Submit (actor: the client person), a sending again, the agency forwarding a submission to the
    // editor, a client download, and a card that a batch could not move. Ids, counts and words only.
    case ClientAdBatchSubmitted = 'client_ad_batch.submitted';
    case ClientAdBatchSentAgain = 'client_ad_batch.sent_again';
    case ClientAdSubmissionForwarded = 'client_ad_submission.forwarded';
    case ClientAdDownloaded = 'client_ad.downloaded';
    case ClientAdBatchCardNotMoved = 'client_ad_batch.card_not_moved';

    // PL-7.1 Part R (rulings R-6 and 1, 2026-12-08): a platform admin removed a member from an agency (reason required, kept in this
    // entry only); a removed member came back by accepting a new invitation (the same `agency_users` row, re-activated). Ids and codes.
    case AgencyMemberRemoved = 'agency.member_removed';
    case AgencyMemberReturned = 'agency.member_returned';

    // PL-9.1: AI drafts. Somebody asked for a draft, accepted some, threw some away; a platform admin set or took away a spending limit
    // (reason required). Ulids, words, amounts and counts only: never a text that was sent or written, never the provider's answer.
    case AiRunAsked = 'ai_run.asked';
    case AiDraftsAccepted = 'ai_drafts.accepted';
    case AiDraftsThrownAway = 'ai_drafts.thrown_away';
    case AiLimitSet = 'ai_limit.set';
    case AiLimitRemoved = 'ai_limit.removed';

    /**
     * True when the action requires a non-empty reason at the service layer.
     *
     * Mirrors docs/05-SECURITY-COMPLIANCE.md §3.3. The HTTP layer enforces
     * this via the `action.reason` middleware (X-Action-Reason header).
     * The service layer enforces it in {@see AuditLogger::log()}.
     */
    public function requiresReason(): bool
    {
        return match ($this) {
            self::AuthAccountUnlocked,
            self::UserSuspended,
            self::UserUnsuspended,
            self::UserDeleted,
            self::AccountErased,
            // AH-104c: the claim answers "who took this account, and why".
            self::AccountErasureStarted,
            self::AccountErasureHeld,
            self::AccountErasureHoldReleased,
            // Cancel always carries a mandatory reason (D-9 — the
            // `cancelled_reason` column + this gate enforce it).
            self::AssignmentCancelled,
            // Reject always carries a mandatory reason (Sprint 9 Chunk 2, D-3 —
            // the review feedback is the rejection rationale; the controller
            // also persists it on the draft's `review_feedback`).
            self::AssignmentDraftRejected,
            // Manual-verify always carries a mandatory reason (verification-
            // resolution chunk, D-4 — the override must answer "why was this paid
            // despite failing verification"). Carried in the audit `reason` field.
            self::AssignmentManuallyVerified,
            // Sprint 13 — admin panel. Suspending an agency, starting an
            // impersonation, and toggling a feature flag are each
            // accountability-critical actions that must answer "why":
            //   - agency.suspended cuts off every agency user's login (D-3),
            //   - admin.impersonation_started opens a privileged dual session (D-9),
            //   - feature_flag.toggled flips platform behaviour at runtime (D-6).
            // Reactivate / impersonation-end do NOT require a reason (they
            // restore the default/safe state).
            self::AgencySuspended,
            self::AdminImpersonationStarted,
            self::FeatureFlagToggled,
            // AH-051 (D-7) — admin Door 2 (direct-connect) records an offline
            // agreement and admin disconnect severs a live relationship; both
            // must answer "why" (the reason is the consent/termination
            // paper-trail). Door 1 (admin_requested) does NOT require a reason
            // — it is an ordinary connection request the creator can decline.
            self::AgencyCreatorRelationAdminConnected,
            self::AgencyCreatorRelationDisconnected => true,
            // AH-087 — all three admin 2FA operations answer "why", including
            // the un-exempt direction. This DIVERGES from the
            // agency.reactivated precedent above (where restoring the default
            // state needs no reason) and the divergence is deliberate:
            // un-exempting restores a requirement on a PERSON, not a default
            // state of an org, so both directions of a per-person
            // security-posture change carry a reason. Reset is reason-gated
            // even though it is usually user-requested — a support action that
            // wipes credential material still gets a paper trail.
            self::UserMfaReset,
            self::UserMfaExempted,
            self::UserMfaExemptionRemoved,
            // PL-7.1 R-6: removing a member from an agency (platform admin) says why; the reason lives only here.
            // PL-9.1 (ruling Q2): who changed how much AI may cost, and why.
            self::AiLimitSet,
            self::AiLimitRemoved,
            self::AgencyMemberRemoved => true,
            // AH-090 — all four automation-rule config verbs, both toggle
            // directions included. Same reasoning as feature_flag.toggled, which
            // is reason-gated in both directions: an operator arming a rule that
            // will write relationship rows, and an operator silently stopping one
            // the business depends on, both have to answer "why". Delete most of
            // all — the row is gone, so the audit `before` snapshot plus the
            // reason is the entire remaining record of what that rule was.
            self::AutomationRuleCreated,
            self::AutomationRuleUpdated,
            self::AutomationRuleDeleted,
            self::AutomationRuleToggled => true,
            default => false,
        };
    }

    /**
     * True when the action describes a sensitive credential mutation whose
     * before/after snapshot must NEVER contain the underlying secret/code
     * material in plaintext. Asserted by chunk 5's TwoFactorAuditTest in
     * addition to the {@see User::auditableAllowlist()} exclusion.
     */
    public function isSensitiveCredentialAction(): bool
    {
        return match ($this) {
            self::MfaEnabled,
            self::MfaConfirmed,
            self::MfaDisabled,
            self::MfaRecoveryCodesRegenerated,
            self::MfaRecoveryCodeConsumed,
            self::AuthPasswordChanged,
            self::AuthPasswordResetCompleted => true,
            // AH-087 — an admin reset nulls the secret + recovery codes, so it
            // mutates credential material and inherits the no-plaintext
            // discipline. The exemption pair does NOT: it touches only
            // mfa_exempted_at / mfa_exemption_reason and never reads, writes,
            // or reveals any secret material.
            self::UserMfaReset => true,
            default => false,
        };
    }
}
