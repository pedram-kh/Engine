/**
 * The notification LIVE-SET registry — the single source of truth for every
 * property that depends on a type having a live emit site (S11.0 Ch3a + Ch3b).
 *
 * The body text is never on the wire — it renders client-side from
 * `notification_type` + the row's `data` bag. Only the notification types with
 * a LIVE emit site (Ch1/Ch2 + Sprint 11 messaging + AH-051 relations) are
 * defined here; everything else — the
 * forward-declared deferred-S10 payment verbs, the lifecycle verbs still
 * awaiting an emitter, AND any string the backend might send that the FE union
 * doesn't even know about — resolves to the generic `fallback` template and is
 * never offered as a preference toggle.
 *
 * ⚠ ONE source of truth (S11.0 Ch3b review seam): each live type is defined ONCE
 * with everything liveness implies —
 *   - `templateKey` — the Ch3a body template it renders through;
 *   - `recipient`   — the principal it is actually delivered to (the Ch3b prefs
 *                     role filter: a creator must not see a toggle for a
 *                     notification only agencies receive, and vice versa);
 *   - `preference`  — the Ch3b prefs row, or `null` for an ALWAYS-ON type.
 * The renderer's template lookup, the prefs-exposed list, AND the per-role
 * partition all derive from {@link LIVE_TYPES}, so they cannot drift: a type can
 * never appear as a toggle the renderer can't render, nor be omitted for a user
 * who actually receives it.
 *
 * ⚠ REGISTERING A TYPE IS NOT OPTIONAL. An unregistered live type still gets
 * delivered — it just renders as "You have a new notification.", which is how
 * AH-051's two relation verbs shipped: real emit sites, no registry entries, and
 * a green suite because nothing pinned the two together. `templates.spec.ts` now
 * pins this registry against the backend `NotificationType` union, with the
 * deliberately-deferred verbs as an explicit allowlist, so the next type added
 * without a template fails the build instead of reaching a user as a shrug.
 *
 * Per-template data binding (Ch3a): each template interpolates ONLY the keys its
 * emit site sends (creator review rows carry campaign_name / creator_name /
 * feedback; agency fan-out rows carry creator_name / campaign_name; creator.approved
 * may be `{}`). No param is universal, so every template reads correctly with a
 * null actor and only its own keys present.
 */

import type { NotificationChannel, NotificationType, UserType } from '@catalyst/api-client'

const FALLBACK_KEY = 'notifications.types.fallback'

/** The principal a live notification type is delivered to (Ch3b role filter). */
export type NotificationRecipientRole = 'creator' | 'agency'

/**
 * Delivery reach. `both` is for a genuinely dual-recipient type where ONE verb
 * reaches both sides of a pair — AH-051's relation-disconnected, whose emit site
 * notifies the creator AND every active agency member with the same type and a
 * direction-agnostic `counterparty_name`.
 */
export type NotificationReach = NotificationRecipientRole | 'both'

/** The Ch3b prefs-UI category a live type is grouped under. */
export type NotificationPreferenceGroup =
  | 'assignment'
  | 'jobs_board'
  | 'creator'
  | 'messaging'
  | 'client_portal'

/**
 * A live type's preferences row: the group it appears under and the channels it
 * can toggle (Sprint 11, D-10). A channel appears here ONLY when a consumer
 * actually delivers it — never ship a toggle that gates nothing (dead control).
 * All live types support `in_app` (the Ch3a feed). Messaging additionally
 * supports `digest` (the daily email job, opt-in / default OFF).
 */
interface NotificationPreferenceDefinition {
  group: NotificationPreferenceGroup
  channels: NotificationChannel[]
  /**
   * Channels this type delivers that the user CANNOT turn off (AH-101, Q2).
   * Shown in the matrix as an "Always on" caption instead of a switch — the
   * honest rendering of a mail that is account-lifecycle transactional
   * (`creator.approved` / `creator.rejected`). Never overlaps `channels`.
   */
  alwaysOnChannels?: NotificationChannel[]
  /** PL-6.1: offered only while the hand-off flags are on (`handoff` in the options). The type itself still renders either way. */
  handoffOnly?: boolean
}

/**
 * AH-103 — the id keys a notification can carry that a destination reads. These
 * are the ONLY keys the push payload and the in-app `data` bag expose for routing
 * (the shared contract `packages/api-client/contracts/notification-route-keys.json`
 * lists them per type; the registry parity spec pins this file to it).
 */
export type RouteIdKey =
  | 'assignment_ulid'
  | 'campaign_ulid'
  | 'thread_ulid'
  | 'brand_ulid'
  | 'wave_ulid'
  /** PL-7.3 walk C10 (tech-debt 158): an editing job. */
  | 'job_ulid'
  /** PL-8 Session B (2f): a client batch (the Part 2 bells carry it as `batch`). */
  | 'batch'

/** A named route with its params from the id keys (the `route` destination's shape, reused by `bySide`). */
export interface RouteDestination {
  kind: 'route'
  name: string
  params?: Record<string, RouteIdKey>
  query?: Record<string, string>
  subjectFallback?: { type: string; param: string }
}

