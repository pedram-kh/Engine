import {
  expect,
  test,
  type Browser,
  type BrowserContext,
  type Page,
  type Response,
} from '@playwright/test'

import {
  ADMIN,
  ANNA,
  BEN,
  CANARY,
  DORA,
  HOSTILE,
  Agent,
  ids,
  portalKey,
  setFlags,
  shareState,
  signInThroughPage,
  waveBase,
} from './kit'

/**
 * PL-4.2 checks, what the brand's people see, in a real browser against the throwaway database `pl42_e2e`.
 * Serial: later specs use the state the earlier ones left (and each one puts back what it changed).
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
let agent: Agent
let key = ''
let sk = ''
let nor = ''
let context: BrowserContext
let page: Page
const bodies: string[] = []
const imageUrls: { url: string; status: number }[] = []
let dialogs = 0

async function startPage(browser: Browser): Promise<void> {
  context = await browser.newContext({ viewport: { width: 1600, height: 900 } })
  page = await context.newPage()
  page.on('dialog', (d) => {
    dialogs++
    void d.dismiss()
  })
  page.on('response', (res: Response) => {
    const url = res.url()
    if (!url.includes('/api/v1/portal/')) return
    if (/\/images\/|\/photo$/.test(url)) {
      imageUrls.push({ url, status: res.status() })
      return
    }
    void res
      .text()
      .then((t) => bodies.push(`${res.status()} ${url}\n${t}`))
      .catch(() => undefined)
  })
}

async function open(section: string, market: string): Promise<void> {
  await page.goto(`/b/${key}/w/${I.wave}?section=${section}&market=${market}`)
  await page.locator('[data-test="cv-wave"]').waitFor()
  await page.waitForLoadState('networkidle')
}

/** A read the way the page makes it: same origin, so the portal session counts. */
async function statusOf(who: Page, path: string): Promise<number> {
  const origin = 'http://portal.localhost:5175'
  const res = await who.request.get(`/api/v1/portal/${path}`, {
    headers: { Origin: origin, Referer: `${origin}/`, Accept: 'application/json' },
  })
  return res.status()
}
const api = (path: string): Promise<number> => statusOf(page, path)

test.beforeAll(async ({ browser, request }) => {
  console.log('[pl42 e2e] database: pl42_e2e')
  await setFlags(request, true)
  agent = await Agent.signIn(ADMIN)
  key = await portalKey(agent, I, I.bolt)
  const st = await shareState(agent, I)
  sk = st.markets.find((m: { code: string }) => m.code === 'SK').id
  nor = st.markets.find((m: { code: string }) => m.code !== 'SK').id
  await startPage(browser)
  await signInThroughPage(page, request, key, ANNA)
})

test('home lists only the wave shared with this brand', async () => {
  await page.goto(`/b/${key}/home`)
  await page.locator('[data-test="home-waves"]').waitFor()
  await expect(page.locator('[data-test="home-wave-name"]')).toHaveText(['Scripts Wave 1'])
  const text = await page.locator('body').innerText()
  for (const other of ['Snacks', 'Other Agency', 'Zeta', 'Autumn'])
    expect(text).not.toContain(other)
})

test('only shared sections and ticked items show; no marker reaches the page or the network', async () => {
  // Slovakia: everything shared; Lucia, Martin put forward; Katarína, Tomáš and the hidden creator not; three concepts of four.
  await open('creators', sk)
  await expect(page.locator('[data-test="cv-pick"] .cv-list__name')).toHaveText([
    'Lucia Horváthová',
    'Martin Kováč',
  ])
  await open('concepts', sk)
  await expect(page.locator('[data-test="cv-concept"]')).toHaveCount(3)
  await expect(page.locator('body')).not.toContainText('UNTICKED')
  for (const s of ['usps', 'personas', 'matrix', 'scripts']) {
    await open(s, sk)
    await expect(page.locator(`[data-test="cv-tab-${s}"]`)).not.toHaveAttribute(
      'data-kind',
      'locked',
    )
  }
  // The Nordics: personas, matrix, creators shared; concepts and scripts are locked tabs.
  await open('personas', nor)
  for (const s of ['personas', 'matrix', 'creators'])
    await expect(page.locator(`[data-test="cv-tab-${s}"]`)).not.toHaveAttribute(
      'data-kind',
      'locked',
    )
  for (const s of ['concepts', 'scripts'])
    await expect(page.locator(`[data-test="cv-tab-${s}"]`)).toHaveAttribute('data-kind', 'locked')
  await open('matrix', nor)
  await open('creators', nor)
  await expect(page.locator('[data-test="cv-pick"] .cv-list__name')).toHaveText([
    'Astrid Lindqvist',
  ])
  // Asking for a locked section straight away shows the explanation, with no data behind it.
  await open('concepts', nor)
  await expect(page.locator('[data-test="cv-not-shared"]')).toBeVisible()

  // Nothing internal anywhere: every page's text and every payload the browser received.
  const everything = bodies.join('\n')
  expect(bodies.length).toBeGreaterThan(8)
  for (const marker of CANARY) expect(everything, marker).not.toContain(marker)
  for (const marker of CANARY) await expect(page.locator('body'), marker).not.toContainText(marker)
})

