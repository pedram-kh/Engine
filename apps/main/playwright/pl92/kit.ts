import { mkdirSync, readFileSync } from 'node:fs'

import { expect, type Locator, type Page } from '@playwright/test'

import { T, worker } from '../pl91/kit'

export { noSidewaysScroll, php, setLimits, T, worker } from '../pl91/kit'

/** PL-9.2 browser specs: Oatvane's waves by their number, the steps of the dialog, and the pretend provider's marked answers. */
mkdirSync('/tmp/pl92', { recursive: true })
export const IDS = '/tmp/pl92/ids.json'

export interface WaveIds {
  id: string
  market: string
  slot: string | null
  script: string | null
}
export interface Ids {
  agency: string
  brand: string
  waves: WaveIds[]
  olga: string
  assignment: string
  key: string
}
export const ids = (): Ids => JSON.parse(readFileSync(IDS, 'utf8')) as Ids
/** "Oat 7" is `oat(7)`. */
export function oat(n: number): WaveIds {
  const wave = ids().waves[n - 1]
  if (wave === undefined) throw new Error(`no wave Oat ${n}`)
  return wave
}
export const step = (n: number, name: string, query = ''): string =>
  `/brands/${ids().brand}/waves/${oat(n).id}/strategy/${name}${query}`
export const waveApi = (n: number, path: string): string =>
  `/api/v1/agencies/${ids().agency}/brands/${ids().brand}/waves/${oat(n).id}/${path}`

/** A request as another tab of the same person would make it. Returns the status and the body. */
export async function call(
  page: Page,
  method: string,
  path: string,
  body?: unknown,
): Promise<{ status: number; body: unknown }> {
  return page.evaluate(
    async ([m, p, b]) => {
      await fetch('/sanctum/csrf-cookie')
      const token = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))
      const r = await fetch(p as string, {
        method: m as string,
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
        },
        ...(b === undefined ? {} : { body: JSON.stringify(b) }),
      })
      return { status: r.status, body: r.status === 204 ? null : ((await r.json()) as unknown) }
    },
    [method, path, body] as const,
  )
}

/** The next answer of the pretend provider carries this mark. */
export const marked = (mark: string): string =>
  `$ai->then(\\App\\Modules\\Ai\\Providers\\Fake\\FakeAiProvider::marked('${mark}'));`

/** Opens the dialog with this button; its card comes back. */
export async function openAsk(page: Page, button: string): Promise<Locator> {
  await page.locator(T(button)).click()
  const card = page.locator('.v-dialog .v-card').filter({ has: page.locator(T('ai-ask-title')) })
  await expect(card).toBeVisible()
  return card
}
export async function choose(page: Page, field: string, option: string | RegExp): Promise<void> {
  await page.locator(T(field)).click()
  await page.locator('.v-overlay--active .v-list-item').filter({ hasText: option }).first().click()
}
/** Asks, and lets the worker answer once. */
export async function submit(page: Page, line = ''): Promise<void> {
  await expect(page.locator(T('ai-ask-submit'))).toBeEnabled({ timeout: 15_000 })
  await page.locator(T('ai-ask-submit')).click()
  await expect(page.locator(T('ai-running'))).toBeVisible({ timeout: 15_000 })
  worker(line)
  await expect(page.locator(T('ai-running'))).toHaveCount(0, { timeout: 15_000 })
}
/** Asking is refused: the sentence stands in the dialog, which stays open until it is cancelled. */
export async function refusedWith(page: Page, sentence: string): Promise<void> {
  await expect(page.locator(T('ai-ask-submit'))).toBeEnabled({ timeout: 15_000 })
  await page.locator(T('ai-ask-submit')).click()
  await expect(page.locator(T('ai-ask-refused'))).toContainText(sentence)
}
export async function cancelAsk(page: Page): Promise<void> {
  await page.locator(T('ai-ask-cancel')).click()
  await expect(page.locator(T('ai-ask-title'))).toHaveCount(0)
}
/** Requests of this feature the page makes from now on. */
export function aiCalls(page: Page): { seen: string[]; stop: () => void } {
  const seen: string[] = []
  const listen = (r: { url: () => string }): void => {
    const path = new URL(r.url()).pathname
    if (path.startsWith('/api/') && /\/ai(\/|$)/.test(path)) seen.push(path)
  }
  page.on('request', listen)
  return { seen, stop: () => page.off('request', listen) }
}
