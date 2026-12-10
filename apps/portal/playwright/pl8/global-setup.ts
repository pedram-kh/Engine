import { execSync } from 'node:child_process'
import { mkdirSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import { PASSWORD } from '../pl51/kit'

/**
 * PL-8 portal checks, global setup. THROWAWAY DATABASE ONLY: it refuses the databases named `catalyst` and `catalyst_demo`, prints the
 * name it works in, then runs `migrate:fresh` and `walk:seed-pl8` there (the PL-7.3 walk underneath, then "Review Wave 2" sent to Bolt
 * Food's portal as a client batch, with real videos in the object store; client ad review is switched on in this database only). The
 * ids go to /tmp/pl8/ids.json. The database server and the object store come from the caller (`DB_*`, `AWS_*`).
 */
const DB = process.env.DB_DATABASE ?? 'pl8_e2e'

export default async function globalSetup(): Promise<void> {
  if (DB === 'catalyst' || DB === 'catalyst_demo')
    throw new Error(`Refusing to run migrate:fresh against the database named "${DB}".`)
  if (!process.env.TEST_HELPERS_TOKEN)
    throw new Error(
      'TEST_HELPERS_TOKEN is required (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  console.log(`[pl8 e2e] database: ${DB}`)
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
  console.log(`[pl8 e2e] migrate:fresh on ${DB}`)
  execSync('php artisan migrate:fresh --force', { cwd, stdio: 'inherit', env })
  console.log(`[pl8 e2e] walk:seed-pl8 on ${DB} (the E2E-only test password)`)
  execSync(`php -d memory_limit=1G artisan walk:seed-pl8 '${PASSWORD}'`, {
    cwd,
    stdio: ['ignore', 'ignore', 'inherit'],
    env,
  })

  mkdirSync('/tmp/pl8', { recursive: true })
  writeFileSync(
    '/tmp/pl8/ids.php',
    `<?php
$a = \\App\\Modules\\Agencies\\Models\\Agency::query()->where('slug', 'pl32-walk-agency-a')->firstOrFail();
$b = \\App\\Modules\\Brands\\Models\\Brand::query()->where('agency_id', $a->id)->where('name', 'Bolt Food')->firstOrFail();
$batch = \\Illuminate\\Support\\Facades\\DB::table('client_ad_batches')->orderBy('id')->first(['ulid', 'wave_id']);
$wave = \\Illuminate\\Support\\Facades\\DB::table('waves')->where('id', $batch->wave_id)->value('ulid');
$key = app(\\App\\Modules\\Portal\\Services\\BrandPortalAddress::class)->find($b)?->public_key;
echo 'IDS='.json_encode(['agency' => $a->ulid, 'bolt' => $b->ulid, 'key' => $key, 'batch' => $batch->ulid, 'wave' => $wave]).PHP_EOL;
`,
  )
  const out = execSync(`php artisan tinker --execute="include '/tmp/pl8/ids.php';"`, {
    cwd,
    env,
    encoding: 'utf8',
  })
  const line = out.split('\n').find((l) => l.startsWith('IDS='))
  if (line === undefined) throw new Error('could not read the seeded ids')
  const got = JSON.parse(line.slice(4)) as Record<string, string | null>
  for (const [k, v] of Object.entries(got))
    if (!v) throw new Error(`the seeded id "${k}" is missing`)
  writeFileSync('/tmp/pl8/ids.json', line.slice(4))
}
