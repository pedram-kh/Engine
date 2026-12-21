/**
 * Source-inspection regression test (S11.0 Ch3a, D-6) — en/pt/it PARITY for
 * the `notifications.*` bundle.
 *
 * Unlike `i18n-creator-codes.spec.ts` (which walks the BACKEND for error codes
 * that must resolve), `notifications.*` is a UI-only namespace with no backend
 * error codes mapping under it. What must hold instead is locale PARITY: every
 * notification-center string + per-type body template exists in all three
 * locales with an IDENTICAL key-set, so a translator who adds (or drops) a key
 * in one locale can't silently ship a render that falls back to English — or,
 * worse, throws a missing-key warning — in another.
 *
 * It additionally pins the "only the live types are templated + one generic
 * fallback" invariant (D-6): `notifications.types` must contain EXACTLY the
 * live-emit-site templates plus `fallback`, and the FE template-key map
 * (`notificationTemplateKey`) must agree. The emit-less / forward-declared
 * types get NO bespoke template by design — they ride the fallback.
 *
 * Sprint 11 (D-7): the two dual-recipient messaging types each gained a live
 * emit site (SendMessageNotifications), so the live-set grew 8 → 10.
 *
 * AH-083 (①, kickoff Q2): `assignment.invited` gained a live emit site
 * (SendAssignmentNotifications' dual-emit invite path), growing the live-set
 * 18 → 19.
 */

import { promises as fs } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

import {
  hasLiveTemplate,
  notificationTemplateKey,
  preferenceGroupsForRole,
} from '@/modules/notifications/templates'

const LOCALE_ROOT = path.resolve(__dirname, '../../../src/core/i18n/locales')
// The rendered set is the shared registry (en/pt/it today), so the S8 flip to
// 24 locales extends this parity gate with no edit here.
const LOCALES = UI_LOCALES

/**
 * The 18 notification types with a live emit site (Ch1/Ch2 + Sprint 11 campaign
 * messaging + AH-010 relationship messaging + AH-051 relation lifecycle +
 * AH-056/AH-058 jobs board).
 * AH-010 (D5) grew the live-set 10 → 12: the two dual-recipient
 * relationship-message types each gained a live emit site
 * (RelationshipMessageNotifications). AH-051 (D7) grew it 12 → 14 with the
 * admin-mediated connect + disconnect verbs.
 *
 * ⚠ This list is a DELIBERATE restatement, so adding a template is a conscious
 * act — but a restatement can go stale, and this one did: AH-051 shipped both
 * relation verbs with live emit sites while this const still said 12, so the
 * loop below never asked about them and users got the fallback. The derived
 * guard that cannot go stale lives in
 * `src/modules/notifications/templates.spec.ts`, which checks the registry
 * against the backend enum read from source. Keep both: this one catches a
 * missing TRANSLATION, that one catches a missing REGISTRATION.
 */
const LIVE_TYPES = [
  // AH-083 (①, kickoff Q2) — the invite dual-emit. Live from the same release
  // as the backend listener's new match arm, so a missing translation would be
  // visible immediately.
  'assignment.invited',
  'assignment.draft_approved',
  'assignment.revision_requested',
  'assignment.draft_rejected',
  // AH-069 (D5) — the approval that ended the assignment. Live from the same
  // release as the enum case: the listener emits it on every toggle-OFF
  // approval, so a missing translation would be visible immediately.
  'assignment.completed_on_approval',
  'assignment.manually_verified',
  // AH-118 — the agency changed the amount of the creator's offer.
  'assignment.offer_edited',
  // AH-101 (⑦) — the creator's automatic-verification notice, 20 → 21.
  'assignment.live_verified',
  'assignment.draft_submitted',
  'assignment.contracted',
  // AH-104b-del (B6) — the agency's "creator account erased" cancellation notice.
  'assignment.cancelled',
  'creator.approved',
  'creator.rejected',
  'message.received_by_creator',
  'message.received_by_agency',
  'message.relationship_received_by_creator',
  'message.relationship_received_by_agency',
  'agency_creator_relation.admin_connected',
  'agency_creator_relation.disconnected',
  // AH-056 (Jobs Board chunk 3, D8) — the job-posted creator alert. Grew the
  // live-set 14 → 15.
  'campaign.job_posted',
  // AH-058 (Jobs Board chunk 4, D6) — the three application verbs, 15 → 18.
  // `submitted` is the type chunk 3 deferred (its audit verb was already live);
  // `accepted` / `rejected` are net-new. Hand-added here, deliberately: this
  // list is what catches a type whose 24 TRANSLATIONS are missing, and the
  // AH-051 staleness it recorded above is the reason all three go in the same
  // edit as their emit sites.
  'campaign_application.submitted',
  'campaign_application.accepted',
  'campaign_application.rejected',
  // PL-5.1 S10 — what the brand's people do on a shared wave (agency-only): the answer, the comment, and the warning that a board card
  // did not move. 24 → 27 templates.
  'wave_client_answer.recorded',
  'wave_client_comment.posted',
  'wave_client_answer.card_not_moved',
  // PL-6X.1 — the questionnaire: submitted, and changed after submitting. 27 → 30 templates.
  'questionnaire.submitted',
  'questionnaire.changed_after_submit',
  'questionnaire_comment.posted',
  // PL-6X.2 — the Team and Files news (agency-only, in the bell only). 30 → 33 templates.
  'client_team.person_added',
  'client_file.uploaded',
  'file_request.fulfilled',
] as const

