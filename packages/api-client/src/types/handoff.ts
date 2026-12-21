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
  /** PL-6.3: the footage line, once the creator has begun uploading. */
  footage?: FootageSummary
  /** Where the editing of each script stands: only with the editing flag on and once a job exists. */
  editing?: HandoffEditingLine[]
}

/** `held` (no editor sees it until the agency releases it), `pool` (any editor may claim it), `with_editor`, the agency's review, or `on_hold` (it waits for a re-filmed clip). */
export type HandoffEditingState =
  | 'held'
  | 'pool'
  | 'with_editor'
  | 'in_review'
  | 'approved'
  | 'on_hold'

export interface HandoffEditingLine {
  job: string
  script: string
  script_number: number
  state: HandoffEditingState
  /** The editor's name; null while nobody has the job. */
  editor: string | null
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
  /** Null when nobody chose a date and the agency's usual one is already past for this go-live (staging walk B3). */
  film_by_on: string | null
  upload_by_on: string | null
  /** True when a usual date was left out because it is past: the person has to choose. */
  usual_dates_passed: boolean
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
  brief: Omit<ScriptBrief, 'revision' | 'concept'> | null
  /** "The idea": three fields of the concept as it was sent; null on a script sent before concepts. */
  idea: { title: string; angle: string | null; format_visual: string | null } | null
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

/* ------------------------------------------------------------------------------------------------------------------------------ *
 * PL-6.3 — footage. The creator uploads one clip per slot straight to the object store in parts; the agency reviews them slot by
 * slot. No signed link is ever part of a stored shape: a link comes back from its own call and is used at once.
 * ------------------------------------------------------------------------------------------------------------------------------ */

/** The whole submission: `not_started` before the first clip, then `in_progress`, `submitted`, `refilm_asked`, `approved`. */
export type FootageState = 'not_started' | 'in_progress' | 'submitted' | 'refilm_asked' | 'approved'

export type FootageSlotKind = 'hook' | 'line' | 'broll'

/** A slot: `empty`, `uploaded` (a clip is there), `refilm_asked` (the agency asked again), `approved`. */
export type FootageSlotState = 'empty' | 'uploaded' | 'refilm_asked' | 'approved'

export interface FootageProgress {
  total: number
  uploaded: number
  approved: number
  refilm_asked: number
  /** Hooks and lines still empty: they block Submit. */
  required_missing: number
  /** B-roll still empty: allowed, with a warning. */
  broll_missing: number
  to_review: number
  /** A1: `total`, `uploaded` and `approved` count BLOCKS (a hook, a line or a B-roll shot); these two count the files themselves. */
  files: number
  files_approved: number
}

export interface FootageClipInfo {
  id: string
  bytes: number | null
  container: string | null
  /** The creator's own file name: only in the creator's view, never the agency's. */
  name?: string | null
  completed_at: string | null
}

export interface FootageSlotBase {
  id: string
  script: number
  kind: FootageSlotKind
  ref: string | null
  code: string | null
  position: number
  /** Hooks and lines are required; B-roll is not. */
  required: boolean
  state: FootageSlotState
  /** The brief changed after a file of this block was uploaded. */
  changed: boolean
  /** The agency's note when it asked for a file of this block again. */
  refilm_note?: string | null
  said_text: string | null
}

/** A1: the two files a hook or a line can hold. A B-roll shot holds a video only. */
export type FootageLane = 'video' | 'voice'

/** One FILE of a block: its own id (what Approve, Ask to re-film and a new upload address), state, note and clip. */
export interface FootageFile {
  id: string
  state: FootageSlotState
  changed: boolean
  refilm_note: string | null
  clip: FootageClipInfo | null
}

/** An upload still open on the slot (what a reload or a reopened app uses to carry on). */
export interface FootageOpenUpload {
  id: string
  status: string
  bytes: number
  name: string | null
}

export interface CreatorFootageFile extends FootageFile {
  editable: boolean
  open_upload: FootageOpenUpload | null
}

/** A block (one hook, line or B-roll shot): `id` is its video file's id; `state` is derived from its files. */
export interface CreatorFootageSlot extends FootageSlotBase {
  editable: boolean
  video: CreatorFootageFile | null
  voice: CreatorFootageFile | null
}

export interface CreatorFootage {
  assignment: string
  state: FootageState
  submitted_at: string | null
  resubmitted_at: string | null
  refilm_round: number
  progress: FootageProgress
  limits: {
    max_bytes: number
    part_bytes: number
    containers: string[]
    audio_containers?: string[]
  }
  slots: CreatorFootageSlot[]
  /** PL-6X.1: the extra files of each script. Absent from an older server. */
  extras?: FootageExtras
}

/** The file was filmed again: the agency's note, and the earlier clip while it is kept (until the new one is approved). */
export interface FootageRefilmed {
  note: string | null
  asked_at: string | null
  clip: { id: string; bytes: number | null; container: string | null } | null
}

/** A file as the agency reviews it. */
export interface AgencyFootageFile extends FootageFile {
  refilmed?: FootageRefilmed | null
}

export interface AgencyFootageSlot extends FootageSlotBase {
  /** The scripted text (hook or line) or the B-roll brief, as sent. */
  spec: Record<string, unknown> | string | null
  video: AgencyFootageFile | null
  voice: AgencyFootageFile | null
}

export interface AgencyFootage {
  state: FootageState
  submitted_at?: string | null
  resubmitted_at?: string | null
  approved_at?: string | null
  refilm_round?: number
  progress: FootageProgress
  slots: AgencyFootageSlot[]
  extras?: FootageExtras
}

/** PL-6X.1 — extra files: photos, voice and video that help the editor, up to 30 per script, each with a note of up to 300 characters. */
export type FootageExtraKind = 'photo' | 'audio' | 'video'

export interface FootageExtraItem {
  id: string
  status: 'uploading' | 'completing' | 'ready'
  kind: FootageExtraKind
  /** What the bytes turned out to be: jpg, png, heic, m4a, mp3, wav, mp4, mov. Null while it is still arriving. */
  container: string | null
  bytes: number | null
  note: string | null
  added_at: string | null
  /** The creator's own file name: only in the creator's view, never the agency's. */
  name?: string | null
}

export interface FootageExtraScript {
  script: number
  id: string
  extras: FootageExtraItem[]
}

export interface FootageExtras {
  /** Creator's view only: she may still add or change extras (the brief is read and editing has not started). */
  open?: boolean
  limits: {
    per_script: number
    max_bytes: number
    part_bytes: number
    note_max: number
    types: string[]
  }
  scripts: FootageExtraScript[]
}

/** The one-line summary on a creators-list row. */
export interface FootageSummary {
  state: FootageState
  slots: number
  filled: number
  approved: number
  refilm: number
}

/** What the server says about one upload (start, resume, complete). */
export interface FootageUploadInfo {
  clip: string
  status: string
  bytes: number
  part_bytes: number
  part_count: number
  uploaded_parts: number[]
  resumed: boolean
  expires_at: string
}

export interface FootagePartLink {
  number: number
  bytes: number
  /** A signed link. Used at once, never stored, logged or shown. */
  url: string
}

/** A play or download link: used at once (a player's `src`, a download), never kept. */
export interface FootageLink {
  url: string
  expires_in: number
}

/** What the agency changed on one clip. */
export interface FootageDecision {
  slot: string
  state: FootageSlotState
  /** A1: the state of the whole block after this decision. */
  block_state?: FootageSlotState
  footage_state: FootageState
}