/**
 * Where a tap on a notification lands (AH-103). A REQUIRED field on every live
 * type, the same one-source-of-truth device `recipient` and `preference` use:
 * `vue-tsc` fails a new live type that omits it, so a new type can never ship
 * with a tap that silently goes nowhere.
 *
 *  - `route`  — a named route; each route param names the id key that supplies it;
 *               an optional static `query` (a campaign tab); an optional
 *               `subjectFallback` for old rows that predate the id key.
 *  - `thread` — a relationship thread, resolved by LOOKUP in the recipient's inbox
 *               (the payload carries the thread ULID; the route needs the
 *               counterparty's), so the SPA never invents an id.
 *  - `list`   — "no destination, on purpose" (a positive assertion, like
 *               `preference: null`): the user stays on / is sent to the list.
 */
export type NotificationDestination =
  | RouteDestination
  | { kind: 'thread'; side: 'creator' | 'agency' }
  /**
   * PL-7.3 walk C10 — one type that reaches both the job's editor and the agency's team (job approved, a reply): the reader's role
   * in the current agency picks the route (an editor cannot open the team's pages, nor the team the editor's).
   */
  | { kind: 'bySide'; editor: RouteDestination; team: RouteDestination }
  | { kind: 'list' }

interface LiveNotificationType {
  /** Flat i18n key under `notifications.types.*` (the Ch3a body template). */
  templateKey: string
  /** The recipient principal(s) this type actually reaches. */
  recipient: NotificationReach
  /** Where a tap lands (AH-103). Required — see {@link NotificationDestination}. */
  destination: NotificationDestination
  /**
   * The prefs row this type exposes, or `null` when it is deliberately
   * ALWAYS-ON — renderable but not user-mutable.
   *
   * `null` is a POSITIVE assertion, not an oversight: it says "this type has a
   * template and no toggle, on purpose". The backend honours the `in_app`
   * preference for every type and defaults it to enabled, so a `null` here
   * means the notification simply always arrives. Reserved for consequential
   * account news the user must not be able to miss — being connected to, or
   * disconnected from, an agency changes who can see and message them, so it is
   * not something to silence.
   */
  preference: NotificationPreferenceDefinition | null
}

/** Every live type supports the in-app feed; this is the common case. */
const IN_APP_ONLY: NotificationChannel[] = ['in_app']

/**
 * AH-101 — a type whose mail now honours the recipient's `email` preference
 * (`NotificationService::isEmailEnabled`, the one backend guard). A channel is
 * listed ONLY where that guard is wired at the type's send site; the backend's
 * `EmailPreferenceGuardTest` is the other half of that promise.
 */
const IN_APP_AND_EMAIL: NotificationChannel[] = ['in_app', 'email']

/**
 * AH-102 — the creator-side types that are also PUSHED (the backend's
 * `PushEligibility::TOGGLEABLE`, which `templates.spec.ts` reads from source so
 * the two cannot drift). A `push` cell exists ONLY where the dispatcher both
 * sends and reads the recipient's `push` preference — never a dead control. The
 * column is native-only (see {@link NATIVE_ONLY_CHANNELS}).
 */
const IN_APP_EMAIL_PUSH: NotificationChannel[] = ['in_app', 'email', 'push']
const IN_APP_AND_PUSH: NotificationChannel[] = ['in_app', 'push']

/**
 * The matrix's column order — the ONE place a channel's position is decided.
 * The preferences page derives its columns from the union of the registry's
 * channels sorted by this list, so a column exists exactly when some row fills
 * it and its position is decided here.
 *
 * ⚠ CORRECTED (AH-102): this comment used to say adding a channel was "one entry
 * here plus the enum case and the label — no page change". That held for a
 * channel every build shows. It does NOT hold for a channel only some builds can
 * use: `push` needs {@link NATIVE_ONLY_CHANNELS}, the `includeNativeOnly` option
 * on {@link preferenceGroupsForRole}, and the page passing it — otherwise the
 * web would render, and PATCH, cells for a channel it can never receive.
 */
export const PREFERENCE_CHANNEL_ORDER: readonly NotificationChannel[] = [
  'in_app',
  'email',
  'digest',
  'push',
]

/**
 * AH-102 (Q8) — channels that exist only inside the native app. They are
 * stripped from {@link preferenceGroupsForRole}'s output unless the caller says
 * push can actually arrive on this build (`pushChannelAvailable()`), so a web
 * user can neither SEE a push cell nor SEND a push row in a PATCH: `allRows`,
 * `columnsFor` and `onSave` all derive from the same groups.
 */
export const NATIVE_ONLY_CHANNELS: readonly NotificationChannel[] = ['push']

/**
 * AH-103 — the shared destinations (a destination is plain data; the resolver in
 * `notificationDestination.ts` turns it into a navigation).
 */
