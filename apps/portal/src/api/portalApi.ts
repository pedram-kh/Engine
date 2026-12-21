import {
  ClientViewError,
  ClientViewWriteError,
  type AnswerResult,
  type AnswerTarget,
  type ClientViewActions,
  type ClientViewApi,
  type CommentAnchor,
  type CvSectioned,
  type CvThreads,
  type ThreadResult,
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

import { setAdReview, setOnboarding } from '@/stores/session'

/**
 * The portal's whole API surface (PL-4.1 sign-in, PL-4.2 reading): calls under `/api/v1/portal`. Plain `fetch`: no third-party script, no shared HTTP
 * client with the agency apps. PL-8 Part P: `VITE_API_BASE_URL` unset → the relative `/api/v1` on the page's own origin (local, CI); set to the API's
 * full address → the calls go there with the portal's cookies (their domain is the API's `PORTAL_COOKIE_DOMAIN`).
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

/**
 * PL-8 Part P: the portal's own anti-forgery cookie. The API writes it (never `XSRF-TOKEN`, which belongs to the agency and admin apps)
 * on the portal's cookie domain, so this page can read it even when the API lives on another host.
 */
export const XSRF_COOKIE = 'PORTAL-XSRF-TOKEN'

function xsrfToken(): string {
  const match = document.cookie.split('; ').find((c) => c.startsWith(`${XSRF_COOKIE}=`))
  return match === undefined ? '' : decodeURIComponent(match.slice(XSRF_COOKIE.length + 1))
}

/** A fresh token before every write (as the agency and admin apps do): never a remembered one. The address is a portal path. */
async function freshCsrf(): Promise<void> {
  const res = await fetch(`${BASE}/portal/csrf-cookie`, {
    credentials: 'include',
    headers: { Accept: 'application/json' },
  })
  if (!res.ok) throw new PortalHttpError(res.status)
}

async function once(method: 'GET' | 'POST', path: string, body?: unknown): Promise<Response> {
  if (method === 'POST') await freshCsrf()
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }
  if (body !== undefined) headers['Content-Type'] = 'application/json'
  if (method === 'POST') headers['X-XSRF-TOKEN'] = xsrfToken()
  return fetch(`${BASE}/portal/${path}`, {
    method,
    credentials: 'include',
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
  })
}

