/**
 * PL-9.1 — typed wrapper for the AI draft endpoints of a wave. Behind `ai_enabled` (404 while off): nothing here is called while
 * `features.ai` is off. Asking answers at once with a run; the run is read again until it ends, then the drafts are read.
 */
import type {
  AiAskEnvelope,
  AiDraftContent,
  AiDraftEnvelope,
  AiDraftListEnvelope,
  AiDraftPageEnvelope,
  AiKind,
  AiRunEnvelope,
  AiStatusEnvelope,
} from '@catalyst/api-client'

import { http } from '@/core/api'
import type { WaveScope } from './strategy.api'

function base(s: WaveScope): string {
  return `/agencies/${s.agencyId}/brands/${s.brandId}/waves/${s.waveId}/ai`
}

/** The section a draft is for: the wave's USPs, or the matrix of one market (its ULID). */
function section(kind: AiKind, market: string | null): string {
  return kind === 'usps' ? 'usps' : `matrix/${market ?? ''}`
}

export const aiApi = {
  status(s: WaveScope): Promise<AiStatusEnvelope> {
    return http.get<AiStatusEnvelope>(base(s))
  },
  page(s: WaveScope, kind: AiKind, market: string | null): Promise<AiDraftPageEnvelope> {
    return http.get<AiDraftPageEnvelope>(`${base(s)}/${section(kind, market)}`)
  },
  /** `file` is the ULID of one PDF among the brand's files; only a USP draft takes one. */
  ask(
    s: WaveScope,
    kind: AiKind,
    market: string | null,
    file: string | null,
  ): Promise<AiAskEnvelope> {
    return http.post<AiAskEnvelope>(
      `${base(s)}/${section(kind, market)}`,
      file === null ? {} : { file },
    )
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