const TO_ASSIGNMENT: NotificationDestination = {
  kind: 'route',
  name: 'creator.assignment.detail',
  params: { ulid: 'assignment_ulid' },
}
// A new message lands on the assignment WITH the chat in view (`?focus=messages`; the
// page scrolls the thread into view once it has loaded).
// PL-6.2 — the brief the agency sent: the notification opens the brief itself.
const TO_BRIEF: NotificationDestination = {
  kind: 'route',
  name: 'creator.assignment.brief',
  params: { ulid: 'assignment_ulid' },
}
const TO_ASSIGNMENT_CHAT: NotificationDestination = {
  kind: 'route',
  name: 'creator.assignment.detail',
  params: { ulid: 'assignment_ulid' },
  query: { focus: 'messages' },
}
// PL-5.1 S10 — a wave's strategy page, where the brand's answers and comments are read.
const TO_WAVE_STRATEGY: NotificationDestination = {
  kind: 'route',
  name: 'strategy.index',
  params: { ulid: 'brand_ulid', waveUlid: 'wave_ulid' },
}
// PL-6X.1 — the brand's questionnaire answers page (Client files), where the answers and their comments are read.
const TO_QUESTIONNAIRE: NotificationDestination = {
  kind: 'route',
  name: 'brands.questionnaire',
  params: { ulid: 'brand_ulid' },
}
// PL-6X.2 — the brand page (Client access and Client files live there), for the Team and Files news.
const TO_BRAND: NotificationDestination = {
  kind: 'route',
  name: 'brands.detail',
  params: { ulid: 'brand_ulid' },
}
// PL-7.3 walk C10 (tech-debt 158) — the editing bells open the thing: the editor's job, round or pool; the team's wave Editing tab
// or the job's review. Every editing row carries `job_ulid`, `wave_ulid` and `brand_ulid` (EditingNotifier::bell).
const TO_EDITOR_JOB: RouteDestination = {
  kind: 'route',
  name: 'editor.job',
  params: { jobUlid: 'job_ulid' },
}
const TO_EDITOR_ROUND: RouteDestination = {
  kind: 'route',
  name: 'editor.job.revisions',
  params: { jobUlid: 'job_ulid' },
}
const TO_WAVE_EDITING: RouteDestination = {
  kind: 'route',
  name: 'waves.editing',
  params: { ulid: 'brand_ulid', waveUlid: 'wave_ulid' },
}
// PL-8 Session B (2f): one client batch (its state and the brand's feedback).
const TO_CLIENT_BATCH: RouteDestination = {
  kind: 'route',
  name: 'waves.client-batch',
  params: { ulid: 'brand_ulid', waveUlid: 'wave_ulid', batchUlid: 'batch' },
}
const TO_JOB_REVIEW: RouteDestination = {
  kind: 'route',
  name: 'waves.editing.review',
  params: { ulid: 'brand_ulid', waveUlid: 'wave_ulid', jobUlid: 'job_ulid' },
}
const campaignTab = (tab: string): NotificationDestination => ({
  kind: 'route',
  name: 'campaigns.detail',
  params: { ulid: 'campaign_ulid' },
  query: { tab },
})

/**
 * The live-set. The dotted enum values can't be `t()`-pathed directly (vue-i18n
 * would treat the dot as nesting), so the flat-underscore `templateKey` applies.
 */
