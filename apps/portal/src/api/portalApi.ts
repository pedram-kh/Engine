/**
 * The portal's whole API surface (PL-4.1): four calls under `/api/v1/portal`. Same origin as the page, so the session cookie is a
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
