/**
 * PL-9.1, PL-9.2 — typed wrapper for the AI draft endpoints of a wave. Behind `ai_enabled` (404 while off): nothing here is called while
 * `features.ai` is off. Asking answers at once with a run; the run is read again until it ends, then the drafts are read.
 */
import type {
  AiAskBody,
  AiAskEnvelope,
  AiDraftContent,
  AiDraftEnvelope,
  AiDraftListEnvelope,
  AiDraftPageEnvelope,
  AiKind,
  AiRunEnvelope,
  AiStatusEnvelope,
  AiUsageEnvelope,
} from '@catalyst/api-client'

import { http } from '@/core/api'
import type { WaveScope } from './strategy.api'

function base(s: WaveScope): string {
  return `/agencies/${s.agencyId}/brands/${s.brandId}/waves/${s.waveId}/ai`
}

/** The place of a NEW script: the creator's place in the wave (its ULID). */
export function newScriptPlace(creator: string): string {
  return `creators/${creator}/script`
}
/** The place of a script's empty parts. */
export function scriptPlace(script: string): string {
  return `scripts/${script}`
}
/** The place of a script's texts in one language. */
export function translationPlace(script: string, language: string): string {
  return `scripts/${script}/languages/${language}`
}

/**
 * The section a draft is for. The wave's USPs have no place; the matrix and the concepts have a market (its ULID); a script and a
 * translation have one of the three places above.
 */
function section(kind: AiKind, place: string | null): string {
  if (kind === 'usps') return 'usps'
  return kind === 'matrix' || kind === 'concepts' ? `${kind}/${place ?? ''}` : (place ?? '')
}

export const aiApi = {
  /** The agency's month in money: its admins only, on Settings. */
  usage(agencyId: string): Promise<AiUsageEnvelope> {
    return http.get<AiUsageEnvelope>(`/agencies/${agencyId}/ai/usage`)
  },
  status(s: WaveScope): Promise<AiStatusEnvelope> {
    return http.get<AiStatusEnvelope>(base(s))
  },
  page(s: WaveScope, kind: AiKind, place: string | null): Promise<AiDraftPageEnvelope> {
    return http.get<AiDraftPageEnvelope>(`${base(s)}/${section(kind, place)}`)
  },
  ask(s: WaveScope, kind: AiKind, place: string | null, body: AiAskBody): Promise<AiAskEnvelope> {
    return http.post<AiAskEnvelope>(`${base(s)}/${section(kind, place)}`, body)
  },
  run(s: WaveScope, id: string): Promise<AiRunEnvelope> {
    return http.get<AiRunEnvelope>(`${base(s)}/runs/${id}`)
  },
  edit(s: WaveScope, id: string, body: AiDraftContent): Promise<AiDraftEnvelope> {
    return http.patch<AiDraftEnvelope>(`${base(s)}/drafts/${id}`, body)
  },
  /** All of them or none. */
  accept(s: WaveScope, ids: string[]): Promise<AiDraftListEnvelope> {
    return http.post<AiDraftListEnvelope>(`${base(s)}/drafts/accept`, { drafts: ids })
  },
  throwAway(s: WaveScope, ids: string[]): Promise<AiDraftListEnvelope> {
    return http.post<AiDraftListEnvelope>(`${base(s)}/drafts/throw-away`, { drafts: ids })
  },
}
