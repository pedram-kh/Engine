import type { APIRequestContext, Page } from '@playwright/test'
import { request as pwRequest } from '@playwright/test'

/**
 * Helpers for the portal E2E (PL-4.1 stage 2, part 4). Everything goes through the real API of the throwaway stack:
 *   - the agency side (seed an agency admin, sign in, make a brand, add / remove / restore a person) through a request context
 *     with its own cookie jar on 127.0.0.1, which is NOT the portal's cookie jar (portal.localhost);
 *   - the mail catcher's HTTP API, to read the sign-in code out of the e-mail the way a person would read it.
 * Codes are never printed.
 */

export const API = `http://127.0.0.1:${process.env.CATALYST_PORTAL_API_PORT ?? '8002'}/api/v1`
const MAIL_API = `http://127.0.0.1:${process.env.CATALYST_MAIL_API_PORT ?? '8025'}`
const PORTAL_PORT = process.env.CATALYST_PORTAL_PORT ?? '5175'
/** The portal's own address (the browser's Origin on portal pages). */
export const PORTAL_ORIGIN = `http://portal.localhost:${PORTAL_PORT}`
const HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Json = any

export const FLAGS = [
  'waves_enabled',
  'strategy_enabled',
  'creators_scripts_enabled',
  'portal_enabled',
] as const

export async function setFlags(request: APIRequestContext, on: boolean): Promise<void> {
  for (const flag of FLAGS) {
    const url = `${API}/_test/feature-flag/${flag}`
    const res = on
      ? await request.post(url, { headers: HEADERS })
      : await request.delete(url, { headers: HEADERS })
    if (res.status() !== 200) throw new Error(`flag ${flag} -> ${res.status()}`)
  }
}

export function tag(): string {
  return Math.random().toString(36).slice(2, 8)
}

/** An agency session: its own request context on the API host, with the XSRF header added to every write. */
export class Agency {
  private constructor(
    private readonly ctx: APIRequestContext,
    readonly ulid: string,
    readonly email: string,
    readonly password: string,
  ) {}

  static async seed(request: APIRequestContext): Promise<Agency> {
    const res = await request.post(`${API}/_test/agencies/setup`, {
      headers: HEADERS,
      data: { password: 'Password1!', name: 'Test Admin', enroll_2fa: false },
    })
    if (res.status() !== 201) throw new Error(`seed agency -> ${res.status()}`)
    const d = (await res.json()).data as { email: string; password: string; agency_ulid: string }
    const ctx = await pwRequest.newContext({
      extraHTTPHeaders: {
        ...HEADERS,
        Origin: `http://127.0.0.1:${PORTAL_PORT}`,
        Referer: `http://127.0.0.1:${PORTAL_PORT}/`,
      },
    })
    const agency = new Agency(ctx, d.agency_ulid, d.email, d.password)
    await ctx.get(API.replace('/api/v1', '/sanctum/csrf-cookie'))
    await agency.send('POST', '/auth/login', { email: d.email, password: d.password })
    return agency
  }

