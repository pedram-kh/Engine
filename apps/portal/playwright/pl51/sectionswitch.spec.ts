import { expect, test } from '@playwright/test'

import { ADMIN, ANNA, Agent, ids, portalKey, setFlags, shareState, signInThroughPage } from './kit'

/**
 * PL-6.1 walk fixes F7 and A5: changing section in the portal must not make the content vanish and come back. While the new section
 * loads (slowed here so the loading phase is long enough to see), the previous section's content stays on screen: the section box is
 * never empty, no loading placeholder is visible, and it swaps once. A section already opened in this visit shows at once.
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

  // While it loads the box must not collapse, go blank or show a placeholder: sample it every 40 ms for a second.
  const sample = () =>
    page.evaluate(() => {
      const box = document.querySelector('[data-test="cv-section-body"]') as HTMLElement | null
      if (box === null) return { height: 0, text: 0, visibleLoading: 1, heading: '' }
      const visible = (el: Element) => {
        const r = (el as HTMLElement).getBoundingClientRect()
        const slot = el.closest('[data-slot]')
        return r.height > 0 && (slot === null || slot.getAttribute('data-slot') === 'shown')
      }
      return {
        height: box.getBoundingClientRect().height,
        text:
          (box.querySelector('[data-slot="shown"]') as HTMLElement | null)?.innerText.trim()
            .length ?? 0,
        visibleLoading: [...box.querySelectorAll('[data-test="cv-loading"]')].filter(visible)
          .length,
        heading:
          (box.querySelector('[data-slot="shown"] [data-test="cv-heading"]') as HTMLElement | null)
            ?.innerText ?? '',
      }
    })
  const heights: number[] = []
  const texts: number[] = []
  let loadingSeen = 0
  for (let i = 0; i < 25; i++) {
    const s = await sample()
    heights.push(s.height)
    texts.push(s.text)
    loadingSeen += s.visibleLoading
    await page.waitForTimeout(40)
  }
  console.log(
    '[pl61 A5] before',
    Math.round(before),
    'heights',
    heights.map(Math.round).join(','),
    'text',
    texts.join(','),
    'loading seen',
    loadingSeen,
  )
  expect(Math.min(...heights)).toBeGreaterThanOrEqual(before * 0.95)
  expect(Math.min(...texts)).toBeGreaterThan(20)
  expect(loadingSeen).toBe(0)

  // And it settles: after the load the hold is released (the box is the new content's own height).
  await expect(page.locator('[data-test="cv-loading"]')).toHaveCount(0, { timeout: 15000 })
  await page.waitForTimeout(500)
  await expect(page.locator('[data-slot="shown"] [data-test="cv-personas"]')).toHaveCount(1)
  await expect(page.locator('[data-slot="shown"]')).toHaveCount(1)

  // Back to the section opened before: it shows at once (the first frame after the click), though its fresh read is slowed too.
  await page.locator('[data-test="cv-tab-concepts"]').click()
  const back = await sample()
  expect(back.text).toBeGreaterThan(20)
  expect(back.visibleLoading).toBe(0)
  await expect(
    page
      .locator(
        '[data-slot="shown"] [data-test="cv-concepts"], [data-slot="shown"] [data-test="cv-heading"]',
      )
      .first(),
  ).toBeVisible()
  await context.close()
})
