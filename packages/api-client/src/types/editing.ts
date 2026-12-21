/**
 * PL-7.1 — video editing: the editor's jobs, the job page, the wave's editing spec, the brand kit and the questions thread.
 *
 * Endpoint prefix: `/api/v1/agencies/{agency}/editing`, behind `editing_enabled` (every route answers 404 `not_found` while it is off).
 * Shapes mirror `EditingJobReader`, `WaveEditingSpec`, `BrandKit` and `EditingMessages` on the API.
 */

export type EditingJobState =
  | 'ready'
  | 'on_hold'
  | 'editing'
  | 'in_review'
  | 'changes_requested'
  | 'approved'

export type EditingAspectRatio = '9:16' | '4:5' | '1:1' | '16:9'

export const EDITING_ASPECT_RATIOS: readonly EditingAspectRatio[] = ['9:16', '4:5', '1:1', '16:9']

export interface EditingJobRow {
  id: string
  state: EditingJobState
  in_pool: boolean
  /** Staging walk part 4: no editor sees it until the agency releases it to the pool or assigns an editor. */
  held: boolean
  script_removed: boolean
  script_changed_at: string | null
  script_number: number
  /** PL-7.3 Stage 2: the wave creator's id (the board card drawer's `wave_handoff.review.slot`); an id only. */
  slot?: string | null
  creator: {
    name: string | null
    market: { id: string; name: string; code: string } | null
  }
  wave: { id: string; name: string } | null
  brand: { id: string; name: string } | null
  editor: { id: string; name: string } | null
  assignment_source: 'assigned' | 'claimed' | null
  assigned_at: string | null
  started_at: string | null
  due_on: string | null
  revision: number
  /** PL-7.3: the revision round (0 before any). */
  round?: number
  /** PL-7.2: the job's ads counted per state (slots not yet made count as empty). */
  ads?: EditingAdCounts
  /**
   * PL-7.2 Stage 2: a 15-minute inline link to the first ad thumbnail of the job, only for a job the reader works on; null otherwise
   * (the screens draw the placeholder). Never stored.
   */
  thumbnail_url?: string | null
}

export interface EditingJobCounts {
  assigned_to_me: number
  due_this_week: number
  ready_to_edit: number
  changes_requested: number
}

export interface EditingSpec {
  wave_id?: string
  aspect_ratios: EditingAspectRatio[]
  min_seconds: number | null
  max_seconds: number | null
  subtitles: string | null
  placement: string | null
  end_card: string | null
  edits_due_days_before_go_live: number
  revision: number
  choices?: { aspect_ratios: EditingAspectRatio[] }
}

export type EditingFootageKind = 'hook' | 'line' | 'broll'

export interface EditingFootageFile {
  id: string
  lane: string
  container: string | null
  bytes: number | null
}

/** One block (a hook, a line or a B-roll shot) of the job's script, with its approved files. */
export interface EditingFootageBlock {
  kind: EditingFootageKind
  ref: string
  code: string | null
  position: number
  /** The creator's own "what I actually said" text, when she gave one. */
  said_text: string | null
  files: EditingFootageFile[]
}

export interface EditingExtraFile {
  id: string
  kind: string
  container: string | null
  bytes: number | null
  note: string | null
}

export type EditingKitKind = 'music' | 'logo' | 'font' | 'end_card' | 'other'

export const EDITING_KIT_KINDS: readonly EditingKitKind[] = [
  'music',
  'logo',
  'font',
  'end_card',
  'other',
]

export interface EditingKitFile {
  id: string
  kind: EditingKitKind
  name: string
  bytes: number | null
  status: 'uploading' | 'ready'
  added_at: string | null
}

/** The frozen script version the brief carries (the same shape a script version snapshot is read in, with `ref` ids). */
export interface EditingScriptContent {
  languages?: string[]
  hooks?: Array<{
    ref: string
    position: number
    letter?: string
    shot_type?: string | null
    visual_description?: string | null
    texts?: { audio?: Record<string, string>; overlay?: Record<string, string> }
  }>
  lines?: Array<{
    ref: string
    position: number
    number?: number
    cta?: boolean
    shot_type?: string | null
    visual_description?: string | null
    texts?: Record<string, string>
    broll?: Array<{
      ref?: string
      position: number
      code?: string
      shot_type?: string | null
      description?: string | null
    }>
  }>
}

