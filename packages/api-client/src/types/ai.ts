/**
 * PL-9.1 — AI drafts (agency side) and the spending limits (platform admin). Behind `ai_enabled` (404 `not_found` while off).
 *
 * A draft is a proposal in a place of its own: it becomes a USP or a matrix cell only when a person accepts it.
 */

export type AiKind = 'usps' | 'matrix'
export type AiRunState = 'asked' | 'running' | 'done' | 'failed' | 'refused'

export interface AiRun {
  id: string
  kind: AiKind
  state: AiRunState
  /** A code, never a text of the provider. Null unless the run failed or was refused. */
  reason: string | null
  asked_by: string | null
  asked_at: string
  finished_at: string | null
  with_file: boolean
}

/** What a draft holds: the fields of a USP, or the three of a matrix cell. */
export interface AiUspContent {
  title: string
  explainer: string | null
  creative_angle: string | null
  copy_seed: string | null
}
export interface AiCellContent {
  level: 'priority' | 'support' | 'low'
  message_line: string | null
  rationale: string | null
}
export type AiDraftContent = Partial<AiUspContent> & Partial<AiCellContent>

export interface AiDraft {
  id: string
  kind: AiKind
  state: 'proposed' | 'accepted' | 'accepted_edited' | 'thrown_away' | 'replaced' | 'expired'
  position: number
  persona: string | null
  usp: string | null
  content: AiDraftContent | null
  /** A person changed it after the AI wrote it. */
  edited: boolean
  /** The fields that are longer than the place they are for: it cannot be accepted until they are shortened. */
  too_long: string[]
  /** The fields that name a USP or a persona by a code of ours ("U2"): the same rule. */
  has_code: string[]
  /** The ULID of the USP or cell it became. */
  became: string | null
}

export interface AiDraftPage {
  /** The last run of this section, whatever its state. */
  run: AiRun | null
  /** Only the drafts nobody has decided on. */
  drafts: AiDraft[]
  /** The USPs (or personas) were changed after these drafts were written. */
  changed_since: boolean
  /** The client approved this section: nothing can be asked or accepted. */
  approved: boolean
  /** The client sees this section live: accepting shows it at once. */
  client_sees: boolean
}

export interface AiStatus {
  /** False when no provider is set up on this server. */
  available: boolean
  budget: {
    limit_set: boolean
    nearly_used: boolean
    used_up: boolean
    /** US cents; null for staff, who see no amounts. */
    used_cents: number | null
    limit_cents: number | null
  }
  file_max_bytes: number
}

export interface AiStatusEnvelope {
  data: AiStatus
}
export interface AiDraftPageEnvelope {
  data: AiDraftPage
}
export interface AiRunEnvelope {
  data: AiRun
}
export interface AiAskEnvelope {
  /** `started` is false when a run was already going: this is that same run. */
  data: { run: AiRun; started: boolean }
}
export interface AiDraftEnvelope {
  data: AiDraft
}
export interface AiDraftListEnvelope {
  data: AiDraft[]
}

// The platform admin's page ------------------------------------------------------------------------------------

export type AiLimitScope = 'platform' | 'agency_default' | 'agency' | 'run'

export interface AiLimitsResource {
  /** `YYYY-MM`, UTC. */
  month: string
  provider: { name: string; model: string | null; not_ready: string | null }
  limits: {
    platform_cents: number | null
    agency_default_cents: number | null
    run_cents: number | null
  }
  /** Used on the whole platform this month, US cents. */
  used_cents: number
  /** Agencies with an amount of their own or any use this month. */
  agencies: Array<{ id: string; name: string; own_cents: number | null; used_cents: number }>
  /** The last 50 changes, newest first. */
  changes: Array<{
    id: string
    scope: AiLimitScope
    agency: string | null
    old_cents: number | null
    new_cents: number | null
    reason: string
    changed_by: string | null
    changed_at: string
  }>
}
export interface AiLimitsEnvelope {
  data: AiLimitsResource
}
export interface AiLimitPayload {
  scope: AiLimitScope
  agency?: string
  amount_cents: number
  reason: string
}
