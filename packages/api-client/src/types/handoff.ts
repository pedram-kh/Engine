/**
 * PL-6.2 — sending the brief. The agency's side (the `handoff` node of a Creators-step slot, the send preview, the wave's
 * "Dates for creators" and "Notes for creators") and the creator's side (the brief she was sent).
 *
 * Agency endpoints sit under /api/v1/agencies/{agency}/brands/{brand}/waves/{wave}/strategy and answer 404 `not_found` unless all
 * five flags are on. Creator endpoints: /api/v1/creators/me/assignments/{assignment}/brief (same 404).
 */

import type { ScriptBrief } from './scripts'

/** Why a creator cannot be sent the brief yet (codes of `HandoffReadiness`). */
export type HandoffReason =
  | 'creator_not_accepted'
  | 'client_has_not_approved_creator'
  | 'no_scripts'
  | 'scripts_not_approved'
  | 'already_sent'
  | 'declined'
  | 'creator_unavailable'

export type HandoffState = 'not_sent' | 'sent' | 'viewed' | 'acknowledged' | 'overdue' | 'declined'

/** The three dates of a sent brief, `YYYY-MM-DD`. */
export interface HandoffDates {
  acknowledge_by: string
  film_by: string
  upload_by: string
}

/** The `handoff` node of a slot. Present only with the hand-off flag on; a normal campaign's slot has no such key. */
export interface WaveCreatorHandoff {
  ready: boolean
  reasons: HandoffReason[]
  state: HandoffState
  sent_at?: string
  version?: number
  viewed_at?: string | null
  acknowledged_at?: string | null
  declined_at?: string | null
  /** Admin and manager only, and only once declined: the creator's own words. Plain text. */
  decline_reason?: string | null
  dates?: HandoffDates
  /** A newer approved script is waiting to be sent. */
  update_pending?: boolean
  /** F2: dates (no name) the creator already works on ANOTHER campaign, touching this brief's days. Information only. */
  other_work?: HandoffOtherWork[]
}

export interface HandoffOtherWork {
  from: string
  to: string
}

/** What the send dialog shows about one script. */
export interface HandoffPreviewScript {
  number: number
  version: number | null
  approved: boolean
  has_text: boolean
  /** Languages of the market with no text in this script (Q10): the creator then receives English only. */
  languages_missing: string[]
}

export interface HandoffSendDates {
  ack_due_on: string
  film_due_on: string
  upload_due_on: string
}

export type HandoffWarning =
  | { code: 'exclusive_hold_ends_before_film' }
  | { code: 'blocked_dates'; blocks: { starts_at: string; ends_at: string }[] }

export interface HandoffPreview {
  slot: string
  creator: { name: string | null }
  ready: boolean
  reasons: HandoffReason[]
  scripts: HandoffPreviewScript[]
  dates: HandoffSendDates
  notes: string | null
  /** A code (`handoff.exclusive_elsewhere`) when the creator is held exclusively by another brand for these dates: a plain refusal. */
  blocked: string | null
  warnings: HandoffWarning[]
  /** F2: every range of work on another campaign from today on; the dialog shows those that touch the dates it holds. */
  other_work?: HandoffOtherWork[]
}

export interface HandoffPreviewResponse {
  data: HandoffPreview
}

export interface HandoffSendPayload {
  ack_due_on?: string
  film_due_on?: string
  upload_due_on?: string
  acknowledge_warnings?: boolean
}

export interface HandoffDatesPayload {
  ack_due_on?: string
  film_due_on?: string
  upload_due_on?: string
}

/** The wave's own dates and notes for creators (`GET` and `PATCH .../strategy/handoff`). */
export interface HandoffSettings {
  ack_by_on: string | null
  film_by_on: string
  upload_by_on: string
  creator_notes: string | null
  stored: boolean
}

export interface HandoffSettingsResponse {
  data: HandoffSettings
}

export interface HandoffSettingsPayload {
  ack_by_on?: string | null
  film_by_on?: string
  upload_by_on?: string
  creator_notes?: string | null
}

// ---------------------------------------------------------------------------------------------------------------------
// The creator's brief
// ---------------------------------------------------------------------------------------------------------------------

export interface CreatorBriefImage {
  id: string
  position: number
  /** Streams through the authenticated route: fetch it with the session, never as a plain `<img src>`. */
  file_url: string
  thumbnail_url: string | null
}

export interface CreatorBriefHook {
  id: string
  letter: string
  shot_type: string | null
  visual_description: string | null
  /** `texts[field][language]`; an empty text is absent. */
  texts: Record<'audio' | 'overlay', Record<string, string>>
  images: CreatorBriefImage[]
}

export interface CreatorBriefBroll {
  code: string
  position: number
  shot_type: string | null
  description: string | null
}

export interface CreatorBriefLine {
  id: string
  number: number
  cta: boolean
  shot_type: string | null
  visual_description: string | null
  /** `texts[language]`. */
  texts: Record<string, string>
  broll: CreatorBriefBroll[]
  images: CreatorBriefImage[]
}

export interface CreatorBriefScript {
  /** True when this script differs from what she held before the last "Send update". */
  changed: boolean
  number: number
  version: number
  languages: string[]
  /** The brief as it stood at the send (persona, USPs, angle, duration, the setting of the video). */
  brief: Omit<ScriptBrief, 'revision'> | null
  hooks: CreatorBriefHook[]
  lines: CreatorBriefLine[]
}

export interface CreatorBrief {
  assignment: string
  campaign_name: string | null
  version: number
  sent_at: string
  /** A newer version she has not opened yet. */
  updated: boolean
  /** `time_zone` is the zone the creator stored, or null (the page then names none). */
  dates: HandoffDates & { time_zone: string | null }
  dates_changed: boolean
  notes: string | null
  acknowledged_at: string | null
  declined_at: string | null
  scripts: CreatorBriefScript[]
}

export interface CreatorBriefResponse {
  data: CreatorBrief
}