/** Emit-less / forward-declared types that MUST route to the fallback. */
const EMIT_LESS_TYPES = [
  // AH-083 — `assignment.invited` moved to LIVE_TYPES above.
  'assignment.declined',
  'assignment.countered',
  'assignment.accepted',
  'assignment.payment_funded',
  'assignment.payment_released',
] as const

interface NotificationsBundle {
  notifications: {
    types: Record<string, unknown>
    [key: string]: unknown
  }
}

async function loadBundle(locale: string): Promise<NotificationsBundle> {
  const file = path.join(LOCALE_ROOT, locale, 'notifications.json')
  return JSON.parse(await fs.readFile(file, 'utf8')) as NotificationsBundle
}

/** Collect every leaf (string-valued) dotted key in a nested message object. */
function collectLeafKeys(node: unknown, prefix = ''): string[] {
  if (typeof node !== 'object' || node === null) {
    return []
  }
  const keys: string[] = []
  for (const [key, value] of Object.entries(node as Record<string, unknown>)) {
    const dotted = prefix === '' ? key : `${prefix}.${key}`
    if (typeof value === 'string') {
      keys.push(dotted)
    } else {
      keys.push(...collectLeafKeys(value, dotted))
    }
  }
  return keys.sort()
}

describe('i18n notifications.* — en/pt/it parity + only-8-templated invariant', () => {
  it('all rendered locales expose an identical key-set', async () => {
    const enKeys = collectLeafKeys(await loadBundle('en'))
    expect(enKeys.length).toBeGreaterThan(0)

    for (const locale of LOCALES) {
      if (locale === 'en') {
        continue
      }
      const keys = collectLeafKeys(await loadBundle(locale))
      expect(keys, `${locale}/notifications.json key-set differs from en`).toEqual(enKeys)
    }
  })

  it('notifications.types holds EXACTLY the 45 live templates + fallback', async () => {
    const en = await loadBundle('en')
    const typeKeys = Object.keys(en.notifications.types).sort()

    const expected = [
      'agency_creator_relation_admin_connected',
      'agency_creator_relation_disconnected',
      'assignment_cancelled',
      'assignment_completed_on_approval',
      'assignment_contracted',
      'assignment_draft_approved',
      'assignment_draft_rejected',
      'assignment_draft_submitted',
      'assignment_invited',
      'assignment_live_verified',
      'assignment_manually_verified',
      'assignment_not_selected',
      'assignment_offer_edited',
      'assignment_revision_requested',
      'campaign_application_accepted',
      'campaign_application_rejected',
      'campaign_application_submitted',
      'campaign_job_posted',
      // PL-8 Stage 1 Part 2: client ad review (agency team only).
      'client_ad_batch_card_not_moved',
      'client_ad_batch_submitted',
      'client_file_uploaded',
      'client_team_person_added',
      'creator_approved',
      'creator_rejected',
      // PL-7.1: the seven video-editing bells (agency side); PL-7.2: job submitted; PL-7.3: changes requested, resubmitted, approved.
      'editing_ad_changes_requested',
      'editing_answer_posted',
      'editing_comment_replied', // PL-7.3 walk C1
      'editing_job_approved',
      'editing_job_assigned',
      'editing_job_claimed',
      'editing_job_resubmitted',
      'editing_job_submitted',
      'editing_job_unassigned',
      'editing_pool_grew',
      'editing_question_posted',
      'editing_script_changed',
      'fallback',
      'file_request_fulfilled',
      'handoff_ack_overdue',
      'handoff_agency_alert',
      // Staging walk B11: the same alert when a creator has read the brief, with and without their name.
      'handoff_brief_acknowledged',
      'handoff_brief_acknowledged_unnamed',
      'handoff_brief_sent',
      'handoff_brief_updated',
      'handoff_footage_creator',
      'handoff_reminder_sent',
      'message_received_by_agency',
      'message_received_by_creator',
      'message_relationship_received_by_agency',
      'message_relationship_received_by_creator',
      'questionnaire_changed_after_submit',
      'questionnaire_comment_posted',
      'questionnaire_submitted',
      'wave_client_answer_card_not_moved',
      'wave_client_answer_recorded',
      'wave_client_comment_posted',
    ]
    expect(typeKeys).toEqual(expected)
  })

  it('every live type maps to a bespoke template key that resolves in the bundle', async () => {
    const en = await loadBundle('en')
    const types = en.notifications.types

    for (const type of LIVE_TYPES) {
      expect(hasLiveTemplate(type)).toBe(true)
      const key = notificationTemplateKey(type)
      const leaf = key.replace('notifications.types.', '')
      expect(types[leaf], `missing template for live type ${type}`).toBeTypeOf('string')
      expect(key).not.toBe('notifications.types.fallback')
    }
  })

  it('every emit-less / forward-declared type routes to the fallback (no bespoke template)', async () => {
    for (const type of EMIT_LESS_TYPES) {
      expect(hasLiveTemplate(type)).toBe(false)
      expect(notificationTemplateKey(type)).toBe('notifications.types.fallback')
    }
  })

  it('a genuinely unknown string (not in the union) also routes to the fallback', () => {
    expect(notificationTemplateKey('totally.made.up.verb')).toBe('notifications.types.fallback')
    expect(hasLiveTemplate('totally.made.up.verb')).toBe(false)
  })
})

