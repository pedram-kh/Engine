import { exec, execSync } from 'node:child_process'
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'

import { expect, type Locator, type Page } from '@playwright/test'

/** PL-9.1 browser specs: the world's ids, the one-shot worker with the pretend provider, and the dialog's few steps. */
export const DB = process.env.DB_DATABASE ?? ''
if (DB === '' || DB === 'catalyst' || DB === 'catalyst_demo')
  throw new Error(`Refusing to work in the database named "${DB}".`)

export const API_DIR = fileURLToPath(new URL('../../../api', import.meta.url))
const DIR = '/tmp/pl91'
export const IDS = `${DIR}/ids.json`
mkdirSync(DIR, { recursive: true })

export function apiEnv(): NodeJS.ProcessEnv {
  return {
    ...process.env,
    APP_ENV: 'local',
    CACHE_STORE: 'database',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    DB_DATABASE: DB,
    MEDIA_DISK_DRIVER: 's3',
    AWS_USE_PATH_STYLE_ENDPOINT: 'true',
    BCRYPT_ROUNDS: '4',
    AI_PROVIDER: 'fake',
    AI_MODEL: '',
    AI_ANTHROPIC_API_KEY: '',
  }
}

export interface Ids {
  agency: string
  brand: string
  silent: string
  silentWave: string
  /** Oat 1 to Oat 6, in that order. */
  waves: [string, string, string, string, string, string]
  key: string
}
export const ids = (): Ids => JSON.parse(readFileSync(IDS, 'utf8')) as Ids

let n = 0
function script(code: string): string {
  const path = `${DIR}/run-${process.pid}-${++n}.php`
  writeFileSync(path, `<?php\n${code}\n`)
  return path
}
const tinker = (path: string): string => `php artisan tinker --execute="include '${path}';"`
function out(text: string): string {
  return (
    text
      .split('\n')
      .find((l) => l.startsWith('OUT='))
      ?.slice(4) ?? ''
  )
}

/** Runs a few lines of PHP against the throwaway database; what it prints as `OUT=…` comes back. */
export function php(code: string): string {
  return out(execSync(tinker(script(code)), { cwd: API_DIR, env: apiEnv(), encoding: 'utf8' }))
}

/**
 * The AI worker, once, with the pretend provider. `line` is PHP that puts answers in line first (`$ai` is the provider): a failure, a
 * refusal, a text that is too long. Without it the provider writes its sample texts.
 */
function workerScript(line: string): string {
  return script(`
use App\\Modules\\Ai\\Provider\\{AiAnswer, AiProvider, AiProviderFailure, AiRequest};
$ai = app(AiProvider::class);
if ($ai->name() !== 'fake') { throw new RuntimeException('the pretend provider only'); }
$sample = fn (AiRequest $r): array => json_decode((new \\App\\Modules\\Ai\\Providers\\Fake\\FakeAiProvider)->complete($r)->text, true);
${line}
\\Illuminate\\Support\\Facades\\Artisan::call('queue:work', ['connection' => 'database_ai', '--queue' => 'ai', '--once' => true, '--tries' => 1]);
`)
}
export function worker(line = ''): void {
  execSync(tinker(workerScript(line)), { cwd: API_DIR, env: apiEnv() })
}

/** The worker in the middle of its work: the provider does not answer before `finish()` is called. */
export function slowWorker(line = ''): { finish: () => Promise<void> } {
  const go = `${DIR}/go-${process.pid}-${++n}`
  rmSync(go, { force: true })
  const wait = `$hold = function () { for ($i = 0; $i < 600 && ! file_exists('${go}'); $i++) { usleep(100000); } };`
  const path = workerScript(
    `${wait}\n${line === '' ? '$ai->then(function (AiRequest $r) use ($hold, $sample) { $hold(); return json_encode($sample($r)); });' : line}`,
  )
  const done = promisify(exec)(tinker(path), { cwd: API_DIR, env: apiEnv() })
  return {
    finish: async () => {
      writeFileSync(go, '')
      await done
      if (existsSync(go)) rmSync(go)
    },
  }
}

/** The limits without the admin page (its own spec sets them there): cents, with a reason, by the product's own service. */
export function setLimits(cents: { platform?: number; agency?: number; run?: number }): void {
  const rows = Object.entries({
    Platform: cents.platform,
    AgencyDefault: cents.agency,
    Run: cents.run,
  }).filter(([, v]) => v !== undefined)
  php(`
$who = \\App\\Modules\\Identity\\Models\\User::query()->where('email', 'admin@pl32-walk.local')->firstOrFail();
${rows
  .map(
    ([scope, v]) =>
      `app(\\App\\Modules\\Ai\\Services\\AiLimits::class)->set(\\App\\Modules\\Ai\\Enums\\AiLimitScope::${scope}, null, \\App\\Modules\\Ai\\Services\\AiMoney::fromCents(${v}), $who, 'An amount for the browser spec.');`,
  )
  .join('\n')}`)
}

/** What was used this month, for the platform and for Agency A, as if earlier runs had cost it. */
export function setUsed(cents: number): void {
  php(`
$a = \\Illuminate\\Support\\Facades\\DB::table('agencies')->where('slug', 'pl32-walk-agency-a')->value('id');
foreach ([null, $a] as $id) {
  \\Illuminate\\Support\\Facades\\DB::table('ai_usage_months')->insertOrIgnore(['month' => now()->utc()->format('Y-m'), 'agency_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
  \\Illuminate\\Support\\Facades\\DB::table('ai_usage_months')->where('agency_id', $id)->update(['spent_micros' => ${cents} * 10000]);
}`)
}

export const T = (id: string): string => `[data-test="${id}"]`
export const uspsPath = (wave: number): string =>
  `/brands/${ids().brand}/waves/${ids().waves[wave - 1]}/strategy/usps`
export const matrixPath = (wave: number): string =>
  `/brands/${ids().brand}/waves/${ids().waves[wave - 1]}/strategy/matrix`

/** Opens a step and waits until it is drawn and the AI button knows what stands. */
export async function openStep(page: Page, path: string): Promise<void> {
  await page.goto(path)
  // One of the two, never both (PL-9.1 walk F8): the button on top, or the offer's on an empty matrix.
  await expect(page.locator(`${T('ai-ask')}, ${T('ai-offer-ask')}`)).toHaveCount(1, {
    timeout: 30_000,
  })
}
/** The dialog; `ready` waits until it has read the budget. */
export async function openDialog(page: Page): Promise<Locator> {
  await page.locator(T('ai-ask')).click()
  const card = page.locator('.v-dialog .v-card').filter({ has: page.locator(T('ai-ask-title')) })
  await expect(card).toBeVisible()
  return card
}
export async function ask(page: Page): Promise<void> {
  const card = await openDialog(page)
  await expect(card.locator(T('ai-ask-submit'))).toBeEnabled({ timeout: 15_000 })
  await card.locator(T('ai-ask-submit')).click()
  await expect(page.locator(T('ai-running'))).toBeVisible({ timeout: 15_000 })
  await expect(card).toHaveCount(0)
}

/** Nothing on the page may be wider than the window. */
export async function noSidewaysScroll(page: Page): Promise<void> {
  expect(
    await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth),
  ).toBeLessThanOrEqual(0)
}