test('a script edited after sending still shows the version that was sent', async () => {
  await open('scripts', sk)
  const sent = page.locator('[data-test="cv-script-sent"]')
  await expect(sent.first()).toBeVisible()
  await expect(sent.first()).toContainText('1')
  await expect(page.locator('body')).not.toContainText('CANARY_DRAFT')
  const everything = bodies.join('\n')
  expect(everything).not.toContain('CANARY_DRAFT')
})

test('a hostile string is shown as plain text and nothing in it runs', async () => {
  const usps = await agent.send('GET', `${waveBase(I)}/strategy/usps`)
  const first = usps.json.data[0]
  const r = await agent.send('PATCH', `${waveBase(I)}/strategy/usps/${first.id}`, {
    explainer: HOSTILE,
  })
  expect(r.status).toBe(200)
  await open('usps', sk)
  const text = await page.locator('[data-test="cv-wave"]').innerText()
  expect(text).toContain('<img src=x onerror="alert(1)">')
  expect(text).toContain('{{ 7*7 }}')
  expect(text).not.toContain(' 49 ')
  await expect(page.locator('[data-test="cv-wave"] img[src="x"]')).toHaveCount(0)
  expect(dialogs).toBe(0)
  await agent.send('PATCH', `${waveBase(I)}/strategy/usps/${first.id}`, {
    explainer: first.attributes?.explainer ?? first.explainer ?? null,
  })
})

test('switching a section off removes it on the next request and its pictures stop loading', async () => {
  await open('creators', sk)
  const photos = imageUrls.filter((i) => i.url.endsWith('/photo') && i.status === 200)
  expect(photos.length, 'a creator photo loaded while shared').toBeGreaterThan(0)
  const photo = new URL(photos[0]!.url).pathname.replace('/api/v1/portal/', '')
  expect(await api(photo)).toBe(200)

  const off = await agent.send('PUT', `${waveBase(I)}/client-sharing/sections`, {
    section: 'scripts',
    market: sk,
    shared: false,
  })
  expect(off.status).toBe(200)
  const off2 = await agent.send('PUT', `${waveBase(I)}/client-sharing/sections`, {
    section: 'creators',
    market: sk,
    shared: false,
  })
  expect(off2.status).toBe(200)

  expect(await api(photo)).toBe(404)
  expect(await api(`waves/${I.wave}/markets/${sk}/creators`)).toBe(404)
  // The open page notices on the next click: the strip shows the tab as locked and the section shows the explanation.
  await page.locator('[data-test="cv-tab-personas"]').click()
  await expect(page.locator('[data-test="cv-tab-creators"]')).toHaveAttribute('data-kind', 'locked')
  await page.locator('[data-test="cv-tab-creators"]').click()
  await expect(page.locator('[data-test="cv-not-shared"]')).toBeVisible()
  await expect(page.locator('[data-test="cv-creator"]')).toHaveCount(0)

  // Put back what was changed.
  for (const section of ['creators', 'scripts'])
    expect(
      (
        await agent.send('PUT', `${waveBase(I)}/client-sharing/sections`, {
          section,
          market: sk,
          shared: true,
        })
      ).status,
    ).toBe(200)
  await open('creators', sk)
  await expect(page.locator('[data-test="cv-pick"]')).toHaveCount(2)
})

test("another brand's person sees only their own wave and none of this one", async ({
  browser,
  request,
}) => {
  const doraKey = await portalKey(agent, I, I.snacks)
  const ctx = await browser.newContext({ viewport: { width: 1600, height: 900 } })
  const p = await ctx.newPage()
  await signInThroughPage(p, request, doraKey, DORA)
  await expect(p.locator('[data-test="home-wave-name"]')).toHaveText(['Snacks Wave'])
  for (const wave of [I.wave, I.otherWave, 'not-a-wave'])
    expect(await statusOf(p, `waves/${wave}`), wave).toBe(404)
  // And Anna cannot read their wave either.
  for (const wave of [I.snacksWave, I.otherWave]) expect(await api(`waves/${wave}`), wave).toBe(404)
  await ctx.close()
})

test('a removed person sees nothing on the next request', async ({ browser, request }) => {
  const ctx = await browser.newContext({ viewport: { width: 1600, height: 900 } })
  const p = await ctx.newPage()
  await signInThroughPage(p, request, key, BEN)
  expect(await statusOf(p, 'waves')).toBe(200)
  const list = await agent.send('GET', `/agencies/${I.agency}/brands/${I.bolt}/client-access`)
  const ben = list.json.data.find(
    (x: { attributes: { email: string } }) => x.attributes.email === BEN,
  )
  const rm = await agent.send(
    'DELETE',
    `/agencies/${I.agency}/brands/${I.bolt}/client-access/people/${ben.id}/access`,
  )
  expect(rm.status).toBe(200)
  expect(await statusOf(p, 'waves')).toBe(401)
  expect(await statusOf(p, `waves/${I.wave}`)).toBe(401)
  await p.goto(`/b/${key}/home`)
  await expect(p.locator('[data-test="home-heading"]')).toHaveCount(0)
  await ctx.close()
})