export interface EditingJob extends EditingJobRow {
  script: { number: number; version: number; content: EditingScriptContent }
  spec: EditingSpec
  notes: string | null
  notes_updated_at: string | null
  footage: EditingFootageBlock[]
  extras: EditingExtraFile[]
  kit: EditingKitFile[]
  can: {
    download: boolean
    claim: boolean
    release: boolean
    /** Staging walk part 4: admin and manager, while the job waits for its release. */
    release_to_pool: boolean
    assign: boolean
    edit_notes: boolean
    edit_due: boolean
    message: boolean
  }
}

export interface EditingLink {
  id: string
  url: string
  expires_in: number
}

export interface EditingMessage {
  id: string
  body: string | null
  removed: boolean
  /** NULL when the author's account is gone: the screen says "a former team member" (ruling R2). */
  author: { id: string; name: string; is_editor: boolean } | null
  mine: boolean
  edited_at: string | null
  created_at: string
}

export interface EditingSpecPayload {
  aspect_ratios: EditingAspectRatio[]
  min_seconds: number | null
  max_seconds: number | null
  subtitles: string | null
  placement: string | null
  end_card: string | null
  edits_due_days_before_go_live: number
  revision: number
}

export interface EditingKitUploadStart {
  upload: string
  part_bytes: number
  part_count: number
  max_bytes: number
}

/*
 * PL-7.2 — final ads. Shapes mirror `EditingAdReader` (the upload page, the deliverables) and `EditingAdUploads` (the upload protocol
 * of one version and its thumbnail) on the API.
 */

export type EditingAdState =
  | 'empty'
  | 'uploaded'
  | 'in_review'
  | 'changes_requested'
  | 'approved'
  | 'retired'

export interface EditingAdCounts {
  total: number
  empty: number
  uploaded: number
  in_review: number
  changes_requested: number
  approved: number
}

/** The reported numbers against the wave's spec: information only, never a decision. */
export type EditingSpecMatch = 'matches' | 'outside' | 'unknown'

export interface EditingAdVersion {
  id: string
  number: number
  bytes: number | null
  container: 'mp4' | 'mov' | null
  /** The editor's own file name; NULL after the creator's erasure. */
  file_name: string | null
  reported: { width: number | null; height: number | null; duration_ms: number | null }
  spec_check: { format: EditingSpecMatch; length: EditingSpecMatch }
  /** NULL when the uploader's account is gone ("a former team member"). */
  uploaded_by: { id: string; name: string } | null
  uploaded_at: string | null
  thumbnail: boolean
  thumbnail_url?: string | null
}

export interface EditingAdOpenUpload {
  id: string
  status: 'uploading' | 'completing'
  bytes: number
  started_at: string
  mine: boolean
}

export interface EditingAd {
  id: string
  position: number
  /** The hook's letter ("A"). */
  code: string | null
  state: EditingAdState
  /** The hook's words changed after a version was uploaded (marked by the server). */
  changed_since_upload: boolean
  current_version: string | null
  versions: EditingAdVersion[]
  open_upload: EditingAdOpenUpload | null
}

export interface EditingRetiredAd {
  id: string
  position: number
  code: string | null
  retired_at: string | null
  versions: EditingAdVersion[]
}

export interface EditingAdsPage {
  job: { id: string; state: EditingJobState; revision: number; script_changed_at: string | null }
  spec: EditingSpec
  ads: EditingAd[]
  retired_ads?: EditingRetiredAd[]
  counts: EditingAdCounts
  limits: {
    max_bytes: number
    part_bytes: number
    containers: string[]
    thumbnail: { mime: string; max_bytes: number; min_side: number; max_side: number }
  }
  can: { upload: boolean; submit: boolean; release: boolean }
}

export interface EditingAdUploadStart {
  upload: string
  part_bytes: number
  part_count: number
  max_bytes: number
}

export interface EditingAdUploadResume {
  upload: string
  ad: string
  status: 'uploading' | 'completing' | 'uploaded' | 'aborted'
  bytes: number
  part_bytes: number
  part_count: number
  parts: number[]
}

export interface EditingAdVersionDone {
  id: string
  ad: string
  status: string
  number: number | null
  bytes: number | null
  container: string | null
}

export interface EditingDeliverableAd {
  id: string | null
  position: number
  code: string | null
  state: EditingAdState
  current_version: {
    id: string
    number: number
    thumbnail: boolean
    thumbnail_url?: string | null
  } | null
}

export interface EditingDeliverableJob {
  id: string
  state: EditingJobState
  /** PL-7.3: the revision round (0 before any). */
  round: number
  script_number: number
  script_removed: boolean
  editor: { id: string; name: string } | null
  counts: EditingAdCounts
  /** May this reader play and download this job's versions (the team; an editor on their own job). */
  can_open?: boolean
  ads: EditingDeliverableAd[]
}