const LIVE_TYPES: Partial<Record<NotificationType, LiveNotificationType>> = {
  // AH-083 (①, kickoff Q2) — dual-emit: the creator's invite in-app row rides
  // alongside the new invite EMAIL (SendAssignmentNotifications, backend).
  // ONE type covers both `assignment.invited` (fresh) AND the `re_invited`
  // audit verb (no separate NotificationType exists for re-invite — the
  // in-app row reads identically either way; the mail side is what carries the
  // fresh/re-offer copy split).
  'assignment.invited': {
    templateKey: 'notifications.types.assignment_invited',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH },
  },
  // Agency fan-out rows (admins + managers) — only agency users receive these.
  'assignment.draft_submitted': {
    templateKey: 'notifications.types.assignment_draft_submitted',
    recipient: 'agency',
    destination: campaignTab('drafts'),
    preference: { group: 'assignment', channels: IN_APP_ONLY },
  },
  'assignment.contracted': {
    templateKey: 'notifications.types.assignment_contracted',
    recipient: 'agency',
    destination: campaignTab('creators'),
    preference: { group: 'assignment', channels: IN_APP_ONLY },
  },
  // AH-104b-del (B6) — the agency learns an assignment ended because the creator's account
  // was erased (the only cancellation that notifies: every other is the agency's own act).
  // Agency-only, in-app only (push-ineligible, no mail). ALWAYS-ON (`preference: null`):
  // work the agency was counting on ended without anyone on their side acting, so it is
  // not something to silence. The row carries NO creator name (`is_erased: true` instead,
  // the person is gone); the stored `reason` code renders through i18n in the center.
  'assignment.cancelled': {
    templateKey: 'notifications.types.assignment_cancelled',
    recipient: 'agency',
    destination: campaignTab('creators'),
    preference: null,
  },
  // Creator review/lifecycle rows — only creators receive these.
  'assignment.revision_requested': {
    templateKey: 'notifications.types.assignment_revision_requested',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH },
  },
  'assignment.draft_approved': {
    templateKey: 'notifications.types.assignment_draft_approved',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH },
  },
  'assignment.draft_rejected': {
    templateKey: 'notifications.types.assignment_draft_rejected',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH },
  },
  // AH-069 (D5) — sits BESIDE the draft-approved row, not instead of it: on a
  // campaign that hands off at approval the creator gets both, and together they
  // read "approved" then "and that's it". The body interpolates
  // {campaign_name} only — no round, because this row is about the assignment
  // ending rather than about a round of review.
  'assignment.completed_on_approval': {
    templateKey: 'notifications.types.assignment_completed_on_approval',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH },
  },
  'assignment.manually_verified': {
    templateKey: 'notifications.types.assignment_manually_verified',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH },
  },
  // AH-118 — the agency changed the amount of the creator's offer. Creator-only,
  // all three channels, toggleable. The row carries the amounts as minor units
  // plus the currency; the center formats them in the reader's locale (the
  // template's {previous_amount} / {new_amount}), never the API.
  'assignment.offer_edited': {
    templateKey: 'notifications.types.assignment_offer_edited',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH },
  },
  // AH-101 (⑦) — the creator's post passed AUTOMATIC verification: the silent
  // success branch, now a notice. Creator-only. The mail leg is behind
  // `post_verified_mail_enabled` (default OFF) on the backend, but the `email`
  // cell is still honest here: the preference is read the moment the flag arms,
  // so opting out early is real, not decorative.
  'assignment.live_verified': {
    templateKey: 'notifications.types.assignment_live_verified',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_AND_EMAIL },
  },
  'creator.approved': {
    templateKey: 'notifications.types.creator_approved',
    recipient: 'creator',
    destination: { kind: 'route', name: 'creator.dashboard' },
    preference: { group: 'creator', channels: IN_APP_ONLY, alwaysOnChannels: ['email', 'push'] },
  },
  'creator.rejected': {
    templateKey: 'notifications.types.creator_rejected',
    recipient: 'creator',
    destination: { kind: 'route', name: 'creator.dashboard' },
    preference: { group: 'creator', channels: IN_APP_ONLY, alwaysOnChannels: ['email', 'push'] },
  },
  // Messaging (Sprint 11, D-7) — dual-recipient new-message notifications. Each
  // direction targets exactly one role, so each gets its own toggle (no dead
  // control). by_creator → the creator receives (agency sent); by_agency → the
  // agency receives (creator sent). Messaging is the first type to expose the
  // `digest` channel (D-10): the daily-digest job consumes it, so the toggle
  // ships WITH its consumer (no dead control, no un-opt-out-able digest). The
  // creator direction also carries `email` (AH-101) — the debounced new-message
  // mail; the agency direction has no message mail, so no email cell.
  'message.received_by_creator': {
    templateKey: 'notifications.types.message_received_by_creator',
    recipient: 'creator',
    destination: TO_ASSIGNMENT_CHAT,
    preference: { group: 'messaging', channels: ['in_app', 'email', 'digest', 'push'] },
  },
  'message.received_by_agency': {
    templateKey: 'notifications.types.message_received_by_agency',
    recipient: 'agency',
    destination: campaignTab('messages'),
    preference: { group: 'messaging', channels: ['in_app', 'digest'] },
  },
  // Relationship messaging (AH-010, D5) — the 1:1 connected agency↔creator DM,
  // distinct from the campaign-assignment thread above. Dual-recipient, same as
  // the campaign pair. UNLIKE campaign messaging there is no `digest` cell: the
  // relationship-message digest is deferred (AH-010 D5), so no toggle ships until
  // that job consumes them (no dead control). The creator side gained an `email`
  // cell in AH-101 (the debounced mail now reads the preference); the AGENCY side
  // has no message mail, so it stays `in_app` only.
  'message.relationship_received_by_creator': {
    templateKey: 'notifications.types.message_relationship_received_by_creator',
    recipient: 'creator',
    destination: { kind: 'thread', side: 'creator' },
    preference: { group: 'messaging', channels: IN_APP_EMAIL_PUSH },
  },
  'message.relationship_received_by_agency': {
    templateKey: 'notifications.types.message_relationship_received_by_agency',
    recipient: 'agency',
    destination: { kind: 'thread', side: 'agency' },
    preference: { group: 'messaging', channels: IN_APP_ONLY },
  },
  // Relation lifecycle (AH-051, D7) — admin-mediated connect + disconnect.
  // ALWAYS-ON (`preference: null`): both change who can see the creator's
  // contact details and who may message them, and the disconnect notice is the
  // only in-app signal that a relationship ended. `admin_connected` reaches the
  // creator alone (the agency asked for the arrangement, so it is not news to
  // them); `disconnected` reaches both sides with the same verb, reading the
  // direction-agnostic `counterparty_name` from its data bag.
  'agency_creator_relation.admin_connected': {
    templateKey: 'notifications.types.agency_creator_relation_admin_connected',
    recipient: 'creator',
    destination: { kind: 'route', name: 'creator.messages' },
    preference: null,
  },
  'agency_creator_relation.disconnected': {
    templateKey: 'notifications.types.agency_creator_relation_disconnected',
    recipient: 'both',
    destination: { kind: 'list' },
    preference: null,
  },
  // Jobs board (AH-056 D8 + AH-058 D6) — the four jobs-board types, now their
  // own group.
  //
  // ⚠ `campaign.job_posted` MOVED here from `assignment` (AH-058, Q5). AH-056
  // grouped it under `assignment` because one type does not earn a group, and
  // wrote the trigger for revisiting down: the split happens when a second
  // jobs-board type exists to split with. Chunk 4 adds three, so the accepted
  // label tension ("Assignments" over a job-posted toggle) is resolved rather
  // than multiplied by four.
  //
  // Directions are asymmetric and each type has exactly ONE recipient role, so
  // each toggle is honest for whoever sees it: `submitted` reaches the AGENCY (a
  // creator applying is not news to the creator), `job_posted` / `accepted` /
  // `rejected` reach the CREATOR (the agency performed those acts).
  //
  // All four carry an `email` cell as of AH-101: their send sites now read the
  // recipient's `email` preference (`NotificationService::isEmailEnabled`),
  // INSIDE the Pennant flags that still contain the mail
  // (`job_posted_notifications_enabled`, `application_notifications_enabled`) —
  // the flag is the kill switch, the preference is the user's say.
  'campaign.job_posted': {
    templateKey: 'notifications.types.campaign_job_posted',
    recipient: 'creator',
    destination: {
      kind: 'route',
      name: 'creator.job.detail',
      params: { ulid: 'campaign_ulid' },
      // Rows written before AH-103 lack `campaign_ulid`; their subject IS the campaign.
      subjectFallback: { type: 'Campaign', param: 'ulid' },
    },
    preference: { group: 'jobs_board', channels: IN_APP_EMAIL_PUSH },
  },
  // PL-5.1 S10 (ruling 14) — what the brand's people do on a shared wave. Agency-only; the row carries ids and codes, never what the
  // client wrote, so the line names no one. The answer and the comment also send a batched e-mail (the preference toggles both
  // channels); the warning that a card did not move is in-app only.
  'wave_client_answer.recorded': {
    templateKey: 'notifications.types.wave_client_answer_recorded',
    recipient: 'agency',
    destination: TO_WAVE_STRATEGY,
    preference: { group: 'client_portal', channels: IN_APP_AND_EMAIL },
  },
  'wave_client_comment.posted': {
    templateKey: 'notifications.types.wave_client_comment_posted',
    recipient: 'agency',
    destination: TO_WAVE_STRATEGY,
    preference: { group: 'client_portal', channels: IN_APP_AND_EMAIL },
  },
  'wave_client_answer.card_not_moved': {
    templateKey: 'notifications.types.wave_client_answer_card_not_moved',
    recipient: 'agency',
    destination: TO_WAVE_STRATEGY,
    preference: { group: 'client_portal', channels: IN_APP_ONLY },
  },
  // PL-6X.1 — the brand's people submitted the onboarding questionnaire, or changed it after submitting. Agency-only. Opens the answers page.
  'questionnaire.submitted': {
    templateKey: 'notifications.types.questionnaire_submitted',
    recipient: 'agency',
    destination: TO_QUESTIONNAIRE,
    preference: { group: 'client_portal', channels: IN_APP_AND_EMAIL },
  },
  'questionnaire.changed_after_submit': {
    templateKey: 'notifications.types.questionnaire_changed_after_submit',
    recipient: 'agency',
    destination: TO_QUESTIONNAIRE,
    preference: { group: 'client_portal', channels: IN_APP_AND_EMAIL },
  },
  // PL-6X.1 — a client person commented or replied on an answer. Agency-only: the client gets no automatic notice (the agency uses
  // "Notify client").
  'questionnaire_comment.posted': {
    templateKey: 'notifications.types.questionnaire_comment_posted',
    recipient: 'agency',
    destination: TO_QUESTIONNAIRE,
    preference: { group: 'client_portal', channels: IN_APP_AND_EMAIL },
  },
  // PL-6X.2 (ruling 8) — what the brand's people do on the portal's Team and Files pages. Agency-only, in the bell ONLY: no email, no push.
  'client_team.person_added': {
    templateKey: 'notifications.types.client_team_person_added',
    recipient: 'agency',
    destination: TO_BRAND,
    preference: { group: 'client_portal', channels: IN_APP_ONLY },
  },
  'client_file.uploaded': {
    templateKey: 'notifications.types.client_file_uploaded',
    recipient: 'agency',
    destination: TO_BRAND,
    preference: { group: 'client_portal', channels: IN_APP_ONLY },
  },
  'file_request.fulfilled': {
    templateKey: 'notifications.types.file_request_fulfilled',
    recipient: 'agency',
    destination: TO_BRAND,
    preference: { group: 'client_portal', channels: IN_APP_ONLY },
  },
  // PL-6.1 S7 — the agency told the creator "not selected". Creator-only, all three channels. Its preference row exists only
  // while the hand-off flags are on (`handoffOnly`), so with them off the preferences page is exactly as it was.
  'assignment.not_selected': {
    templateKey: 'notifications.types.assignment_not_selected',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH, handoffOnly: true },
  },
  // PL-6.2 — sending the brief. The creator's four are behind the same hand-off flags as "not selected" (`handoffOnly`). The reminder
  // has in-app and push ONLY (no mail path exists in code); the brief and the overdue notice also mail (the preference applies).
  'handoff.brief_sent': {
    templateKey: 'notifications.types.handoff_brief_sent',
    recipient: 'creator',
    destination: TO_BRIEF,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH, handoffOnly: true },
  },
  'handoff.brief_updated': {
    templateKey: 'notifications.types.handoff_brief_updated',
    recipient: 'creator',
    destination: TO_BRIEF,
    preference: { group: 'assignment', channels: IN_APP_AND_PUSH, handoffOnly: true },
  },
  'handoff.reminder_sent': {
    templateKey: 'notifications.types.handoff_reminder_sent',
    recipient: 'creator',
    destination: TO_BRIEF,
    preference: { group: 'assignment', channels: IN_APP_AND_PUSH, handoffOnly: true },
  },
  'handoff.ack_overdue': {
    templateKey: 'notifications.types.handoff_ack_overdue',
    recipient: 'creator',
    destination: TO_BRIEF,
    preference: { group: 'assignment', channels: IN_APP_EMAIL_PUSH, handoffOnly: true },
  },
  // PL-6.3: the creator's footage news: asked to re-film, approved, a film-by or upload-by date passed. In-app and push, never mail.
  'handoff.footage_creator': {
    templateKey: 'notifications.types.handoff_footage_creator',
    recipient: 'creator',
    destination: TO_BRIEF,
    preference: { group: 'assignment', channels: IN_APP_AND_PUSH, handoffOnly: true },
  },
  // The agency's alert (not acknowledged in time, a decline, and since the staging walk B11 "has read the brief"): in-app only, always on (no toggle).
  'handoff.agency_alert': {
    templateKey: 'notifications.types.handoff_agency_alert',
    recipient: 'agency',
    destination: TO_WAVE_STRATEGY,
    preference: null,
  },
  'campaign_application.submitted': {
    templateKey: 'notifications.types.campaign_application_submitted',
    recipient: 'agency',
    destination: campaignTab('applications'),
    preference: { group: 'jobs_board', channels: IN_APP_AND_EMAIL },
  },
  'campaign_application.accepted': {
    templateKey: 'notifications.types.campaign_application_accepted',
    recipient: 'creator',
    destination: TO_ASSIGNMENT,
    preference: { group: 'jobs_board', channels: IN_APP_EMAIL_PUSH },
  },
  // Two emit sites, one type: the agency's reject and the campaign-terminal
  // auto-reject. The template reads `campaign_name` only — `data.cause`
  // (`agency_rejected` | `campaign_closed`) is part of the contract and selects
  // the MAIL body variant; the in-app line is identical either way, because the
  // answer a creator needs is the same and a per-cause in-app sentence would
  // explain a distinction they cannot act on.
  'campaign_application.rejected': {
    templateKey: 'notifications.types.campaign_application_rejected',
    recipient: 'creator',
    destination: { kind: 'route', name: 'creator.jobs' },
    preference: { group: 'jobs_board', channels: IN_APP_AND_EMAIL },
  },
  // PL-7.1 to PL-7.3 — video editing (agency side: the editors and the team), in the bell. Behind `editing_enabled`, so with the flag
  // off none is ever written. PL-7.3 walk C10 (tech-debt 158): each opens the thing it is about (the editor's job, round or pool;
  // the team's wave Editing tab or the job's review); "job approved" and a reply reach both sides, so the reader's role picks.
  'editing.job_assigned': {
    templateKey: 'notifications.types.editing_job_assigned',
    recipient: 'agency',
    destination: TO_EDITOR_JOB,
    preference: null,
  },
  // The job is no longer hers: My jobs.
  'editing.job_unassigned': {
    templateKey: 'notifications.types.editing_job_unassigned',
    recipient: 'agency',
    destination: { kind: 'route', name: 'editor.jobs' },
    preference: null,
  },
  'editing.job_claimed': {
    templateKey: 'notifications.types.editing_job_claimed',
    recipient: 'agency',
    destination: TO_WAVE_EDITING,
    preference: null,
  },
  // An editor's question: the wave's Editing tab, where the job's questions are answered.
  'editing.question_posted': {
    templateKey: 'notifications.types.editing_question_posted',
    recipient: 'agency',
    destination: TO_WAVE_EDITING,
    preference: null,
  },
  // The team's answer: the job page, where the editor's thread is.
  'editing.answer_posted': {
    templateKey: 'notifications.types.editing_answer_posted',
    recipient: 'agency',
    destination: TO_EDITOR_JOB,
    preference: null,
  },
  'editing.pool_grew': {
    templateKey: 'notifications.types.editing_pool_grew',
    recipient: 'agency',
    destination: { kind: 'route', name: 'editor.pool' },
    preference: null,
  },
  'editing.script_changed': {
    templateKey: 'notifications.types.editing_script_changed',
    recipient: 'agency',
    destination: TO_EDITOR_JOB,
    preference: null,
  },
  // PL-7.2: an editor sent a job's final ads for review (the team): the job's review.
  'editing.job_submitted': {
    templateKey: 'notifications.types.editing_job_submitted',
    recipient: 'agency',
    destination: TO_JOB_REVIEW,
    preference: null,
  },
  // PL-7.3: the review round. Changes requested (the job's editor): the round; resubmitted (the team): the review; every ad approved
  // (the editor and the managers): the editor's job page or the review. Bell only (the one mail, changes requested, is sent by the API).
  'editing.ad_changes_requested': {
    templateKey: 'notifications.types.editing_ad_changes_requested',
    recipient: 'agency',
    destination: TO_EDITOR_ROUND,
    preference: null,
  },
  'editing.job_resubmitted': {
    templateKey: 'notifications.types.editing_job_resubmitted',
    recipient: 'agency',
    destination: TO_JOB_REVIEW,
    preference: null,
  },
  'editing.job_approved': {
    templateKey: 'notifications.types.editing_job_approved',
    recipient: 'agency',
    destination: { kind: 'bySide', editor: TO_EDITOR_JOB, team: TO_JOB_REVIEW },
    preference: null,
  },
  // PL-7.3 walk C1: a reply under a comment (the other side; one unread per job and person): the round (editor) or the review (team),
  // where the comments and their replies are. Under a CLIENT's comment the row names the place: `refineCommentReply` (PL-8X R.X.19).
  'editing.comment_replied': {
    templateKey: 'notifications.types.editing_comment_replied',
    recipient: 'agency',
    destination: { kind: 'bySide', editor: TO_EDITOR_ROUND, team: TO_JOB_REVIEW },
    preference: null,
  },
  // PL-8 Stage 1 Part 2: the brand submitted its feedback on a batch of ads; a batch sent to the client could not move a creator card
  // (it was not in Edits). Agency team only (never an editor). Session B (2f): both open the batch's page (the feedback, and the batch whose
  // card could not move); the strategy page showed neither.
  'client_ad_batch.submitted': {
    templateKey: 'notifications.types.client_ad_batch_submitted',
    recipient: 'agency',
    destination: TO_CLIENT_BATCH,
    preference: null,
  },
  'client_ad_batch.card_not_moved': {
    templateKey: 'notifications.types.client_ad_batch_card_not_moved',
    recipient: 'agency',
    destination: TO_CLIENT_BATCH,
    preference: null,
  },
}

