import {
  ClientViewError,
  type ClientViewApi,
  type CvConcepts,
  type CvCreator,
  type CvHeader,
  type CvImageSpec,
  type CvLoadedImage,
  type CvMatrix,
  type CvPersona,
  type CvScript,
  type CvUsps,
} from '@catalyst/client-view'

/**
 * The portal's whole API surface (PL-4.1 sign-in, PL-4.2 reading): calls under `/api/v1/portal`. Same origin as the page, so the session cookie is a
 * host-only cookie of the portal's own host. Plain `fetch`: no third-party script, no shared HTTP client with the agency apps.
 */

const BASE = (import.meta.env.VITE_API_BASE_URL ?? '/api/v1').replace(/\/$/, '')

export interface PortalPerson {
  id: string
  name: string
  email: string
  brandName: string
  /** The portal key of the person's own brand (the address they signed in on). */
  portalKey: string
}

export class PortalHttpError extends Error {
  constructor(readonly status: number) {
    super(`portal request failed with ${status}`)
  }
}

/** One wave shared with the person (PL-4.2): its name, when it was last shared, and the markets that have something shared. */
export interface PortalWaveCard {
  id: string
  name: string
  sharedAt: string | null
  markets: { id: string; code: string; name: string }[]
}

let csrfReady = false

function xsrfToken(): string {
  const match = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))
  return match === undefined ? '' : decodeURIComponent(match.slice('XSRF-TOKEN='.length))
}

async function ensureCsrf(): Promise<void> {
  if (csrfReady && xsrfToken() !== '') return
  const res = await fetch(`${BASE}/portal/csrf-cookie`, {
    credentials: 'include',
    headers: { Accept: 'application/json' },
  })
  if (!res.ok) throw new PortalHttpError(res.status)
  csrfReady = true
}

async function send(method: 'GET' | 'POST', path: string, body?: unknown): Promise<Response> {
  if (method === 'POST') await ensureCsrf()
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }
  if (body !== undefined) headers['Content-Type'] = 'application/json'
  if (method === 'POST') headers['X-XSRF-TOKEN'] = xsrfToken()
  const res = await fetch(`${BASE}/portal/${path}`, {
    method,
    credentials: 'include',
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
  })
  if (res.status === 419) csrfReady = false
  return res
}

function toPerson(json: unknown): PortalPerson {
  const a = (json as { data: { id: string; attributes: Record<string, string> } }).data
  return {
    id: a.id,
    name: a.attributes['name'] ?? '',
    email: a.attributes['email'] ?? '',
    brandName: a.attributes['brand_name'] ?? '',
    portalKey: a.attributes['portal_key'] ?? '',
  }
}

export const portalApi = {
  /** Always resolves for 202 (the answer is the same for every address). Throws {@link PortalHttpError} for 429 and others. */
  async requestCode(key: string, email: string): Promise<void> {
    const res = await send('POST', 'code/request', { key, email })
    if (res.status !== 202) throw new PortalHttpError(res.status)
  },

  /** Resolves with the person; throws {@link PortalHttpError} (422 for every wrong, old, dead or unknown case). */
  async verifyCode(key: string, email: string, code: string): Promise<PortalPerson> {
    const res = await send('POST', 'code/verify', { key, email, code })
    if (!res.ok) throw new PortalHttpError(res.status)
    return toPerson(await res.json())
  },

  /** The signed-in person, or null on 401. */
  async me(): Promise<PortalPerson | null> {
    const res = await send('GET', 'me')
    if (res.status === 401) return null
    if (!res.ok) throw new PortalHttpError(res.status)
    return toPerson(await res.json())
  },

  async signOut(): Promise<void> {
    const res = await send('POST', 'sign-out')
    if (!res.ok && res.status !== 401) throw new PortalHttpError(res.status)
  },
}

const enc = encodeURIComponent

/** The wave pages' reads, as the shared views' api. Every failure is the views' own error carrying the HTTP status (404 = not shared). */
export function portalViewApi(wave: string): ClientViewApi {
  const root = `waves/${enc(wave)}`
  const readBody = async <T>(path: string): Promise<T> => {
    let res: Response
    try {
      res = await send('GET', `${root}${path}`)
    } catch {
      throw new ClientViewError(0)
    }
    if (!res.ok) throw new ClientViewError(res.status)
    return (await res.json()) as T
  }
  /** Every answer is `{ data: ... }`; the view wants what is inside. */
  const read = async <T>(path: string): Promise<T> => (await readBody<{ data: T }>(path)).data
  const imagePath = (spec: CvImageSpec): string => {
    const size = (spec as { thumbnail?: boolean }).thumbnail === true ? 'thumbnail' : 'file'
    const m = `/markets/${enc(spec.market)}`
    if (spec.kind === 'concept')
      return `${m}/concepts/${enc(spec.concept)}/images/${enc(spec.image)}/${size}`
    if (spec.kind === 'script')
      return `${m}/creators/${enc(spec.creator)}/scripts/${enc(spec.script)}/images/${enc(spec.image)}/${size}`
    return `${m}/creators/${enc(spec.creator)}/photo`
  }
  return {
    header: () => read<CvHeader>(''),
    usps: () => read<CvUsps>('/usps'),
    personas: (m) => read<CvPersona[]>(`/markets/${enc(m)}/personas`),
    matrix: (m) => read<CvMatrix>(`/markets/${enc(m)}/matrix`),
    // The concepts answer is the one with a `meta` next to `data`, and the view takes both.
    concepts: (m) => readBody<CvConcepts>(`/markets/${enc(m)}/concepts`),
    creators: (m) => read<CvCreator[]>(`/markets/${enc(m)}/creators`),
    script: (m, c, sc) =>
      read<CvScript>(`/markets/${enc(m)}/creators/${enc(c)}/scripts/${enc(sc)}`),
    async image(spec): Promise<CvLoadedImage> {
      let res: Response
      try {
        res = await send('GET', `${root}${imagePath(spec)}`)
      } catch {
        throw new ClientViewError(0)
      }
      if (!res.ok) throw new ClientViewError(res.status)
      const src = URL.createObjectURL(await res.blob())
      return { src, release: () => URL.revokeObjectURL(src) }
    },
  }
}

/** The waves shared with the signed-in person, newest first. */
export async function loadWaves(): Promise<PortalWaveCard[]> {
  const res = await send('GET', 'waves')
  if (res.status === 401) throw new PortalHttpError(401)
  if (!res.ok) throw new PortalHttpError(res.status)
  const rows = ((await res.json()) as { data: Record<string, unknown>[] }).data
  return rows.map((r) => ({
    id: String(r['id']),
    name: String(r['name'] ?? ''),
    sharedAt: typeof r['shared_at'] === 'string' ? r['shared_at'] : null,
    markets: ((r['markets'] as Record<string, string>[] | undefined) ?? []).map((m) => ({
      id: String(m['id']),
      code: String(m['code'] ?? ''),
      name: String(m['name'] ?? ''),
    })),
  }))
}
