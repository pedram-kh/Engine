/**
 * PL-1.1 — waves of a brand. Mirrors `WaveResource` / `WaveController` in `apps/api`
 * (`MOD/Waves`). Ulids only: no internal id and no `agency_id` is ever sent.
 */

import type { CampaignStatus, CampaignType } from './campaign'

/** One case in PL-1.1; later chunks add cases. */
export type WaveStatus = 'draft'

export interface WaveBrandRelationship {
  data: { id: string; type: 'brands'; attributes: { name: string } }
}

export interface WaveCampaignRelationship {
  data: {
    id: string
    type: 'campaigns'
    attributes: { name: string; status: CampaignStatus; campaign_type?: CampaignType }
  }
}

export interface WaveCreatedByRelationship {
  data: { id: string; type: 'users'; attributes: { name: string } }
}

/**
 * PL-2.4 — a market is a named group of one or more countries. `id` is its ULID, `code` the short code (2 to 6 capitals or
 * digits, unique within the wave, the prefix of its persona codes), `countries` uppercase ISO 3166-1 alpha-2 codes.
 */
export interface WaveMarket {
  id: string
  name: string
  code: string
  countries: string[]
}

/** A market in a create or edit body: `id` only for a market that exists, `code` omitted to let the server derive it. */
export interface WaveMarketInput {
  id?: string
  name: string
  code?: string | null
  countries: string[]
  /** Edit only (PL-2.4 A1): make this market's personas with the standard code follow a changed short code. */
  rename_persona_codes?: boolean
}

export interface WaveResource {
  id: string
  type: 'waves'
  attributes: {
    name: string
    /** A plain `Y-m-d` date, no time zone. */
    go_live_on: string
    /** The wave's markets in tab order (PL-2.4). */
    markets: WaveMarket[]
    /** The token an edit that carries `markets` must send back as `markets_version` (409 `wave.markets_changed` when stale). */
    markets_version: string
    status: WaveStatus
    /** PL-1.2 (P5): true while a card of the linked campaign sits in a working column. */
    link_locked?: boolean
    /** PL-1.3: the six strategy steps as a bar. Optional so older fixtures still type. */
    progress?: WaveProgress
    /** PL-3.3: the wave this one was copied from (reference only), or null; a deleted source reads as null. */
    created_from?: { id: string; name: string } | null
    created_at: string
    updated_at: string
  }
  relationships: {
    brand: WaveBrandRelationship
    /** Null when the wave has no campaign link. */
    campaign: WaveCampaignRelationship | null
    created_by: WaveCreatedByRelationship
  }
}

export interface WaveListResponse {
  data: WaveResource[]
  meta: { total: number; page: number; per_page: number; last_page: number }
}

/** What an edit that asked for persona codes to follow a short-code change did (counts only). */
export interface PersonaCodesResult {
  renamed: number
  /** Left because the new code was already used in the market. */
  skipped: number
  /** Left because the code is not the standard one (typed by hand). */
  kept_custom: number
}

export interface WaveEnvelope {
  data: WaveResource
  /** Present only on an edit that carried `rename_persona_codes` for a market whose short code changed. */
  meta?: { persona_codes?: PersonaCodesResult }
}

export interface WaveListParams {
  page?: number
  per_page?: number
}

export interface CreateWavePayload {
  name: string
  go_live_on: string
  markets: WaveMarketInput[]
  /** Absent or null = no link. Never together with `new_campaign`. */
  campaign_id?: string | null
  /** PL-1.2 (P3): create a for-a-wave campaign with the wave, in one step. Create only. */
  new_campaign?: { name: string }
  /** PL-3.3 (strategy on only): start from an earlier wave of this brand. `concepts` also copies the concepts and their pictures. */
  copy_from?: { wave: string; concepts: boolean }
}

/** `GET …/waves/{wave}/strategy/copy-preview`: what a copy of this wave would bring, counted by market code. */
export interface WaveCopyPreview {
  wave: { id: string; name: string }
  usps: number
  markets: { code: string; personas: number; cells: number; concepts: number; images: number }[]
  /** Never copied: creators, scripts, versions, decisions, notes, completion marks. */
  not_copied: string[]
}

export type WaveCopyState = 'queued' | 'running' | 'done' | 'partial'

/** `GET …/waves/{wave}/strategy/copy` (null when the wave was copied without concepts, or not copied). */
export interface WaveCopyProgress {
  state: WaveCopyState
  images_total: number
  images_done: number
  images_failed: number
}

