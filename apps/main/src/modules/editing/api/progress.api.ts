/**
 * PL-8X — the whole picture of one wave: `GET agencies/{a}/brands/{b}/waves/{w}/progress`. Behind `editing_enabled` (404 `not_found`
 * while off). The server decides every state, count, round and line (`WaveProgressPicture`); the page only draws them.
 */

import type { AdsClientApproved } from '@catalyst/api-client'

import { http } from '@/core/api'

export type ProgressStepKey =
  | 'strategy'
  | 'scripts'
  | 'filming'
  | 'footage'
  | 'editing'
  | 'agency_review'
  | 'client_review'
  | 'approved'

export interface ProgressStep {
  key: ProgressStepKey
  state: 'not_started' | 'in_progress' | 'done'
  /** The one amber step: the earliest that is not done. */
  current: boolean
  /** Strategy counts its parts; every other step the creators who are through it, of the creators in the wave (R.X.15). */
  done: number
  total: number
  /** The creators who are at this step, by reason. `names` only while one or two are held here (`null`: the name is gone). */
  held: Array<{ code: string; n: number; names: Array<string | null> }>
  lines: Array<{ code: string; n: number }>
}

/** Whose turn it is in an open round. */
export type ProgressWaiting = 'send_to_editor' | 'agency_reviews' | 'send_again' | 'editor_works'

export interface ProgressEvent {
  code: string
  at: string | null
  n: number | null
  approved: number | null
  sending: number | null
}

/** One creator's (agency round) or one batch's (client round) story inside a round. */
export interface ProgressPart {
  /** `null`: the creator's name is gone. */
  creators: Array<string | null>
  batch: string | null
  state: 'open' | 'closed'
  waiting: ProgressWaiting | null
  events: ProgressEvent[]
  todo: ProgressWaiting[]
}

export interface ProgressRound {
  loop: 'agency' | 'client'
  number: number
  state: 'open' | 'closed'
  waiting: ProgressWaiting | null
  opened_at: string
  parts: ProgressPart[]
}

export interface ProgressTarget {
  page:
    | 'batch'
    | 'review'
    | 'deliverables'
    | 'brand'
    | 'editing'
    | 'creators'
    | 'scripts'
    | 'strategy'
  id: string | null
  market: string | null
}

export interface ProgressItem {
  code: string
  /** The step this work belongs to; the bar leads with the amber step's (R.X.17). */
  step: ProgressStepKey | null
  n: number
  creator: string | null
  batch: string | null
  /** May this reader do it (an admin's or a manager's work is shown to staff, and said so). */
  allowed: boolean
  target: ProgressTarget | null
}

export interface WaveProgressPicture {
  wave: { id: string; name: string }
  brand: { id: string; name: string }
  steps: ProgressStep[]
  rounds: ProgressRound[]
  next: { main: ProgressItem; also: ProgressItem[] }
  /** Staging walk C15: only with client ad review on; null until the client approved every ad. */
  client_approved?: AdsClientApproved | null
}

export const progressApi = {
  async show(agencyId: string, brandId: string, waveId: string): Promise<WaveProgressPicture> {
    const r = await http.get<{ data: WaveProgressPicture }>(
      `/agencies/${agencyId}/brands/${brandId}/waves/${waveId}/progress`,
    )
    return r.data
  },
}