/**
 * Resolve the i18n key for a notification's body. Accepts a plain `string`
 * (not just `NotificationType`) on purpose: a genuinely unknown type the
 * backend might add later is still routed to the fallback rather than throwing.
 */
export function notificationTemplateKey(
  type: string,
  data?: Record<string, unknown> | null,
): string {
  // Staging walk B11: the agency's brief alert has one good-news kind. Without a name (the creator's account was erased) it says "A creator".
  if (type === 'handoff.agency_alert' && data?.['kind'] === 'acknowledged') {
    const name = data['creator_name']
    return typeof name === 'string' && name !== ''
      ? 'notifications.types.handoff_brief_acknowledged'
      : 'notifications.types.handoff_brief_acknowledged_unnamed'
  }
  return LIVE_TYPES[type as NotificationType]?.templateKey ?? FALLBACK_KEY
}

/** True when a type has a bespoke (non-fallback) template. Exported for tests. */
export function hasLiveTemplate(type: string): boolean {
  return Object.prototype.hasOwnProperty.call(LIVE_TYPES, type)
}

export const NOTIFICATION_FALLBACK_KEY = FALLBACK_KEY

/** Map a `user_type` to the recipient role the prefs list filters on. */
export function recipientRoleForUserType(userType: UserType): NotificationRecipientRole {
  return userType === 'creator' ? 'creator' : 'agency'
}

