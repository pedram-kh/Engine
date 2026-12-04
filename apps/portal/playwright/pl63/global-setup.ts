import { execSync } from 'node:child_process'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

/**
 * PL-6.3 checks, global setup. THROWAWAY DATABASE ONLY: it refuses the database named `catalyst`, prints the name it works in, then runs
 * `migrate:fresh` and seeds `Pl63WalkSeeder` there. The seeder switches the five flags on there; the spec switches single flags off and on again through the test helpers.
 */
const DB = process.env.DB_DATABASE ?? 'pl63_e2e'

export default async function globalSetup(): Promise<void> {
  if (DB === 'catalyst')
    throw new Error('Refusing to run migrate:fresh against the database named "catalyst".')
  if (!process.env.TEST_HELPERS_TOKEN)
    throw new Error(
      'TEST_HELPERS_TOKEN is required (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  console.log(`[pl63 e2e] database: ${DB}`)
  const cwd = fileURLToPath(new URL('../../../api', import.meta.url))
  const env = {
    ...process.env,
    APP_ENV: 'local',
    CACHE_STORE: 'array',
    DB_DATABASE: DB,
    // The footage needs a real object store (MinIO): a browser upload cannot work on the local disk. AWS_* come from the caller.
    MEDIA_DISK_DRIVER: 's3',
    AWS_USE_PATH_STYLE_ENDPOINT: 'true',
    BCRYPT_ROUNDS: '4',
  }
  console.log(`[pl63 e2e] migrate:fresh on ${DB}`)
  execSync('php artisan migrate:fresh --force', { cwd, stdio: 'inherit', env })
  console.log(`[pl63 e2e] seeding Pl63WalkSeeder on ${DB}`)
  execSync("php artisan db:seed --class='Database\\Seeders\\Pl63WalkSeeder' --force", {
    cwd,
    stdio: 'inherit',
    env,
  })

  // The ids the specs need (generated at seed time): read through tinker from a small script, written to a file the specs read.
  mkdirSync('/tmp/pl63', { recursive: true })
  writeFileSync(
    '/tmp/pl63/ids.php',
    `<?php
$a = \\App\\Modules\\Agencies\\Models\\Agency::query()->where('slug', 'pl32-walk-agency-a')->firstOrFail();
$b = \\App\\Modules\\Brands\\Models\\Brand::query()->where('agency_id', $a->id)->get()->keyBy('name');
$w = \\App\\Modules\\Waves\\Models\\Wave::query()->get()->keyBy('name');
$c = \\App\\Modules\\Campaigns\\Models\\Campaign::query()->withoutGlobalScopes()->get()->keyBy('name');
$cr = \\App\\Modules\\Creators\\Models\\Creator::query()->withoutGlobalScopes()->get()->mapWithKeys(fn ($x) => [explode(' ', (string) $x->display_name)[0] => $x->ulid]);
echo 'IDS='.json_encode(['agency' => $a->ulid, 'bolt' => $b['Bolt Food']->ulid, 'wave' => $w['Scripts Wave 1']->ulid, 'waveCampaign' => $c['Bolt Scripts Campaign']->ulid, 'normalCampaign' => $c['Fresko spring']->ulid, 'creators' => $cr]).PHP_EOL;
`,
  )
  const out = execSync(`php artisan tinker --execute="include '/tmp/pl63/ids.php';"`, {
    cwd,
    env,
    encoding: 'utf8',
  })
  const line = out.split('\n').find((l) => l.startsWith('IDS='))
  if (line === undefined) throw new Error('could not read the seeded ids')
  writeFileSync('/tmp/pl63/ids.json', line.slice(4))

  // A file of more than one part (16 MiB): a real MP4 with zero padding after its last box. The interrupted upload needs several parts.
  const clip = readFileSync(`${cwd}/database/seeders/walk-media/pl63-clip-a.mp4`)
  writeFileSync('/tmp/pl63/big.mp4', Buffer.concat([clip, Buffer.alloc(40 * 1024 * 1024)]))
  writeFileSync('/tmp/pl63/not-a-video.txt', 'this is a text file, not a video\n')
}