/** A partial body. `campaign_id` sets, changes or (null) removes the link while it is not locked. */
export type UpdateWavePayload = Partial<CreateWavePayload> & {
  /** Required whenever `markets` is sent. */
  markets_version?: string
  /** PL-2.5: the count the person confirmed when removed markets carry notes (422 `wave.market_has_notes` otherwise). */
  confirm_notes_deleted?: number
  /** PL-3.2a: the count the person confirmed when removed markets carry archived scripts (422 `wave.market_has_scripts` otherwise). */
  confirm_scripts_deleted?: number
}

/** One row of `GET brands/{brand}/waves/campaign-options`. Cancelled campaigns are never offered. */
export interface WaveCampaignOption {
  id: string
  type: 'campaign_options'
  attributes: { name: string; status: CampaignStatus }
}

export interface WaveCampaignOptionsResponse {
  data: WaveCampaignOption[]
}

/** One row of `GET campaigns/{campaign}/wave-options` (PL-1.2): this brand's waves with no campaign. */
export interface CampaignWaveOption {
  id: string
  type: 'wave_options'
  attributes: { name: string; go_live_on: string }
}

export interface CampaignWaveOptionsResponse {
  data: CampaignWaveOption[]
}

/** PL-1.3 — one of the six segments of the Brand page and wave page bar. */
export type WaveProgressSegment = 'done' | 'in_progress' | 'empty'

export interface WaveProgress {
  /** Always six entries, in strategy order. */
  segments: WaveProgressSegment[]
  /** `step`: `step_name` is the first strategy step that is not done. */
  label_kind: 'step' | 'complete' | 'not_started'
  step_name: string | null
}

/** PL-1.3 — the three streams of a wave's tracker. */
export type WaveStream = 'ugc_video' | 'statics' | 'stills'

export type WaveStepStatus = 'not_started' | 'in_progress' | 'done'

/** The word a step shows, derived on the server from the due date and "today" (the requester's day). */
export type WaveStepDisplayStatus = 'up_next' | 'in_progress' | 'due_today' | 'delayed' | 'done'

export type WaveStreamStatus = 'on_track' | 'delayed' | 'complete'

export interface WaveStepOwner {
  id: string
  name: string
}

export interface WaveStepResource {
  id: string
  type: 'wave_steps'
  attributes: {
    stream: WaveStream
    /** Null for a custom step; set for the 24 defaults. */
    key: string | null
    is_strategy: boolean
    name: string
    position: number
    status: WaveStepStatus
    status_source: 'system' | 'manual'
    display_status: WaveStepDisplayStatus
    days_overdue: number
    /** Plain `Y-m-d` dates. */
    starts_on: string | null
    due_on: string | null
    completed_on: string | null
    owner: WaveStepOwner | null
    owner_client: boolean
    /** True when the owner is no longer an active member. */
    owner_is_former: boolean
    /** PL-2.5: only on the four strategy rows and only while strategy is ON; absent otherwise. */
    strategy?: WaveStepStrategy
  }
}

/** The real state of a strategy step (never stored; the stored row is `status`). */
export interface WaveStepStrategy {
  state: WaveStepStatus
  markets_done: number
  markets_total: number
  /** Set by hand beyond the real state: the warning line is live. */
  hand_set_beyond: boolean
}

export interface WaveStreamSummary {
  stream: WaveStream
  colour: string
  status: WaveStreamStatus
  days_delayed: number
  done: number
  total: number
  next_step: { id: string; name: string; due_on: string | null } | null
  final_delivery: string | null
  owners: WaveStepOwner[]
  has_client: boolean
}

export interface WaveTrackerResource {
  id: string
  type: 'wave_trackers'
  attributes: {
    /** The requester's date, `Y-m-d`. */
    today: string
    streams: WaveStreamSummary[]
    /** Streams with no steps (removed): the Add stream menu lists these. */
    absent_streams: WaveStream[]
    steps: WaveStepResource[]
    health: { status: 'on_track' | 'at_risk'; delayed_streams: number }
    progress: WaveProgress
  }
}

export interface WaveTrackerEnvelope {
  data: WaveTrackerResource
}

export interface WaveStepEnvelope {
  data: WaveStepResource
}

export interface WaveStepCreatePayload {
  stream: WaveStream
  name: string
  owner?: string | null
  owner_client?: boolean
  starts_on?: string | null
  due_on?: string | null
}

/** A partial body. `name` and `stream` are admin and manager only (a staff request that includes one is 403). */
/** `confirm_incomplete`: a status beyond the real state of a strategy step is refused 409 `step.incomplete` without it. */
export type WaveStepUpdatePayload = Partial<WaveStepCreatePayload> & {
  status?: WaveStepStatus
  confirm_incomplete?: boolean
}