/**
 * A single live type's prefs row: the type + the channels it can toggle, plus the
 * channels it delivers that are ALWAYS ON (rendered as a caption, never a switch).
 * Both lists are sorted by {@link PREFERENCE_CHANNEL_ORDER}.
 */
export interface NotificationPreferenceTypeView {
  type: NotificationType
  channels: NotificationChannel[]
  alwaysOn: NotificationChannel[]
}

/** Sort channels into the matrix's column order (unknown channels last, stable). */
function inColumnOrder(channels: readonly NotificationChannel[]): NotificationChannel[] {
  const rank = (channel: NotificationChannel): number => {
    const index = PREFERENCE_CHANNEL_ORDER.indexOf(channel)
    return index === -1 ? PREFERENCE_CHANNEL_ORDER.length : index
  }

  return [...channels].sort((a, b) => rank(a) - rank(b))
}

/** Options for {@link preferenceGroupsForRole}. */
export interface PreferenceGroupOptions {
  /**
   * Include {@link NATIVE_ONLY_CHANNELS}. Default `false` (the web shape). The
   * page passes `pushChannelAvailable()`.
   */
  includeNativeOnly?: boolean
  /**
   * PL-5.1 A4: offer the `client_portal` group (what the brand's people do on a shared wave). Default `false`: with any of the four
   * flags off the page is exactly as it was before PL-5. The page passes `shareEntries(features).length > 0`.
   */
  clientPortal?: boolean
  /** PL-6.1: offer the "not selected" row. Default `false`. The page passes the `handoff` feature. */
  handoff?: boolean
}