/** One request; a write refused with 419 (the token went stale) is sent once more with a fresh token, and never a third time. */
export async function send(
  method: 'GET' | 'POST',
  path: string,
  body?: unknown,
): Promise<Response> {
  const res = await once(method, path, body)
  if (method === 'POST' && res.status === 419) return once(method, path, body)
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
    usps: () => readBody<CvSectioned<CvUsps>>('/usps'),
    personas: (m) => readBody<CvSectioned<CvPersona[]>>(`/markets/${enc(m)}/personas`),
    matrix: (m) => readBody<CvSectioned<CvMatrix>>(`/markets/${enc(m)}/matrix`),
    // The concepts answer is the one with a `meta` next to `data`, and the view takes both.
    concepts: (m) => readBody<CvConcepts>(`/markets/${enc(m)}/concepts`),
    creators: (m) => read<CvCreator[]>(`/markets/${enc(m)}/creators`),
    script: (m, c, sc) =>
      read<CvScript>(`/markets/${enc(m)}/creators/${enc(c)}/scripts/${enc(sc)}`),
    actions: portalActions(wave),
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

/** What a refused write says: the HTTP status and the server's own code (and the newest copy for "a newer version was sent"). */
async function writeError(res: Response): Promise<ClientViewWriteError> {
  let code: string | null = null
  let latest: number | null = null
  try {
    const e = (
      (await res.json()) as { errors?: Array<{ code?: string; meta?: { latest?: number } }> }
    ).errors?.[0]
    code = typeof e?.code === 'string' ? e.code : null
    latest = typeof e?.meta?.latest === 'number' ? e.meta.latest : null
  } catch {
    // no body: the status is all there is
  }
  return new ClientViewWriteError(res.status, code, latest)
}

/** The client's writes (PL-5.1): POST only, each with the request id of the user's one intent, so a retry never writes twice. */
function portalActions(wave: string): ClientViewActions {
  const root = `waves/${enc(wave)}`
  const post = async <T>(path: string, body: unknown): Promise<T> => {
    let res: Response
    try {
      res = await send('POST', `${root}${path}`, body)
    } catch {
      throw new ClientViewWriteError(0)
    }
    if (!res.ok) throw await writeError(res)
    return ((await res.json()) as { data: T }).data
  }
  const anchorQuery = (a: CommentAnchor): Record<string, string> => {
    const q: Record<string, string> = { kind: a.kind }
    if (a.kind === 'section') {
      q['section'] = a.section
      if (a.market !== null) q['market'] = a.market
      return q
    }
    // A `host` anchor belongs to a host's own thread (the editing job's questions in the main app, PL-7.1 walk fix A4); the portal
    // never makes one, and its API has no such kind, so the kind alone goes and the server refuses it.
    if (a.kind === 'host') return q
    q['market'] = a.market
    if ('concept' in a && a.concept !== undefined) q['concept'] = a.concept
    if ('creator' in a && a.creator !== undefined) q['creator'] = a.creator
    if ('script' in a && a.script !== undefined) q['script'] = a.script
    if (a.kind === 'script_line') {
      q['block_kind'] = a.blockKind
      q['block_ref'] = a.blockRef
    }
    if (a.kind === 'picture') {
      q['picture_kind'] = a.pictureKind
      q['picture_ref'] = a.pictureRef
    }
    return q
  }
  const answerPath = (t: AnswerTarget): string => {
    if (t.kind === 'concept') return `/markets/${enc(t.market)}/concepts/${enc(t.concept)}/answer`
    if (t.kind === 'creator') return `/markets/${enc(t.market)}/creators/${enc(t.creator)}/answer`
    if (t.kind === 'script')
      return `/markets/${enc(t.market)}/creators/${enc(t.creator)}/scripts/${enc(t.script)}/answer`
    return t.section === 'usps'
      ? '/usps/answer'
      : `/markets/${enc(t.market ?? '')}/${t.section}/answer`
  }
  return {
    answer(target, body): Promise<AnswerResult> {
      const out: Record<string, unknown> = { status: body.status, request_id: body.requestId }
      if (body.reason !== undefined) out['reason'] = body.reason
      if (target.kind === 'concept' && body.copy !== undefined) out['copy'] = body.copy
      if (target.kind === 'script' && body.copy !== undefined) out['version'] = body.copy
      return post<AnswerResult>(answerPath(target), out)
    },
    async threads(anchor): Promise<CvThreads> {
      let res: Response
      try {
        res = await send(
          'GET',
          `${root}/comments?${new URLSearchParams(anchorQuery(anchor)).toString()}`,
        )
      } catch {
        throw new ClientViewWriteError(0)
      }
      if (!res.ok) throw await writeError(res)
      return ((await res.json()) as { data: CvThreads }).data
    },
    post: (anchor, body, requestId): Promise<ThreadResult> =>
      post<ThreadResult>('/comments', { ...anchorQuery(anchor), body, request_id: requestId }),
    reply: (comment, body, requestId): Promise<ThreadResult> =>
      post<ThreadResult>(`/comments/${enc(comment)}/replies`, { body, request_id: requestId }),
    edit: (comment, body, requestId): Promise<ThreadResult> =>
      post<ThreadResult>(`/comments/${enc(comment)}/edit`, { body, request_id: requestId }),
    async remove(comment): Promise<void> {
      await post<unknown>(`/comments/${enc(comment)}/delete`, {})
    },
    resolve: (comment): Promise<ThreadResult> =>
      post<ThreadResult>(`/comments/${enc(comment)}/resolve`, {}),
    reopen: (comment): Promise<ThreadResult> =>
      post<ThreadResult>(`/comments/${enc(comment)}/reopen`, {}),
  }
}

/** PL-8 R.5.2: the words of a features header, trimmed and lower-case; none for a missing header. */
export function featureWords(header: string | null): string[] {
  if (header === null) return []
  return header
    .split(',')
    .map((w) => w.trim().toLowerCase())
    .filter((w) => w !== '')
}

/** The waves shared with the signed-in person, newest first. */
export async function loadWaves(): Promise<PortalWaveCard[]> {
  const res = await send('GET', 'waves')
  if (res.status === 401) throw new PortalHttpError(401)
  if (!res.ok) throw new PortalHttpError(res.status)
  // PL-6X.2: the server names the onboarding features in a header of this read, only when they are on (no extra request is made to find out).
  // PL-8 R.5.2: read as a comma list (the server still sends exactly 'onboarding', so an older build keeps working); ad review has its own
  // header, so it can never hide onboarding in an older build.
  setOnboarding(featureWords(res.headers.get('X-Portal-Features')).includes('onboarding'))
  setAdReview(res.headers.get('X-Portal-Ads') === 'review')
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

// ---------------------------------------------------------------------------------------------------------------------------------------
// PL-6X.2: Home's "what needs you" read and the Team page. Only called when the brand's onboarding features are known to be on (see the session
// store), except Team and Files pages, which a person opens by address: a 404 there is "not available".

export interface HomeRequest {
  id: string
  title: string
  requested_at: string
}
export interface HomeWave extends Record<string, unknown> {
  id: string
  name: string
  awaiting: number
}
export interface PortalHome {
  questionnaire: {
    state: 'unsent' | 'open' | 'submitted'
    answered: number
    total: number
    submitted_at: string | null
  }
  waves: HomeWave[]
  awaiting_total: number
  requests: HomeRequest[]
  /** Staging walk C1: the questions with an agency reply this person has not opened, newest first; the agency's name, never a person's. */
  replies?: { from: string; questions: { question: string; replied_at: string }[] }
  kickoff_url: string | null
}
export interface TeamPerson {
  id: string
  name: string
  email: string
  status: 'invited' | 'active'
  you: boolean
  added_by_client: boolean
}
export interface PortalTeam {
  people: TeamPerson[]
  max_people: number
}

/** A refused or failed call of Home, Team or Files: the HTTP status and the server's own code. */
export class OnboardingHttpError extends Error {
  constructor(
    readonly status: number,
    readonly code: string | null = null,
  ) {
    super(`portal request failed with ${status}`)
  }
}

export async function failureOf(res: Response): Promise<OnboardingHttpError> {
  let code: string | null = null
  try {
    const e = ((await res.json()) as { errors?: Array<{ code?: string }> }).errors?.[0]
    code = typeof e?.code === 'string' ? e.code : null
  } catch {
    // no body: the status is all there is
  }
  return new OnboardingHttpError(res.status, code)
}

async function readData<T>(path: string): Promise<T> {
  let res: Response
  try {
    res = await send('GET', path)
  } catch {
    throw new OnboardingHttpError(0)
  }
  if (!res.ok) throw await failureOf(res)
  return ((await res.json()) as { data: T }).data
}

export const homeApi = {
  load: (): Promise<PortalHome> => readData<PortalHome>('home'),
}

export const teamApi = {
  load: (): Promise<PortalTeam> => readData<PortalTeam>('team'),
  async invite(name: string, email: string): Promise<PortalTeam['people']> {
    let res: Response
    try {
      res = await send('POST', 'team/invitations', { name, email })
    } catch {
      throw new OnboardingHttpError(0)
    }
    if (!res.ok) throw await failureOf(res)
    return ((await res.json()) as { data: { team: PortalTeam['people'] } }).data.team
  },
}
