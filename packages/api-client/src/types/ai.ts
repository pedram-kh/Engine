/**
 * PL-9.1, PL-9.2 — AI drafts (agency side) and the spending limits (platform admin). Behind `ai_enabled` (404 `not_found` while off);
 * scripts and translations also need `creators_scripts_enabled`.
 *
 * A draft is a proposal in a place of its own: it becomes real (a USP, a matrix cell, a concept, the texts of a script) only when a person
 * accepts it.
 */

export type AiKind = 'usps' | 'matrix' | 'concepts' | 'scripts' | 'translation'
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
  /** A script: the concept it was written from (null when it was deleted since). */
  concept?: string | null
  /** A translation: the two letters of its language. */
  language?: string | null
}

/** Who speaks in the video, asked before every translation and kept nowhere (rulings T1 and D4). */
export const AI_SPEAKERS = ['woman', 'man', 'not_said'] as const
export type AiSpeaker = (typeof AI_SPEAKERS)[number]

/** The longest "product line" a person can type before asking for a script or a translation. `ProductLine.php` is the source. */
export const AI_PRODUCT_MAX = 160

/** What an ask carries, by kind: USPs `file`; a script `concept`, `product`, `duration_seconds`; a translation `speaker`, `product`, `again`. */
export interface AiAskBody {
  file?: string
  concept?: string
  product?: string
  duration_seconds?: number
  speaker?: AiSpeaker
  again?: boolean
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
export interface AiConceptContent {
  title: string
  /** The USPs' ULIDs. They are not changed on a draft. */
  usps: string[]
  funnel_stage: 'tofu' | 'mofu' | 'bofu' | null
  product: string | null
  angle: string | null
  primary_message: string | null
  hypothesis: string | null
  hook: string | null
  format_visual: string | null
  key_points: string[]
  payoff: string | null
  cta: string | null
}
/**
 * A script's draft: `duration_seconds`, `hook_<number>_audio|overlay|visual|shot`, `line_<number or ULID>_text|visual|shot|cta`.
 * A translation's: `hook_<ULID>_audio|overlay`, `line_<ULID>_text`. `scriptDraftLogic.ts` reads the names.
 */
export type AiBlockFields = {
  [field: `hook_${string}` | `line_${string}`]: string | boolean | null | undefined
}
export type AiDraftContent = Partial<AiUspContent> &
  Partial<AiCellContent> &
  Partial<AiConceptContent> & { duration_seconds?: number } & AiBlockFields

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
  /** Somebody wrote in these places since: it cannot be accepted until the fields are emptied. */
  place_taken?: string[]
  /** A translation, to look at and not refused: a number of the English is not in the text; a line on the screen; "not said". */
  number_missing?: string[]
  check_on_screen?: string[]
  speaker_not_said?: boolean
  /** A translation asked for again (ruling D2): where accepting replaces AI text that nobody touched. */
  replaces?: string[]
  /** The ULID of what it became. */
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
  /** The code a question would be refused with here (`ai.script_not_draft`), or null when a draft can be asked for. */
  closed?: string | null
  /** Scripts and translations: the line about the product that the brand's own texts give, and the names to pick from. */
  product?: { line: string | null; names: string[] }
  /** A translation: whether its language is offered, and whether the result is likely weaker (Irish, Maltese). */
  language?: { code: string; offered: boolean; weak: boolean }
  /** What is open: a script's empty hooks (by number), all its lines or the empty ones; a translation's fields, empty and "again". */
  open?: {
    hooks?: number[]
    lines?: boolean
    gaps?: string[]
    empty?: string[]
    again?: string[]
  }
}

export interface AiStatus {
  /** False when no provider is set up on this server. */
  available: boolean
  budget: {
    limit_set: boolean
    nearly_used: boolean
    used_up: boolean
  }
  file_max_bytes: number
}

/** The agency's own month in money (Settings, its admins only). US cents. */
export interface AiUsage {
  limit_set: boolean
  nearly_used: boolean
  used_up: boolean
  used_cents: number
  limit_cents: number | null
}
export interface AiUsageEnvelope {
  data: AiUsage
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