  async send(method: 'GET' | 'POST' | 'DELETE', path: string, data?: unknown) {
    const cookies = await this.ctx.storageState()
    const xsrf = cookies.cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? ''
    const res = await this.ctx.fetch(`${API}${path}`, {
      method,
      data,
      headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) },
    })
    if (!res.ok()) throw new Error(`${method} ${path} -> ${res.status()}`)
    const text = await res.text()
    return text === '' ? {} : (JSON.parse(text) as Json)
  }

  async brand(): Promise<{ id: string; name: string; key: string }> {
    const t = tag()
    const name = `Portal Bolt ${t}`
    const b = await this.send('POST', `/agencies/${this.ulid}/brands`, {
      name,
      slug: `portal-bolt-${t}`,
      description: 'A brand for the portal check.',
      industry: 'Food',
      website_url: 'https://example.com',
    })
    const id = b['data'].id as string
    // The brand's portal address exists once the first person is listed, so list one other person first.
    await this.addPerson(id, 'Other Person', testAddress('other'))
    const key = await this.portalKey(id)
    return { id, name, key }
  }

  async portalKey(brandId: string): Promise<string> {
    const list = await this.send('GET', `/agencies/${this.ulid}/brands/${brandId}/client-access`)
    const url = list['meta'].portal_url as string
    return url.split('/b/')[1] ?? ''
  }

  async addPerson(brandId: string, name: string, email: string): Promise<string> {
    const r = await this.send(
      'POST',
      `/agencies/${this.ulid}/brands/${brandId}/client-access/people`,
      {
        name,
        email,
      },
    )
    return r['data'].id as string
  }

  async removeAccess(brandId: string, personId: string): Promise<void> {
    await this.send(
      'DELETE',
      `/agencies/${this.ulid}/brands/${brandId}/client-access/people/${personId}/access`,
    )
  }

  /**
   * GET /portal/me with the agency's cookies. Without `origin` the call carries the agency's own address, which the portal's
   * Origin rule refuses before any session is read (PL-8 R.5.1); with the portal's address it reaches the session check.
   */
  async portalMe(origin?: string): Promise<number> {
    const headers =
      origin === undefined ? HEADERS : { ...HEADERS, Origin: origin, Referer: `${origin}/` }
    const res = await this.ctx.get(`${API}/portal/me`, { headers })
    return res.status()
  }

  async dispose(): Promise<void> {
    await this.ctx.dispose()
  }
}

/** A made-up address on the reserved test domain, unique per call. */
export function testAddress(prefix: string): string {
  return `${prefix}.${tag()}@example.test`
}

/** The same, for a Mailpit catcher (a developer's machine may run that instead of MailHog): its search answers newest first too. */
async function mailpitMailsTo(request: APIRequestContext, address: string): Promise<string[]> {
  const found = await request.get(
    `${MAIL_API}/api/v1/search?query=${encodeURIComponent(`to:${address}`)}&limit=50`,
  )
  const list = (await found.json()) as { messages: Array<{ ID: string }> }
  const out: string[] = []
  for (const m of list.messages) {
    const one = await request.get(`${MAIL_API}/api/v1/message/${m.ID}`)
    // Mailpit's text part draws the code as a heading ("# 123456"); the specs read it as MailHog's flattened body: "Your code is: 123456".
    out.push(((await one.json()) as { Text: string }).Text.replace(/^#+\s*/gm, ''))
  }
  return out
}

/** All e-mails sent to one address, newest first, as plain text with the quoted-printable wrapping undone. */
export async function mailsTo(request: APIRequestContext, address: string): Promise<string[]> {
  const res = await request.get(
    `${MAIL_API}/api/v2/search?kind=to&query=${encodeURIComponent(address)}&limit=50`,
  )
  if (res.status() === 404) return mailpitMailsTo(request, address)
  const json = (await res.json()) as { items: Array<{ Content: { Body: string } }> }
  return json.items.map((m) =>
    m.Content.Body.replace(/=\r?\n/g, '')
      .replace(/=([0-9A-F]{2})/g, (_, h: string) => String.fromCharCode(parseInt(h, 16)))
      .replace(/<[^>]+>/g, ' '),
  )
}

/** Reads the newest sign-in code out of the newest e-mail to the address. Polls briefly: the mail is sent before the answer. */
export async function readCode(request: APIRequestContext, address: string): Promise<string> {
  for (let i = 0; i < 20; i++) {
    for (const body of await mailsTo(request, address)) {
      const m = /Your code is:\s*(\d{6})\b/.exec(body)
      if (m?.[1] !== undefined) return m[1]
    }
    await new Promise((r) => setTimeout(r, 250))
  }
  throw new Error('no sign-in code mail arrived')
}

export async function signInThroughPage(
  page: Page,
  request: APIRequestContext,
  key: string,
  address: string,
): Promise<void> {
  await page.goto(`/b/${key}`)
  await page.locator('[data-test="signin-email"] input').fill(address)
  await page.locator('[data-test="signin-send"]').click()
  await page.locator('[data-test="code-input"]').waitFor()
  const code = await readCode(request, address)
  await page.locator('[data-test="code-input"] input').fill(code)
  await page.locator('[data-test="home-heading"]').waitFor()
}
