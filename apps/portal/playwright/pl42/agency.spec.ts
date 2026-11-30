import { expect, test } from '@playwright/test'

import {
  ADMIN,
  ANNA,
  FLAGS_ALL,
  MAIN,
  STAFF,
  Agent,
  ids,
  mailsTo,
  setFlags,
  shareState,
  waveBase,
} from './kit'

/**
 * PL-4.2 checks, agency side, in a real browser against the throwaway database `pl42_e2e`.
 * Serial: the specs share one database and later ones rely on the state the earlier ones left.
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const strategy = `${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/usps`

test.beforeAll(async ({ request }) => {
  console.log('[pl42 e2e] database: pl42_e2e')
  await setFlags(request, true)
})

async function forwarded(
  agent: Agent,
  kind: 'creators' | 'concepts',
  id: string,
): Promise<boolean> {
  const m = (await shareState(agent, I)).markets.find((x: { code: string }) => x.code === 'SK')
  return m[kind].find((c: { id: string }) => c.id === id).put_forward
}

async function signedInPage(browser: import('@playwright/test').Browser, email: string) {
  const agent = await Agent.signIn(email)
  const context = await browser.newContext({
    storageState: await agent.storageState(),
    viewport: { width: 1600, height: 900 },
  })
  return { agent, context, page: await context.newPage() }
}

test('the 16 flag states: the two header buttons and the panel exist only with all four on', async ({
  browser,
  request,
}) => {
  const { agent, context, page } = await signedInPage(browser, ADMIN)
  for (let mask = 0; mask < 16; mask++) {
    const on = FLAGS_ALL.map((_, k) => (mask & (1 << k)) !== 0)
    for (const [k, flag] of FLAGS_ALL.entries()) {
      const url = `http://127.0.0.1:8000/api/v1/_test/feature-flag/${flag}`
      const res = on[k]
        ? await request.post(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        : await request.delete(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      expect(res.status()).toBe(200)
    }
    await page.goto(strategy)
    await page.waitForLoadState('networkidle')
    const all = mask === 15
    // The page itself needs waves and strategy; with them on the buttons follow the other two flags.
    if (all) {
      await expect(page.locator('[data-test="strategy-share-btn"]')).toHaveCount(1)
      await expect(page.locator('[data-test="strategy-preview-btn"]')).toHaveCount(1)
    } else {
      await expect(page.locator('[data-test="strategy-share-btn"]')).toHaveCount(0)
      await expect(page.locator('[data-test="strategy-preview-btn"]')).toHaveCount(0)
      await expect(page.locator('[data-test="client-share-sheet"]')).toHaveCount(0)
    }
  }
  await setFlags(request, true)
  await agent.dispose()
  await context.close()
})

test('the panel: open, switch a section, tick a creator and a concept, close, quickly reopen', async ({
  browser,
}) => {
  const { agent, context, page } = await signedInPage(browser, ADMIN)
  await page.goto(strategy)
  await page.locator('[data-test="strategy-share-btn"]').click()
  const sheet = page.locator('[data-test="client-share-sheet"]')
  await expect(sheet).toBeVisible()
  await expect(page.locator('[data-test="client-share-wave-name"]')).toContainText('Scripts Wave 1')

  const before = await shareState(agent, I)
  const sk = before.markets.find((m: { code: string }) => m.code === 'SK')
  // Switch the Slovakia matrix off and on again: the server state follows each click.
  const sw = page.locator('[data-test="share-switch-SK-matrix"] input')
  await expect(sw).toBeChecked()
  await sw.click({ force: true })
  await expect
    .poll(
      async () =>
        (await shareState(agent, I)).markets.find((m: { code: string }) => m.code === 'SK').sections
          .matrix,
    )
    .toBe(false)
  await sw.click({ force: true })
  await expect
    .poll(
      async () =>
        (await shareState(agent, I)).markets.find((m: { code: string }) => m.code === 'SK').sections
          .matrix,
    )
    .toBe(true)

  // Tick a creator and a concept, one at a time (the panel takes one save at a time and drops a click made during a save).
  const unCreator = sk.creators.find((c: { put_forward: boolean }) => !c.put_forward)
  const unConcept = sk.concepts.find((c: { put_forward: boolean }) => !c.put_forward)
  const creatorBox = page.locator(`[data-test="share-creator-${unCreator.id}"] input`)
  const conceptBox = page.locator(`[data-test="share-concept-${unConcept.id}"] input`)
  await creatorBox.click({ force: true })
  await expect.poll(() => forwarded(agent, 'creators', unCreator.id)).toBe(true)
  await conceptBox.click({ force: true })
  await expect.poll(() => forwarded(agent, 'concepts', unConcept.id)).toBe(true)
  // Put them back, so the later specs see the seeded state.
  await creatorBox.click({ force: true })
  await expect.poll(() => forwarded(agent, 'creators', unCreator.id)).toBe(false)
  await conceptBox.click({ force: true })
  await expect.poll(() => forwarded(agent, 'concepts', unConcept.id)).toBe(false)

  // Close, then reopen at once, three times: the body is always the current one and nothing is left over.
  for (let n = 0; n < 3; n++) {
    await page.locator('[data-test="client-share-close"]').click()
    await page.locator('[data-test="strategy-share-btn"]').click()
  }
  await expect(sheet).toBeVisible()
  await expect(page.locator('[data-test="client-share-wave"]')).toHaveCount(1)
  await page.locator('[data-test="client-share-close"]').click()
  // Closed: the overlay is gone from the page (it is a dialog now, not a drawer in the layout).
  await expect(page.locator('.client-share-dialog')).toHaveCount(0)
  await expect(page.locator('[data-test="client-share-wave"]')).toHaveCount(0)
  await agent.dispose()
  await context.close()
})

test('staff read the panel but cannot change anything', async ({ browser }) => {
  const { agent, context, page } = await signedInPage(browser, STAFF)
  await page.goto(strategy)
  await page.locator('[data-test="strategy-share-btn"]').click()
  await expect(page.locator('[data-test="client-share-readonly"]')).toBeVisible()
  await expect(page.locator('[data-test="share-notify-btn"]')).toHaveCount(0)
  await expect(page.locator('[data-test="share-switch-SK-matrix"] input')).toBeDisabled()
  // The server says the same when asked directly.
  const r = await agent.send('PUT', `${waveBase(I)}/client-sharing/sections`, {
    section: 'matrix',
    market: (await shareState(agent, I)).markets[0].id,
    shared: false,
  })
  expect(r.status).toBe(403)
  await agent.dispose()
  await context.close()
})

test('notify: one e-mail with no strategy in it, then the rate limit in plain words', async ({
  browser,
  request,
}) => {
  const { agent, context, page } = await signedInPage(browser, ADMIN)
  const before = (await mailsTo(request, ANNA)).length
  await page.goto(strategy)
  await page.locator('[data-test="strategy-share-btn"]').click()
  await page.locator('[data-test="share-notify-btn"]').click()
  await expect(page.locator('[data-test="share-notify-dialog"]')).toBeVisible()
  await page.locator('[data-test="share-notify-confirm"]').click()
  await expect(page.locator('[data-test="share-notify-sent"]')).toBeVisible()
  await expect.poll(async () => (await mailsTo(request, ANNA)).length).toBeGreaterThan(before)
  const mails = await mailsTo(request, ANNA)
  // The mail names the brand and links the portal; it carries no wave name, no section and no person.
  expect(mails[0]).toContain('has shared new work for Bolt Food')
  expect(mails[0]).toContain('http://portal.localhost:5175/b/')
  expect(mails[0]).not.toContain('Scripts Wave')
  for (const marker of ['CANARY', 'USP', 'Lucia', 'Martin', 'Astrid', 'Slovakia'])
    expect(mails[0]).not.toContain(marker)

  // A second notification at once is refused; the panel says so in words, not a status code.
  await page.locator('[data-test="client-share-close"]').click()
  await page.locator('[data-test="strategy-share-btn"]').click()
  await page.locator('[data-test="share-notify-btn"]').click()
  await page.locator('[data-test="share-notify-confirm"]').click()
  await expect(page.locator('[data-test="share-notify-error"]')).toBeVisible()
  await expect(page.locator('[data-test="share-notify-error"]')).not.toContainText('429')
  await agent.dispose()
  await context.close()
})

test('preview as the client records nothing', async ({ browser }) => {
  const { agent, context, page } = await signedInPage(browser, ADMIN)
  const before = JSON.stringify(
    (await shareState(agent, I)).markets.map((m: { seen: unknown }) => m.seen),
  )
  await page.goto(strategy)
  await page.locator('[data-test="strategy-preview-btn"]').click()
  await expect(page.locator('[data-test="client-preview-banner"]')).toBeVisible()
  await expect(page.locator('[data-test="cv-wave"]')).toBeVisible()
  await page.locator('[data-test="cv-tab-personas"]').click()
  await expect(page.locator('[data-test="cv-personas"]')).toBeVisible()
  await page.locator('[data-test="cv-tab-creators"]').click()
  await expect(page.locator('[data-test="cv-creators"]')).toBeVisible()
  const after = JSON.stringify(
    (await shareState(agent, I)).markets.map((m: { seen: unknown }) => m.seen),
  )
  expect(after).toBe(before)
  await page.locator('[data-test="client-preview-back"]').click()
  await expect(page.locator('[data-test="strategy-share-btn"]')).toBeVisible()
  await agent.dispose()
  await context.close()
})
