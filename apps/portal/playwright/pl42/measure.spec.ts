import { writeFileSync } from 'node:fs'

import { test } from '@playwright/test'

import { ADMIN, ANNA, Agent, ids, portalKey, setFlags, shareState, signInThroughPage } from './kit'

/** G1: element sizes of the built pages at the frames' width (1552), written to /tmp/pl42/measure.json for the difference tables. */
const I = ids()
test('measure the built pages at 1552', async ({ browser, request }) => {
  console.log('[pl42 e2e] database: pl42_e2e')
  await setFlags(request, true)
  const agent = await Agent.signIn(ADMIN)
  const key = await portalKey(agent, I, I.bolt)
  const sk = (await shareState(agent, I)).markets.find((m: { code: string }) => m.code === 'SK').id
  const ctx = await browser.newContext({ viewport: { width: 1552, height: 950 } })
  const page = await ctx.newPage()
  await signInThroughPage(page, request, key, ANNA)
  const out: Record<string, unknown> = {}
  const probe = () =>
    page.evaluate(() => {
      const box = (s: string) => {
        const e = document.querySelector(s)
        if (e === null) return null
        const r = e.getBoundingClientRect()
        const c = getComputedStyle(e)
        return {
          x: Math.round(r.x),
          y: Math.round(r.y),
          w: Math.round(r.width),
          h: Math.round(r.height),
          pad: c.padding,
          gap: c.gap,
          radius: c.borderRadius,
          font: `${c.fontSize}/${c.lineHeight} ${c.fontWeight}`,
        }
      }
      return Object.fromEntries(
        [
          '.portal-header',
          '.portal-main',
          '.cv-crumbs',
          '.cv-strip',
          '.cv-tab',
          '.cv-tab__badge',
          '.cv-markets',
          '.cv-market',
          '.cv-title',
          '.cv-concepts',
          '.cv-concept',
          '.cv-concept__head',
          '.cv-aside',
          '.cv-panel',
          '[data-test="cv-creator"]',
          '.cv-creator__photo',
          '.cv-creator__name',
          '[data-test="cv-script-title"]',
          '.cv-block',
          '.cv-cols',
        ].map((s) => [s, box(s)]),
      )
    })
  await page.goto(`/b/${key}/w/${I.wave}?section=concepts&market=${sk}`)
  await page.locator('[data-test="cv-wave"]').waitFor()
  await page.waitForLoadState('networkidle')
  out['concepts'] = await probe()
  await page.goto(`/b/${key}/w/${I.wave}?section=scripts&market=${sk}`)
  await page.locator('[data-test="cv-script"]').waitFor()
  await page.waitForLoadState('networkidle')
  out['creators'] = await probe()
  writeFileSync('/tmp/pl42/measure.json', JSON.stringify(out, null, 1))
})
