import { readFileSync } from 'node:fs'

import type { APIRequestContext } from '@playwright/test'
import { request as pwRequest } from '@playwright/test'

import { API, mailsTo, readCode, setFlags, signInThroughPage } from '../fixtures/stack'

export { mailsTo, readCode, setFlags, signInThroughPage }

/**
 * Helpers for the PL-5.1 checks. The data is `Pl42WalkSeeder`'s (ids read from the file the global setup wrote). The agency side signs
 * in through the real login route on the API host (cookie jar of 127.0.0.1) and can hand its session to a browser context, so the agency
 * pages open already signed in. Nothing here prints a code or a token.
 */
export const PASSWORD = 'password-12chars'
export const ADMIN = 'admin@pl32-walk.local'
export const STAFF = 'staff@pl32-walk.local'
export const ANNA = 'anna@client.example.test'
export const BEN = 'ben@client.example.test'
export const DORA = 'dora@client.example.test'
export const MAIN = 'http://127.0.0.1:5173'

export const CANARY = [
  'CANARY_NOTE',
  'CANARY_NOTE_REPLY',
  'CANARY_DRAFT',
  'CANARY_HYPOTHESIS',
  'CANARY_PRODUCT',
  'CANARY_PAYOFF',
  'CANARY_RATIONALE',
  'CANARY_CREATIVE_ANGLE',
  'CANARY_COPY_SEED',
  'CANARY_DECISION_NOTE',
  'CANARY_DECISION_COMMENT',
  'CANARY_CLIENT_NAME',
  'CANARY_UNTICKED_CONCEPT',
  'CANARY_HIDDEN_CREATOR',
  'CANARY_OTHER_BRAND',
  'CANARY_ARCHIVED',
  'CANARY_OTHER_AGENCY',
  'CANARY_CREATOR_BIO',
  'CANARY_CREATOR_HANDLE',
]

export const FLAGS_ALL = [
  'waves_enabled',
  'strategy_enabled',
  'creators_scripts_enabled',
  'portal_enabled',
] as const

export const HOSTILE =
  '<img src=x onerror="alert(1)"> {{ 7*7 }} <script>alert("x")</script> "quoted" & done'

export interface Ids {
  agency: string
  bolt: string
  snacks: string
  wave: string
  snacksWave: string
  otherWave: string
}

export function ids(): Ids {
  return JSON.parse(readFileSync('/tmp/pl51/ids.json', 'utf8')) as Ids
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type Json = any

export class Agent {
  private constructor(readonly ctx: APIRequestContext) {}

  /** One session per account for the whole run: the sign-in route is throttled. */
  private static readonly sessions = new Map<string, Agent>()

  static async signIn(email: string): Promise<Agent> {
    const known = Agent.sessions.get(email)
    if (known !== undefined) return known
    const made = await Agent.open(email)
    Agent.sessions.set(email, made)
    return made
  }

  private static async open(email: string): Promise<Agent> {
    const ctx = await pwRequest.newContext({
      extraHTTPHeaders: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        Origin: MAIN,
        Referer: `${MAIN}/`,
      },
    })
    // The agency sign-in route is throttled per address; this run signs in three accounts from one, so the limiter is switched off
    // for the throwaway API (the same helper the main app's E2E uses).
    const plain = await pwRequest.newContext({
      extraHTTPHeaders: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-Test-Helper-Token': process.env.TEST_HELPERS_TOKEN ?? '',
      },
    })
    for (const name of ['auth-ip', 'auth-login-email']) {
      const r = await plain.post(`${API}/_test/rate-limiter/${name}`)
      if (r.status() !== 200) throw new Error(`rate limiter ${name} -> ${r.status()}`)
    }
    await plain.dispose()
    await ctx.get(API.replace('/api/v1', '/sanctum/csrf-cookie'))
    const a = new Agent(ctx)
    const res = await a.send('POST', '/auth/login', { email, password: PASSWORD })
    if (res.status !== 200) throw new Error(`agency sign-in -> ${res.status}`)
    return a
  }

  async send(
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    path: string,
    data?: unknown,
  ): Promise<{ status: number; json: Json }> {
    const jar = await this.ctx.storageState()
    const xsrf = jar.cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? ''
    const res = await this.ctx.fetch(`${API}${path}`, {
      method,
      data,
      headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) },
    })
    const text = await res.text()
    return { status: res.status(), json: text === '' ? {} : (JSON.parse(text) as Json) }
  }

  storageState() {
    return this.ctx.storageState()
  }

  /** Sessions are kept for the run; nothing to do (the process ends them). */
  dispose(): Promise<void> {
    return Promise.resolve()
  }
}

export function waveBase(i: Ids): string {
  return `/agencies/${i.agency}/brands/${i.bolt}/waves/${i.wave}`
}

export async function shareState(a: Agent, i: Ids): Promise<Json> {
  const r = await a.send('GET', `${waveBase(i)}/client-sharing`)
  if (r.status !== 200) throw new Error(`client-sharing -> ${r.status}`)
  return r.json.data
}

export async function portalKey(a: Agent, i: Ids, brand: string): Promise<string> {
  const r = await a.send('GET', `/agencies/${i.agency}/brands/${brand}/client-access`)
  return (r.json.meta.portal_url as string).split('/b/')[1] ?? ''
}