/**
 * S11.0 Ch3b + Sprint 11 — the prefs role-partition and the Ch3a template map
 * are ONE source of truth (the `LIVE_TYPES` registry). These pin that they can't
 * drift: the union of the two recipient roles' prefs types is EXACTLY the
 * TOGGLEABLE live-template types, the two roles are disjoint, and every
 * prefs-exposed type has a bespoke (non-fallback) template. A type added to /
 * dropped from the registry, or given a recipient that doesn't match its
 * template, fails here.
 *
 * AH-051 (D7) split "live" from "toggleable": the two relation-lifecycle verbs
 * are live (they render a real template) but ALWAYS-ON (`preference: null`), so
 * they are deliberately absent from both role partitions. Being connected to or
 * disconnected from an agency changes who can see and message you — it is not
 * something a user should be able to silence. The completeness assertion
 * therefore measures the toggleable set, and {@link ALWAYS_ON_TYPES} names the
 * carve-out explicitly so it can never grow by accident.
 *
 * Sprint 11 (D-10) also pins the CHANNEL partition: the `digest` channel is
 * exposed ONLY for the messaging types (the only ones whose digest consumer
 * ships) — never a dead digest toggle on a type the digest job ignores.
 */
describe('notifications prefs role-partition — single live-set source of truth', () => {
  const creatorTypes = preferenceGroupsForRole('creator').flatMap((g) => g.types.map((t) => t.type))
  const agencyTypes = preferenceGroupsForRole('agency', { clientPortal: true }).flatMap((g) =>
    g.types.map((t) => t.type),
  )

  /** Live, rendered, and deliberately not user-mutable (AH-051 D7). */
  const ALWAYS_ON_TYPES: readonly string[] = [
    'agency_creator_relation.admin_connected',
    'agency_creator_relation.disconnected',
    // AH-104b-del (B6) — work the agency counted on ended without anyone on their side
    // acting; an in-app notice only (no mail, no push), not something to silence.
    'assignment.cancelled',
  ]

  it('creator + agency prefs types partition the TOGGLEABLE live types exactly (disjoint, complete)', () => {
    // Disjoint — no type is offered to both roles.
    expect(creatorTypes.filter((t) => agencyTypes.includes(t))).toEqual([])
    // Complete — together they are exactly the live set MINUS the always-on ones.
    const toggleable = LIVE_TYPES.filter((type) => !ALWAYS_ON_TYPES.includes(type))
    expect([...creatorTypes, ...agencyTypes].sort()).toEqual([...toggleable].sort())
  })

  it('the always-on types are live but offered to NEITHER role', () => {
    for (const type of ALWAYS_ON_TYPES) {
      expect(hasLiveTemplate(type)).toBe(true)
      expect(creatorTypes).not.toContain(type)
      expect(agencyTypes).not.toContain(type)
    }
  })

  it('the known role split is honest (creator = 15 invite/review/lifecycle/messaging/jobs, agency = 8 fan-out/messaging/jobs/client portal)', () => {
    expect([...creatorTypes].sort()).toEqual(
      [
        // AH-083 — the invite dual-emit. Creator-only by construction: the
        // agency performed the invite, so it is not news to them.
        'assignment.invited',
        // AH-069 — creator-only by construction, like `campaign.job_posted`
        // below: the AGENCY performed the approval, so the completion is not
        // news to them and a toggle they would never receive is a dead control.
        'assignment.completed_on_approval',
        'assignment.draft_approved',
        'assignment.draft_rejected',
        'assignment.manually_verified',
        // AH-118 — creator-only by construction: the AGENCY changed the offer.
        'assignment.offer_edited',
        // AH-101 (⑦) — creator-only: the platform's own check passed.
        'assignment.live_verified',
        'assignment.revision_requested',
        // AH-056 — creator-only by construction: the agency listed the job, so
        // there is no agency-side counterpart to offer a toggle for.
        'campaign.job_posted',
        // AH-058 — the agency's two answers reach the CREATOR. The applicant's
        // own `submitted` verb is the agency-side one, below: the split is per
        // verb, not per feature, which is what keeps every toggle honest for
        // whoever is looking at it.
        'campaign_application.accepted',
        'campaign_application.rejected',
        'creator.approved',
        'creator.rejected',
        'message.received_by_creator',
        'message.relationship_received_by_creator',
      ].sort(),
    )
    expect([...agencyTypes].sort()).toEqual(
      [
        'assignment.contracted',
        'assignment.draft_submitted',
        // AH-058 — a creator applied. Agency-side: it is not news to the creator.
        'campaign_application.submitted',
        'message.received_by_agency',
        'message.relationship_received_by_agency',
        // PL-5.1 S10 — what the brand's people do on a shared wave (agency-only).
        'client_file.uploaded',
        'client_team.person_added',
        'file_request.fulfilled',
        'questionnaire.changed_after_submit',
        'questionnaire_comment.posted',
        'questionnaire.submitted',
        'wave_client_answer.card_not_moved',
        'wave_client_answer.recorded',
        'wave_client_comment.posted',
      ].sort(),
    )
  })

  it('every prefs-exposed type has a bespoke (non-fallback) template — no drift from Ch3a', () => {
    for (const type of [...creatorTypes, ...agencyTypes]) {
      expect(hasLiveTemplate(type)).toBe(true)
      expect(notificationTemplateKey(type)).not.toBe('notifications.types.fallback')
    }
  })

  it('the digest channel is exposed ONLY for the messaging types (D-10 honest channel lift)', () => {
    const rows = [
      ...preferenceGroupsForRole('creator'),
      ...preferenceGroupsForRole('agency', { clientPortal: true }),
    ].flatMap((g) => g.types)

    const withDigest = rows.filter((r) => r.channels.includes('digest')).map((r) => r.type)
    expect(withDigest.sort()).toEqual(
      ['message.received_by_agency', 'message.received_by_creator'].sort(),
    )
    // Every live type still supports the in-app feed.
    expect(rows.every((r) => r.channels.includes('in_app'))).toBe(true)
  })

  it('the email channel is exposed only where the backend guard exists (AH-101)', () => {
    const rows = [
      ...preferenceGroupsForRole('creator'),
      ...preferenceGroupsForRole('agency', { clientPortal: true }),
    ].flatMap((g) => g.types)

    const withEmail = rows.filter((r) => r.channels.includes('email')).map((r) => r.type)
    // PL-5.1 S10: the answer and the comment get the batched e-mail; the card-not-moved warning is in-app only.
    // PL-6X.1: the questionnaire submit, change and comment get the batched e-mail too.
    expect(withEmail).toHaveLength(19)
    // The agency-inviter mails and the account-lifecycle mails never get a switch.
    for (const type of [
      'assignment.draft_submitted',
      'assignment.contracted',
      'creator.approved',
      'creator.rejected',
      'message.received_by_agency',
      'message.relationship_received_by_agency',
    ] as const) {
      expect(withEmail).not.toContain(type)
    }
  })
})
