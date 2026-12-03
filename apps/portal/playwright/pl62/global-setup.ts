import { execSync } from 'node:child_process'
import { mkdirSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

/**
 * PL-6.2 checks, global setup. THROWAWAY DATABASE ONLY: it refuses the database named `catalyst`, prints the name it works in, then runs
 * `migrate:fresh` and seeds `Pl62WalkSeeder` there. The seeder switches the five flags on there; the spec switches single flags off and on again through the test helpers.
 */
const DB = process.env.DB_DATABASE ?? 'pl62_e2e'

export default async function globalSetup(): Promise<void> {
  if (DB === 'catalyst')
    throw new Error('Refusing to run migrate:fresh against the database named "catalyst".')
  if (!process.env.TEST_HELPERS_TOKEN)
    throw new Error(
      'TEST_HELPERS_TOKEN is required (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  console.log(`[pl62 e2e] database: ${DB}`)
  const cwd = fileURLToPath(new URL('../../../api', import.meta.url))
  const env = {
    ...process.env,
    APP_ENV: 'local',
    CACHE_STORE: 'array',
    DB_DATABASE: DB,
    // PL62_MEDIA=s3 uses the dev object store (MinIO): a browser upload can only really work there (A5).
    MEDIA_DISK_DRIVER: process.env.PL62_MEDIA === 's3' ? '' : 'local',
    BCRYPT_ROUNDS: '4',
  }
  console.log(`[pl62 e2e] migrate:fresh on ${DB}`)
  execSync('php artisan migrate:fresh --force', { cwd, stdio: 'inherit', env })
  console.log(`[pl62 e2e] seeding Pl62WalkSeeder on ${DB}`)
  execSync("php artisan db:seed --class='Database\\Seeders\\Pl62WalkSeeder' --force", {
    cwd,
    stdio: 'inherit',
    env,
  })

  // The ids the specs need (generated at seed time): read through tinker from a small script, written to a file the specs read.
  mkdirSync('/tmp/pl62', { recursive: true })
  writeFileSync(
    '/tmp/pl62/ids.php',
    `<?php
$a = \\App\\Modules\\Agencies\\Models\\Agency::query()->where('slug', 'pl32-walk-agency-a')->firstOrFail();
$b = \\App\\Modules\\Brands\\Models\\Brand::query()->where('agency_id', $a->id)->get()->keyBy('name');
$w = \\App\\Modules\\Waves\\Models\\Wave::query()->get()->keyBy('name');
$c = \\App\\Modules\\Campaigns\\Models\\Campaign::query()->withoutGlobalScopes()->get()->keyBy('name');
$cr = \\App\\Modules\\Creators\\Models\\Creator::query()->withoutGlobalScopes()->get()->mapWithKeys(fn ($x) => [explode(' ', (string) $x->display_name)[0] => $x->ulid]);
echo 'IDS='.json_encode(['agency' => $a->ulid, 'bolt' => $b['Bolt Food']->ulid, 'wave' => $w['Scripts Wave 1']->ulid, 'waveCampaign' => $c['Bolt Scripts Campaign']->ulid, 'normalCampaign' => $c['Fresko spring']->ulid, 'creators' => $cr]).PHP_EOL;
`,
  )
  const out = execSync(`php artisan tinker --execute="include '/tmp/pl62/ids.php';"`, {
    cwd,
    env,
    encoding: 'utf8',
  })
  const line = out.split('\n').find((l) => l.startsWith('IDS='))
  if (line === undefined) throw new Error('could not read the seeded ids')
  writeFileSync('/tmp/pl62/ids.json', line.slice(4))
}