/** A prefs-UI group with the live types (for one recipient role) it contains. */
export interface NotificationPreferenceGroupView {
  group: NotificationPreferenceGroup
  types: NotificationPreferenceTypeView[]
}

/** Stable display order of the prefs groups. */
const PREFERENCE_GROUP_ORDER: readonly NotificationPreferenceGroup[] = [
  'assignment',
  // Jobs board sits next to assignments because it IS campaign work — the two
  // read as one story (a job is posted, applied to, answered; then the
  // assignment lifecycle takes over) — and ahead of the account/messaging
  // groups, which are about the user rather than the work.
  'jobs_board',
  'creator',
  'messaging',
  'client_portal',
]

/**
 * The prefs toggles a given recipient role can meaningfully set — only the live
 * types that actually TARGET this role (Ch3b honesty: no dead per-role control)
 * AND expose a preference row, grouped + ordered for the UI. Derived entirely
 * from {@link LIVE_TYPES}, so it can never list a type Ch3a can't render or omit
 * one the user receives and is allowed to silence.
 *
 * Native-only channels (`push`) are stripped unless `includeNativeOnly` is set —
 * the DEFAULT is the web shape, so every pre-AH-102 caller is byte-identical.
 */
export function preferenceGroupsForRole(
  role: NotificationRecipientRole,
  options: PreferenceGroupOptions = {},
): NotificationPreferenceGroupView[] {
  const { includeNativeOnly = false, clientPortal = false, handoff = false } = options
  const keep = (channel: NotificationChannel): boolean =>
    includeNativeOnly || !NATIVE_ONLY_CHANNELS.includes(channel)

  const byGroup = new Map<NotificationPreferenceGroup, NotificationPreferenceTypeView[]>()

  for (const [type, definition] of Object.entries(LIVE_TYPES) as Array<
    [NotificationType, LiveNotificationType]
  >) {
    const preference = definition.preference
    // Always-on types are renderable but never offered as a toggle.
    if (preference === null) {
      continue
    }
    if (definition.recipient !== role && definition.recipient !== 'both') {
      continue
    }
    if (preference.group === 'client_portal' && !clientPortal) {
      continue
    }
    if (preference.handoffOnly === true && !handoff) {
      continue
    }
    const existing = byGroup.get(preference.group) ?? []
    existing.push({
      type,
      channels: inColumnOrder(preference.channels.filter(keep)),
      alwaysOn: inColumnOrder((preference.alwaysOnChannels ?? []).filter(keep)),
    })
    byGroup.set(preference.group, existing)
  }

  return PREFERENCE_GROUP_ORDER.filter((group) => byGroup.has(group)).map((group) => ({
    group,
    types: byGroup.get(group) ?? [],
  }))
}