export interface EditingDeliverables {
  wave: { id: string; name: string }
  read_only: boolean
  /** The team: every job of the wave. An editor: only the jobs they hold (PL-7.2 walk fix B3). */
  creators: Array<{
    creator: { name: string | null; market: { id: string; name: string; code: string } | null }
    jobs: EditingDeliverableJob[]
  }>
  /** The wave's totals over EVERY job, for the team and an editor alike (numbers only); `creators` counts the wave's creators. */
  counts: EditingAdCounts & {
    jobs: number
    jobs_in_review: number
    /** PL-7.3 */
    jobs_changes_requested: number
    /** PL-7.3 */
    jobs_approved: number
    creators: number
  }
  ready_for_client: boolean
  not_ready_reason: 'no_ads' | 'not_all_approved' | null
  approved_of_total: { approved: number; total: number }
  /** Staging walk C15: every ad of the wave approved by the client. The team only, with client ad review on; null until it is so. */
  client_approved?: AdsClientApproved | null
}

export interface AdsClientApproved {
  count: number
  /** When the last of them was approved. */
  approved_at: string
}

/*
 * PL-7.3 — the review player and the revision round. Shapes mirror `EditingReviewReader` (`GET jobs/{job}/review`,
 * `GET jobs/{job}/revisions`), `EditingComments` (`GET|POST versions/{v}/comments`, `PATCH|DELETE comments/{c}`,
 * `POST|DELETE comments/{c}/done`) and `EditingReview` (`POST ads/{ad}/approve`, `POST ads/{ad}/changes`, `POST jobs/{job}/resubmit`).
 * Play and download links are not in these payloads: the player asks `versions/{v}/play` and `versions/{v}/download` (PL-7.2) when
 * it needs them. A person whose account is gone is `null` ("a former team member").
 */

/** The shapes of a drawing; the same words as `EditingDrawing::TYPES` (a parity test pins them). */
export type EditingDrawingType = 'pen' | 'arrow' | 'rect' | 'ellipse'

export const EDITING_DRAWING_TYPES: readonly EditingDrawingType[] = [
  'pen',
  'arrow',
  'rect',
  'ellipse',
]

/** The five colours, as words (the screen maps each to a token); `EditingDrawing::COLORS`. */
export type EditingDrawingColor = 'red' | 'yellow' | 'green' | 'blue' | 'white'

export const EDITING_DRAWING_COLORS: readonly EditingDrawingColor[] = [
  'red',
  'yellow',
  'green',
  'blue',
  'white',
]

/** What the API accepts; anything past these is refused with `editing.drawing_invalid` and a `meta.reason`. */
export const EDITING_DRAWING_LIMITS = {
  shapes: 20,
  penPoints: 500,
  bytes: 16384,
  minWidth: 1,
  maxWidth: 3,
} as const

export const EDITING_COMMENT_LIMITS = {
  /** Characters of a comment (and of a reviewer's note). */
  length: 2000,
  perVersion: 1000,
  /** A comment may sit this far past the version's reported end. */
  endSlackMs: 1000,
} as const

/** One shape; every point is [x, y] between 0 and 1, relative to the video picture (arrow, rect, ellipse: exactly two points). */
export interface EditingDrawingShape {
  type: EditingDrawingType
  color: EditingDrawingColor
  width: number
  points: Array<[number, number]>
}

export interface EditingDrawing {
  v: 1
  shapes: EditingDrawingShape[]
}

export interface EditingComment {
  id: string
  at_ms: number
  /** NULL once removed (the comment keeps its place). */
  body: string | null
  drawing: EditingDrawing | null
  removed: boolean
  author_kind: 'agency' | 'client'
  author: { id: string; name: string; is_editor: boolean } | null
  mine: boolean
  done: boolean
  /** The round the comment was made in (0 before any round). */
  round: number
  edited_at: string | null
  created_at: string
  /** `reply`: replies are open (the ad's current version, the round open, the ad neither approved nor retired). */
  can: { edit: boolean; remove: boolean; tick: boolean; reply: boolean }
  /** PL-7.3 walk C1: one level of replies, oldest first. Absent on an answer older than the walk fixes. */
  replies?: EditingReply[]
}

/** PL-7.3 walk C1: a reply under a comment: text only (no time of its own, no drawing, no tick). */
export interface EditingReply {
  id: string
  /** NULL once removed (the reply keeps its place). */
  body: string | null
  removed: boolean
  author_kind: 'agency' | 'client'
  author: { id: string; name: string; is_editor: boolean } | null
  mine: boolean
  edited_at: string | null
  created_at: string
  can: { edit: boolean; remove: boolean }
}

