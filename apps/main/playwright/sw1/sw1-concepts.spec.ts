import { execSync } from 'node:child_process'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import type { Browser, BrowserContext, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'

import { signInThroughPage } from '../../../portal/playwright/fixtures/stack'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, signInAgency, signInMain } from '../pl71/kit'

/**
 * Staging walk build, Part 2 (2026-12-21): a script names one concept — the agency picks it, the client reads "Concept: …" only when they
 * have it, the creator reads "The idea". Real API and portal, at 1440 and 390. One serial story on the walk world (`global-setup.ts`).
 * Run ALONE: `DB_DATABASE=<throwaway> pnpm exec playwright test --config playwright.sw1.config.ts sw1-concepts`.
 */
interface Ids {
  bolt: string
  wave1: string
  oskar: { assignment: string }
  key: string
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/sw1/ids.json', 'utf8')) as Ids
const MAIN = 'http://127.0.0.1:5173'
const PORTAL = 'http://portal.localhost:5175'
const SHOTS = process.env.SW1_SHOTS ?? 'test-results/sw1-shots'
const T = (id: string): string => `[data-test="${id}"]`
const T0 = (prefix: string): string => `[data-test^="${prefix}"]`
const step = (name: string, query = ''): string =>
  `/brands/${ids().bolt}/waves/${ids().wave1}/strategy/${name}${query}`
const WIDE = { width: 1440, height: 900 }
const PHONE = { width: 390, height: 844 }
/** In the wave, and never given to the client. */
const UNSENT = 'CANARY_UNTICKED_CONCEPT'
const SENT = 'One Order, No Drama'

test.describe.configure({ mode: process.env.SW1_LOOSE ? 'default' : 'serial' })
const contexts: BrowserContext[] = []
let ada: Page
let anna: Page

async function person(browser: Browser, over: object): Promise<Page> {
  const ctx = await browser.newContext({ baseURL: MAIN, viewport: WIDE, ...over })
  contexts.push(ctx)
  return ctx.newPage()
}
async function shot(p: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await p.waitForTimeout(350)
  await p.screenshot({ path: `${SHOTS}/${name}.png` })
}
/** At both sizes. The agency's menu is open at 1440 and stays so when the window shrinks: a phone starts with it closed. */
async function shots(p: Page, name: string): Promise<void> {
  await shot(p, `${name}-1440`)
  await p.setViewportSize(PHONE)
  const menu = p.locator('.v-app-bar .v-app-bar-nav-icon')
  const closes = (await menu.count()) > 0 && (await p.locator('.v-overlay--active').count()) === 0
  if (closes) await menu.click()
  const row = p.locator(T('script-brief-concept'))
  if (closes && (await row.count()) > 0) await row.scrollIntoViewIfNeeded()
  await shot(p, `${name}-390`)
  const over = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
  if (closes) await menu.click()
  await p.setViewportSize(WIDE)
  // Nothing on the client's phone runs out of the side of the page.
  if (p === anna) expect(over, `${name}: no sideways scroll at 390`).toBeLessThanOrEqual(0)
  else console.log(`[sw1] ${name} at 390: ${over} px wider than the window`)
}
/** A few statements against this run's own throwaway database. */
function db(php: string): void {
  if (!/_(e2e|test)$/.test(process.env.DB_DATABASE ?? ''))
    throw new Error('not a throwaway database')
  writeFileSync('/tmp/sw1/change.php', `<?php\nuse Illuminate\\Support\\Facades\\DB;\n${php}\n`)
  execSync(`php artisan tinker --execute="include '/tmp/sw1/change.php';"`, {
    cwd: fileURLToPath(new URL('../../../api', import.meta.url)),
    env: { ...process.env, APP_ENV: 'local' },
    stdio: 'ignore',
  })
}
async function pick(p: Page, title: string): Promise<void> {
  await p.locator(T0('script-concept-option-')).filter({ hasText: title }).click()
  await p.locator(T('script-concept-confirm')).click()
  await expect(p.locator(T('script-concept-title'))).toHaveCount(0, { timeout: 20_000 })
}

test.beforeAll(async ({ browser, request }) => {
  // The walk world has all concepts of the market on one persona: one of them goes to the market's second persona.
  db(`$c = DB::table('wave_concepts')->where('title', 'Late-night Bites')->first();
DB::table('wave_concepts')->where('id', $c->id)->update(['persona_id' => DB::table('wave_personas')->where('market_id', $c->market_id)->where('id', '!=', $c->persona_id)->orderBy('id')->value('id')]);`)
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  ada = await person(browser, {})
  anna = await person(browser, { baseURL: PORTAL })
  await signInAgency(ada, ADA)
  await signInThroughPage(anna, request, ids().key, 'anna@client.example.test')
})
test.afterAll(async ({ request }) => {
  for (const c of contexts) await c.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test('Add script asks for a concept: her persona first, the status beside each, nothing picked for the person', async () => {
  await ada.goto(step('scripts'))
  const lucia = ada.locator(T0('rail-creator-'), { hasText: 'Lucia' }).first()
  await expect(lucia).toBeVisible({ timeout: 30_000 })
  const before = await lucia.locator(T0('rail-script-')).count()
  const slot = (await lucia.getAttribute('data-test'))!.replace('rail-creator-', '')
  await ada.locator(T(`rail-add-${slot}`)).click()
  await expect(ada.locator(T('script-concept-title'))).toContainText('Lucia')
  const rows = ada.locator(T0('script-concept-option-'))
  await expect(rows).toHaveCount(6)
  await expect(ada.locator(T('script-concept-own'))).toBeVisible()
  await expect(ada.locator(T('script-concept-others'))).toBeVisible()
  await expect(rows.last()).toContainText('Late-night Bites')
  await expect(ada.locator(T('script-concept-confirm'))).toBeDisabled()
  await shots(ada, 'p2-picker')
  await pick(ada, UNSENT)
  await expect(ada.locator(T0(`rail-script-`))).not.toHaveCount(0)
  await expect(ada.locator(T('script-concept-link'))).toContainText(UNSENT, { timeout: 20_000 })
  expect(await lucia.locator(T0('rail-script-')).count()).toBeGreaterThanOrEqual(before)
  await expect(ada.locator(T('script-concept-status'))).toBeVisible()
  await ada.locator(T('script-brief-concept')).scrollIntoViewIfNeeded()
  await shots(ada, 'p2-brief-new')
})

test('the send step warns that the client has not seen the concept, and sends', async () => {
  await ada.locator(T('script-send')).click()
  await expect(ada.locator(T('script-send-concept-unseen'))).toHaveText(
    'The client has not seen this concept yet.',
  )
  await shots(ada, 'p2-send-warning')
  const sent = ada.waitForResponse(
    (r) => r.request().method() === 'POST' && /\/versions$/.test(r.url()),
  )
  await ada.locator(`${T('script-send-dialog')} .v-btn--variant-flat`).click()
  expect((await sent).status()).toBeLessThan(300)
  await expect(ada.locator(T('script-status-pill'))).toHaveAttribute('data-status', 'client_review')
  // Sent: another concept can no longer be picked, the one it has stays readable.
  await expect(ada.locator(T('script-concept-link'))).toBeVisible()
  await expect(ada.locator(T('script-concept-change'))).toHaveCount(0)
})

test('the client reads that script with no concept line, and the answer holds neither its title nor its id', async () => {
  const id = new URL(
    (await ada.locator(T('script-concept-link')).getAttribute('href'))!,
    MAIN,
  ).searchParams.get('concept')!
  expect(id).toMatch(/^[0-9A-Z]{26}$/i)
  await anna.goto(`/b/${ids().key}/w/${ids().wave1}`)
  const said: string[] = []
  anna.on('response', async (r) => {
    if (/\/api\//.test(r.url())) said.push(await r.text().catch(() => ''))
  })
  await anna.locator(T('cv-tab-scripts')).click()
  const hers = anna.locator('li[data-creator]', { hasText: 'Lucia' }).locator(T('cv-script-pick'))
  // The one that was just added.
  await expect(hers).toHaveCount(3, { timeout: 30_000 })
  await hers.last().click()
  await expect(anna.locator(T('cv-script-title'))).toContainText('Script 3', { timeout: 20_000 })
  await expect(anna.locator(T('cv-script-title'))).toBeVisible({ timeout: 20_000 })
  await expect(anna.locator(T('cv-script'))).toContainText('Lucia')
  await expect(anna.locator(T('cv-script-concept'))).toHaveCount(0)
  await shots(anna, 'p2-client-no-line')
  const all = said.join('\n')
  expect(all).toContain('Lucia')
  expect(all).not.toContain(UNSENT)
  expect(all).not.toContain(id)
})

test('a concept the client has: the line opens that very concept', async () => {
  // Martin's second script is a Draft: it gets the concept the client was sent, and goes to the client.
  await ada.goto(step('scripts'))
  const martin = ada.locator(T0('rail-creator-'), { hasText: 'Martin' }).first()
  await expect(martin).toBeVisible({ timeout: 30_000 })
  await martin
    .locator('..')
    .locator(T0('rail-script-'))
    .filter({ hasText: 'Draft' })
    .first()
    .click()
  await ada.locator(T('script-concept-change')).click({ timeout: 20_000 })
  await expect(ada.locator(`${T('script-concept-list')} input:checked`)).toHaveCount(1)
  await pick(ada, SENT)
  await expect(ada.locator(T('script-concept-link'))).toContainText(SENT)
  await ada.locator(T('script-brief-concept')).scrollIntoViewIfNeeded()
  await shots(ada, 'p2-brief-full')
  await ada.locator(T('script-send')).click()
  await expect(ada.locator(T('script-send-dialog'))).toBeVisible()
  await expect(ada.locator(T('script-send-concept-unseen'))).toHaveCount(0)
  await ada.locator(`${T('script-send-dialog')} .v-btn--variant-flat`).click()
  await expect(ada.locator(T('script-status-pill'))).toHaveAttribute('data-status', 'client_review')

  await anna.goto(`/b/${ids().key}/w/${ids().wave1}`)
  await anna.locator(T('cv-tab-scripts')).click()
  const line = anna.locator(T('cv-script-concept'))
  const picks = anna.locator(T('cv-script-pick'))
  await expect(picks.first()).toBeVisible({ timeout: 30_000 })
  for (let i = 0; i < (await picks.count()); i++) {
    await picks.nth(i).click()
    await expect(anna.locator(T('cv-script-title'))).toBeVisible()
    await anna.waitForTimeout(500)
    if ((await line.count()) > 0 && (await line.innerText()).includes(SENT)) break
  }
  await expect(line).toHaveText(`Concept: ${SENT}`)
  await shots(anna, 'p2-client-line')
  await line.click()
  const card = anna.locator('[data-concept]:focus')
  await expect(card).toContainText(SENT, { timeout: 20_000 })
  await expect(card.getByText(SENT).first()).toBeInViewport()
  await shots(anna, 'p2-client-concept')
})

test('the Brief leads to the concept on step 4; there it cannot be deleted while a script names it', async () => {
  await ada.locator(T('script-concept-link')).click()
  await expect(ada).toHaveURL(/strategy\/concepts/)
  const card = ada.locator(`${T0('concept-card-')}:focus`)
  await expect(card).toContainText(SENT, { timeout: 20_000 })
  // Its title, not just some part of a card taller than the window.
  await expect(card.getByRole('heading', { name: SENT })).toBeInViewport()
  await shots(ada, 'p2-concept-from-script')
  // By its name from here: the focus went to the menu button of the phone picture.
  const named = ada.locator(T0('concept-card-'), { hasText: SENT }).first()
  await named.locator(T('concept-menu')).click()
  await ada.locator(T('concept-menu-delete')).click()
  await ada.locator('.v-dialog .v-btn--variant-flat').last().click()
  await expect(ada.locator('.v-dialog')).toContainText('Scripts use this concept (1,')
  await shot(ada, 'p2-delete-refused-1440')
})

test('a market with no concept: the step opens, a script from before stays readable and cannot be sent', async () => {
  // Astrid's two scripts become scripts from before concepts.
  db(`$slots = DB::table('wave_creators')->join('creators', 'creators.id', '=', 'wave_creators.creator_id')->where('creators.display_name', 'Astrid Lindqvist')->pluck('wave_creators.id');
DB::table('wave_scripts')->whereIn('wave_creator_id', $slots)->update(['concept_id' => null]);`)
  await ada.goto(step('concepts'))
  await ada.getByRole('tab', { name: /Nordics/ }).click({ timeout: 30_000 })
  await expect(ada.locator(T('concepts-heading'))).toContainText('Nordics')
  const market = new URL(ada.url()).searchParams.get('market')!
  await ada.locator(T('concept-menu')).first().click({ timeout: 30_000 })
  await ada.locator(T('concept-menu-delete')).click()
  await ada.locator('.v-dialog .v-btn--variant-flat').last().click()
  await expect(ada.locator(T0('concept-card-'))).toHaveCount(0, { timeout: 20_000 })

  await ada.goto(step('scripts', `?market=${market}`))
  await expect(ada.locator(T('scripts-no-concepts'))).toContainText('Add a concept first', {
    timeout: 30_000,
  })
  await expect(ada.locator(T('script-concept-missing'))).toBeVisible()
  await expect(ada.locator(T('script-send'))).toBeDisabled()
  await expect(ada.locator(T('script-editor'))).toContainText(
    'Choose a concept before you send this script.',
  )
  await shots(ada, 'p2-no-concept')
  await ada.locator(T0('rail-add-')).first().click()
  await expect(ada.locator(T('script-concept-none'))).toBeVisible()
  await shots(ada, 'p2-picker-none')
  await ada.locator(T('script-concept-to-step4')).click()
  await expect(ada).toHaveURL(new RegExp(`strategy/concepts\\?.*market=${market}`))
})

test('the creator reads "The idea" at the top of the script, with nothing of the agency’s own notes', async ({
  browser,
}) => {
  const oskar = await person(browser, { viewport: PHONE })
  await signInMain(oskar, 'oskar@pl32-walk.local')
  const got = oskar.waitForResponse((r) => /\/api\/.*\/brief$/.test(new URL(r.url()).pathname))
  await oskar.goto(`/creator/assignments/${ids().oskar.assignment}/brief`)
  const body = (await (await got).json()) as { data: { scripts: { idea: object | null }[] } }
  expect(Object.keys(body.data.scripts[0]!.idea!).sort()).toEqual([
    'angle',
    'format_visual',
    'title',
  ])
  const idea = oskar.locator(T('brief-script-idea')).first()
  await expect(idea).toContainText('Dinner in ten minutes', { timeout: 30_000 })
  await idea.scrollIntoViewIfNeeded()
  await shot(oskar, 'p2-creator-idea-390')
  await oskar.setViewportSize(WIDE)
  await idea.scrollIntoViewIfNeeded()
  await shot(oskar, 'p2-creator-idea-1440')
})