/**
 * The matrix columns for a set of groups: the union of every type's channels and
 * always-on channels, in {@link PREFERENCE_CHANNEL_ORDER}. Derived — never listed
 * by hand — so a column exists exactly when some row has a cell in it (no empty
 * column), and a new channel appears the moment one type lists it.
 */
export function preferenceColumns(
  groups: readonly NotificationPreferenceGroupView[],
): NotificationChannel[] {
  const present = new Set<NotificationChannel>()

  for (const group of groups) {
    for (const typeView of group.types) {
      typeView.channels.forEach((channel) => present.add(channel))
      typeView.alwaysOn.forEach((channel) => present.add(channel))
    }
  }

  return inColumnOrder([...present])
}

/**
 * Every type this registry considers live. Exported for the parity spec, which
 * pins it against the backend `NotificationType` union.
 */
export function liveNotificationTypes(): NotificationType[] {
  return Object.keys(LIVE_TYPES) as NotificationType[]
}

/**
 * AH-103 — the destination a live type declares, or `null` for a type this build
 * does not know (an unknown string is never an error: the caller falls back to
 * the list, which is exactly what AH-102 did for every tap).
 */
export function notificationDestination(type: string): NotificationDestination | null {
  return LIVE_TYPES[type as NotificationType]?.destination ?? null
}

/** The recipient reach of a live type — exported for the destination parity spec. */
export function notificationRecipient(type: string): NotificationReach | null {
  return LIVE_TYPES[type as NotificationType]?.recipient ?? null
}