/** POST comments/{c}/replies: the reply, and whether this request made it. */
export type EditingReplyCreated = EditingReply & { created: boolean }

/** POST versions/{v}/comments: the comment, and whether this request made it (false: the same request id was seen before). */
export type EditingCommentCreated = EditingComment & { created: boolean }

export interface EditingVersionComments {
  version: { id: string; number: number; current: boolean; duration_ms: number | null }
  comments: EditingComment[]
}

export type EditingDecisionWord = 'approved' | 'changes_requested'

export interface EditingAdDecision {
  id: string
  decision: EditingDecisionWord
  version: string | null
  version_number: number | null
  note: string | null
  decided_by_kind: 'agency' | 'client'
  decided_by: { id: string; name: string } | null
  round: number
  created_at: string
  /** PL-8 walk R.6.17: the client asked for these changes; `decided_by` sent them to the editor. Absent otherwise. */
  from_client?: true
}

export interface EditingRound {
  number: number
  state: 'open' | 'resubmitted'
  /** `client_feedback` (PL-8): the client asked for the changes; `opened_by` sent them to the editor. */
  reason: 'changes_requested' | 'script_changed' | 'client_feedback'
  opened_at: string
  opened_by: { id: string; name: string } | null
  resubmitted_at: string | null
}

export interface EditingReviewJob {
  id: string
  state: EditingJobState
  round: number
  revision: number
  script_number: number
  creator: { name: string | null }
  editor: { id: string; name: string } | null
  script_changed_at: string | null
}

export interface EditingReviewVersion {
  id: string
  number: number
  current: boolean
  uploaded_at: string | null
  uploaded_by: { id: string; name: string } | null
  duration_ms: number | null
  width: number | null
  height: number | null
  container: string | null
  comment_count: number
  thumbnail_url: string | null
}

export interface EditingReviewAd {
  id: string
  position: number
  code: string | null
  state: EditingAdState
  changed_since_upload: boolean
  current_version: string | null
  /** Newest first. */
  versions: EditingReviewVersion[]
  /** Newest first. */
  decisions: EditingAdDecision[]
  /** The version whose comments are below: the current one, or the one asked for with `?version=`. */
  shown_version: string | null
  comments: EditingComment[]
  can: { decide: boolean; comment: boolean }
}

export interface EditingReview {
  job: EditingReviewJob
  round: EditingRound | null
  ads: EditingReviewAd[]
  counts: EditingAdCounts
  /** Every ad of the job approved (PL-8 starts there; nothing is sent to the client in PL-7). */
  ready_for_client: boolean
  can: { decide: boolean }
  /** PL-8 walk R.6.4: the batch with the client that holds this job. The agency team only, and only while client ad review is on. */
  client_batch?: { id: string; name: string } | null
}

export interface EditingRevisionAd {
  id: string
  position: number
  code: string | null
  state: EditingAdState
  /** Sent back in the latest round (or, while it is open, an ad the script added). */
  in_round: boolean
  /** A newer version than the one sent back is there. */
  fixed: boolean
  current_version: { id: string; number: number } | null
  sent_back_version: { id: string; number: number } | null
  note: string | null
  decided_by: { id: string; name: string } | null
  decided_at: string | null
  /** The comments of the version that was sent back, with the editor's ticks. */
  comments: EditingComment[]
  /**
   * PL-8 Part 2: the brand's comments the agency sent with this round, only while client ad review is on (absent otherwise). Labelled
   * "Client": no name, no id of a person or a submission, no replies of the client conversation.
   */
  client_comments?: EditingRevisionClientComment[]
}

export interface EditingRevisionClientComment {
  id: string
  at_ms: number | null
  body: string | null
  drawing: EditingDrawing | null
  author: { label: 'Client' }
  version: { id: string | null; number: number | null }
  /** PL-8X walk R.X.9: the editor's own tick. The editor and the agency see it; the client never receives it. */
  done?: boolean
  can?: { tick: boolean; reply: boolean }
  /** PL-8X walk R.X.10: the editor's questions about this comment. They go to the agency only, never to the client. */
  replies?: EditingReply[]
}

export interface EditingRevisions {
  job: EditingReviewJob
  round: EditingRound | null
  ads: EditingRevisionAd[]
  /** "n of m fixed": ads with a new version, never ticks. */
  fixed: { fixed: number; of: number }
  can: { upload: boolean; resubmit: boolean }
}
