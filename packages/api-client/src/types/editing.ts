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
  script_removed: boolean
  script_changed_at: string | null
  script_number: number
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
