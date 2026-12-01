/**
 * PL-4.2 — the agency side of sharing a wave with the brand's people, and the preview of what they see.
 *
 * Endpoint prefix: /api/v1/agencies/{agency}/brands/{brand}/waves/{wave}/client-sharing (+ `client-notify`, `client-preview`).
 * Behind `portal_enabled` AND the three flags before it (404 `not_found` otherwise). Reading and the preview: any agency role.
 * Changing what is shared and "Notify client": admin and manager.
 */
import type {
  ClientViewApi,
  CvConcepts,
  CvCreator,
  CvHeader,
  CvImageSpec,
  CvLoadedImage,
  CvMatrix,
  CvPersona,
  CvScript,
  CvSectioned,
  CvUsps,
} from '@catalyst/client-view'
import { ClientViewError } from '@catalyst/client-view'
import { ApiError } from '@catalyst/api-client'

import { http } from '@/core/api'
import type { WaveScope } from './strategy.api'

export type MarketSection = 'personas' | 'matrix' | 'concepts' | 'creators' | 'scripts'
export const MARKET_SECTIONS: readonly MarketSection[] = [
  'personas',
  'matrix',
  'concepts',
  'creators',
  'scripts',
]

export interface ShareSeen {
  person: string | null
  name: string | null
  first_seen_at: string
  last_seen_at: string
  views: number
}

export interface ShareMarket {
  id: string
  code: string
  name: string
  sections: Record<MarketSection, boolean>
  seen: Record<MarketSection, ShareSeen[]>
  creators: { id: string; slot_code: string; put_forward: boolean }[]
  concepts: { id: string; number: number; put_forward: boolean }[]
}

export interface ShareState {
  wave: { id: string }
  usps: boolean
  usps_seen: ShareSeen[]
  markets: ShareMarket[]
}

export interface NotifyResult {
  recipients: number
  sent_at: string
}

function base(s: WaveScope): string {
  return `/agencies/${s.agencyId}/brands/${s.brandId}/waves/${s.waveId}`
}

export const clientShareApi = {
  state(s: WaveScope): Promise<{ data: ShareState }> {
    return http.get<{ data: ShareState }>(`${base(s)}/client-sharing`)
  },
  /** `market` is null for USPs only (shared per wave); every other section is shared per market. */
  setSection(
    s: WaveScope,
    section: 'usps' | MarketSection,
    market: string | null,
    shared: boolean,
  ): Promise<{ data: ShareState }> {
    return http.put<{ data: ShareState }>(`${base(s)}/client-sharing/sections`, {
      section,
      market,
      shared,
    })
  },
  putCreator(s: WaveScope, slot: string, putForward: boolean): Promise<{ data: ShareState }> {
    return http.put<{ data: ShareState }>(`${base(s)}/client-sharing/creators/${slot}`, {
      put_forward: putForward,
    })
  },
  putConcept(s: WaveScope, concept: string, putForward: boolean): Promise<{ data: ShareState }> {
    return http.put<{ data: ShareState }>(`${base(s)}/client-sharing/concepts/${concept}`, {
      put_forward: putForward,
    })
  },
  notify(s: WaveScope): Promise<{ data: NotifyResult }> {
    return http.post<{ data: NotifyResult }>(`${base(s)}/client-notify`)
  },
}

/** The preview as a {@link ClientViewApi}: the same builder the portal reads, behind the agency session. It records nothing. */
export function previewApi(s: WaveScope): ClientViewApi {
  const root = `${base(s)}/client-preview`
  const readBody = async <T>(path: string): Promise<T> => {
    try {
      return await http.get<T>(`${root}${path}`)
    } catch (e) {
      throw new ClientViewError(e instanceof ApiError ? e.status : 0)
    }
  }
  /** Every answer is `{ data: ... }`; the view wants what is inside. */
  const read = async <T>(path: string): Promise<T> => (await readBody<{ data: T }>(path)).data
  const imagePath = (spec: CvImageSpec): string => {
    const size = (spec as { thumbnail?: boolean }).thumbnail === true ? 'thumbnail' : 'file'
    if (spec.kind === 'concept')
      return `/markets/${spec.market}/concepts/${spec.concept}/images/${spec.image}/${size}`
    if (spec.kind === 'script')
      return `/markets/${spec.market}/creators/${spec.creator}/scripts/${spec.script}/images/${spec.image}/${size}`
    return `/markets/${spec.market}/creators/${spec.creator}/photo`
  }
  return {
    header: () => read<CvHeader>('/'),
    usps: () => readBody<CvSectioned<CvUsps>>('/usps'),
    personas: (m) => readBody<CvSectioned<CvPersona[]>>(`/markets/${m}/personas`),
    matrix: (m) => readBody<CvSectioned<CvMatrix>>(`/markets/${m}/matrix`),
    // The concepts answer is the one with a `meta` next to `data`, and the view takes both.
    concepts: (m) => readBody<CvConcepts>(`/markets/${m}/concepts`),
    creators: (m) => read<CvCreator[]>(`/markets/${m}/creators`),
    script: (m, c, sc) => read<CvScript>(`/markets/${m}/creators/${c}/scripts/${sc}`),
    async image(spec): Promise<CvLoadedImage> {
      try {
        const blob = await http.get<Blob>(`${root}${imagePath(spec)}`, {
          responseType: 'blob',
          headers: { Accept: 'image/*' },
        })
        const src = URL.createObjectURL(blob)
        return { src, release: () => URL.revokeObjectURL(src) }
      } catch (e) {
        throw new ClientViewError(e instanceof ApiError ? e.status : 0)
      }
    },
  }
}
