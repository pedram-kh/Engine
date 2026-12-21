import { execSync } from 'node:child_process'
import { mkdirSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import { E2E_PASSWORD } from '../pl71/kit'

/**
 * Staging walk build, global setup. THROWAWAY DATABASE ONLY: the name must end in `_e2e` or `_test`; it is printed before anything runs.
 * World: `walk:seed-pl8 --without-batch` (the walk's agency, brand, creators, editors and client people), and two things the walk met:
 * "Review Wave 2" goes live tomorrow with no dates chosen (its usual dates have passed), and Oskar lives in Madrid.
 */
const DB = process.env.DB_DATABASE ?? ''

export default async function globalSetup(): Promise<void> {
  if (!/_(e2e|test)$/.test(DB))
    throw new Error(`Refusing to run migrate:fresh against the database named "${DB}".`)
  if (!process.env.TEST_HELPERS_TOKEN) throw new Error('TEST_HELPERS_TOKEN is required.')
  console.log(`[sw1 e2e] database: ${DB}`)
  const cwd = fileURLToPath(new URL('../../../api', import.meta.url))
  const env = {
    ...process.env,
    APP_ENV: 'local',
    CACHE_STORE: 'array',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    DB_DATABASE: DB,
    MEDIA_DISK_DRIVER: 's3',
    AWS_USE_PATH_STYLE_ENDPOINT: 'true',
    BCRYPT_ROUNDS: '4',
  }
  execSync('php artisan migrate:fresh --force', { cwd, stdio: 'ignore', env })
  execSync(`php -d memory_limit=1G artisan walk:seed-pl8 '${E2E_PASSWORD}' --without-batch`, {
    cwd,
    stdio: ['ignore', 'ignore', 'inherit'],
    env,
  })
  mkdirSync('/tmp/sw1', { recursive: true })
  writeFileSync(
    '/tmp/sw1/ids.php',
    `<?php
use Illuminate\\Support\\Facades\\DB;
if (DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')) { echo 'WRONG DATABASE'.PHP_EOL; return; }
$a = \\App\\Modules\\Agencies\\Models\\Agency::query()->where('slug', 'pl32-walk-agency-a')->firstOrFail();
$b = \\App\\Modules\\Brands\\Models\\Brand::query()->where('agency_id', $a->id)->where('name', 'Bolt Food')->firstOrFail();
$wave = fn (string $n) => DB::table('waves')->where('agency_id', $a->id)->where('name', $n)->value('ulid');
DB::table('waves')->where('agency_id', $a->id)->where('name', 'Review Wave 2')->update(['go_live_on' => now()->addDay()->toDateString()]);
DB::table('wave_handoff_settings')->where('wave_id', DB::table('waves')->where('agency_id', $a->id)->where('name', 'Review Wave 2')->value('id'))->delete();
DB::table('users')->where('email', 'oskar@pl32-walk.local')->update(['timezone' => 'Europe/Madrid']);
$brief = fn (string $n) => DB::table('handoff_briefs')->join('creators', 'creators.id', '=', 'handoff_briefs.creator_id')
    ->join('campaign_assignments', 'campaign_assignments.id', '=', 'handoff_briefs.assignment_id')
    ->join('wave_creators', 'wave_creators.id', '=', 'handoff_briefs.wave_creator_id')
    ->where('creators.display_name', 'like', $n.'%')
    ->first(['creators.ulid as creator', 'campaign_assignments.ulid as assignment', 'wave_creators.ulid as slot', 'handoff_briefs.upload_due_on as upload', 'handoff_briefs.sent_at as sent']);
$job = fn (string $n) => DB::table('editing_jobs')->join('handoff_briefs', 'handoff_briefs.id', '=', 'editing_jobs.brief_id')
    ->join('creators', 'creators.id', '=', 'handoff_briefs.creator_id')->where('creators.display_name', 'like', $n.'%')->value('editing_jobs.ulid');
echo 'IDS='.json_encode(['agency' => $a->ulid, 'bolt' => $b->ulid,
    'wave1' => $wave('Scripts Wave 1'), 'review' => $wave('Review Wave 2'),
    'oskar' => $brief('Oskar'), 'filipJob' => $job('Filip'), 'wandaJob' => $job('Wanda'),
    'key' => app(\\App\\Modules\\Portal\\Services\\BrandPortalAddress::class)->find($b)?->public_key]).PHP_EOL;
`,
  )
  const out = execSync(`php artisan tinker --execute="include '/tmp/sw1/ids.php';"`, {
    cwd,
    env,
    encoding: 'utf8',
  })
  const line = out.split('\n').find((l) => l.startsWith('IDS='))
  if (line === undefined) throw new Error('could not read the seeded ids')
  const got = JSON.parse(line.slice(4)) as Record<string, unknown>
  for (const [k, v] of Object.entries(got))
    if (!v) throw new Error(`the seeded id "${k}" is missing`)
  writeFileSync('/tmp/sw1/ids.json', line.slice(4))
}
