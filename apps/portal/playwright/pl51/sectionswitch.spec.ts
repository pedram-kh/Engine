import { expect, test } from '@playwright/test'

import { ADMIN, ANNA, Agent, ids, portalKey, setFlags, shareState, signInThroughPage } from './kit'

/**
 * PL-6.1 walk fix F7: changing section in the portal must not make the content vanish and come back. While the new section loads
 * (slowed here so the loading phase is long enough to see), the section box keeps at least the height of what was there.
 * Runs on the throwaway database `pl51_e2e` (its own seed); one spec, run alone.
 */
const I = ids()

test('changing section keeps the height of the old content while the new one loads', async ({
  browser,
  request,
}) => {
  console.log('[pl61 F7] database: pl51_e2e')
  await setFlags(request, true)
  const agent = await Agent.signIn(ADMIN)
  const key = await portalKey(agent, I, I.bolt)
  const st = await shareState(agent, I)
  const sk = st.markets.find((m: { code: string }) => m.code === 'SK').id

  const context = await browser.newContext({ viewport: { width: 1600, height: 900 } })
  const page = await context.newPage()
  await signInThroughPage(page, request, key, ANNA)

  await page.goto(`/b/${key}/w/${I.wave}?section=concepts&market=${sk}`)
  await page.locator('[data-test="cv-wave"]').waitFor()
  await page.waitForLoadState('networkidle')
  const body = page.locator('[data-test="cv-section-body"]')
  const before = (await body.boundingBox())?.height ?? 0
  expect(before).toBeGreaterThan(300)

  // Slow every read of the next section, then switch.
  await page.route('**/api/v1/portal/**', async (route) => {
    if (
      route.request().method() === 'GET' &&
      /creators|personas|matrix|usps/.test(route.request().url())
    ) {
      await new Promise((r) => setTimeout(r, 1500))
    }
    await route.continue()
  })
  await page.locator('[data-test="cv-tab-personas"]').click()

  // While it loads the box must not collapse: sample it for a second.
  const heights: number[] = []
  for (let i = 0; i < 10; i++) {
    heights.push((await body.boundingBox())?.height ?? 0)
    await page.waitForTimeout(100)
  }
  console.log('[pl61 F7] before', Math.round(before), 'samples', heights.map(Math.round).join(','))
  expect(Math.min(...heights)).toBeGreaterThanOrEqual(before * 0.95)

  // And it settles: after the load the hold is released (the box is the new content's own height).
  await expect(page.locator('[data-test="cv-loading"]')).toHaveCount(0, { timeout: 15000 })
  await page.waitForTimeout(500)
  await context.close()
})
