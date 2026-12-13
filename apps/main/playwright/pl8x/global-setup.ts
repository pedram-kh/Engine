import { execSync } from 'node:child_process'
import { mkdirSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import { E2E_PASSWORD } from '../pl71/kit'

/**
 * PL-8X progress check, global setup. THROWAWAY DATABASE ONLY: it refuses the databases named `catalyst` and `catalyst_demo`, prints the
 * name it works in, then runs `migrate:fresh` and `walk:seed-pl8 --without-batch --progress-wave` there: the PL-8 world without a batch,
 * and "Progress Wave" (Strategy finished, one creator, three ads in the agency's first review, no round). Ids go to /tmp/pl8x/ids.json.
 */
const DB = process.env.DB_DATABASE ?? ''

export default async function globalSetup(): Promise<void> {
  if (DB === '' || DB === 'catalyst' || DB === 'catalyst_demo')
    throw new Error(`Refusing to run migrate:fresh against the database named "${DB}".`)
  if (!process.env.TEST_HELPERS_TOKEN)
    throw new Error(
      'TEST_HELPERS_TOKEN is required (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  console.log(`[pl8x e2e] database: ${DB}`)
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
  console.log(`[pl8x e2e] migrate:fresh on ${DB}`)
  execSync('php artisan migrate:fresh --force', { cwd, stdio: 'inherit', env })
  console.log(`[pl8x e2e] walk:seed-pl8 --without-batch --progress-wave on ${DB}`)
  execSync(
    `php -d memory_limit=1G artisan walk:seed-pl8 '${E2E_PASSWORD}' --without-batch --progress-wave`,
    { cwd, stdio: ['ignore', 'ignore', 'inherit'], env },
  )

  mkdirSync('/tmp/pl8x', { recursive: true })
  writeFileSync(
    '/tmp/pl8x/ids.php',
    `<?php
$a = \\App\\Modules\\Agencies\\Models\\Agency::query()->where('slug', 'pl32-walk-agency-a')->firstOrFail();
$b = \\App\\Modules\\Brands\\Models\\Brand::query()->where('agency_id', $a->id)->where('name', 'Bolt Food')->firstOrFail();
$w = \\Illuminate\\Support\\Facades\\DB::table('waves')->where('agency_id', $a->id)->where('name', 'Progress Wave')->first(['id', 'ulid']);
$job = \\Illuminate\\Support\\Facades\\DB::table('editing_jobs')
    ->join('handoff_briefs', 'handoff_briefs.id', '=', 'editing_jobs.brief_id')
    ->where('handoff_briefs.wave_id', $w->id)->value('editing_jobs.ulid');
$key = app(\\App\\Modules\\Portal\\Services\\BrandPortalAddress::class)->find($b)?->public_key;
echo 'IDS='.json_encode(['agency' => $a->ulid, 'bolt' => $b->ulid, 'wave' => $w->ulid, 'job' => $job, 'key' => $key]).PHP_EOL;
`,
  )
  const out = execSync(`php artisan tinker --execute="include '/tmp/pl8x/ids.php';"`, {
    cwd,
    env,
    encoding: 'utf8',
  })
  const line = out.split('\n').find((l) => l.startsWith('IDS='))
  if (line === undefined) throw new Error('could not read the seeded ids')
  const got = JSON.parse(line.slice(4)) as Record<string, string | null>
  for (const [k, v] of Object.entries(got))
    if (!v) throw new Error(`the seeded id "${k}" is missing`)
  writeFileSync('/tmp/pl8x/ids.json', line.slice(4))
}
