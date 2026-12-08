import { execSync } from 'node:child_process'
import { mkdirSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import { E2E_PASSWORD } from './kit'

/**
 * PL-7.1 checks, global setup. THROWAWAY DATABASE ONLY: it refuses the databases named `catalyst` and `catalyst_demo`, prints the name it
 * works in, then runs `migrate:fresh` and `walk:seed-pl71` there (the PL-6X.2 walk underneath, then the three editors, the jobs, the
 * spec and the brand kit; the flags are switched on in this database only). The ids the specs need are written to /tmp/pl71/ids.json.
 */
const DB = process.env.DB_DATABASE ?? 'pl71_e2e'

export default async function globalSetup(): Promise<void> {
  if (DB === 'catalyst' || DB === 'catalyst_demo')
    throw new Error(`Refusing to run migrate:fresh against the database named "${DB}".`)
  if (!process.env.TEST_HELPERS_TOKEN)
    throw new Error(
      'TEST_HELPERS_TOKEN is required (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  console.log(`[pl71 e2e] database: ${DB}`)
  const cwd = fileURLToPath(new URL('../../../api', import.meta.url))
  const env = {
    ...process.env,
    APP_ENV: 'local',
    CACHE_STORE: 'array',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    DB_DATABASE: DB,
    // The brand kit's files go to a real object store (MinIO); AWS_* come from the caller.
    MEDIA_DISK_DRIVER: 's3',
    AWS_USE_PATH_STYLE_ENDPOINT: 'true',
    BCRYPT_ROUNDS: '4',
  }
  console.log(`[pl71 e2e] migrate:fresh on ${DB}`)
  execSync('php artisan migrate:fresh --force', { cwd, stdio: 'inherit', env })
  console.log(`[pl71 e2e] walk:seed-pl71 on ${DB} (the E2E-only test password)`)
  execSync(`php -d memory_limit=1G artisan walk:seed-pl71 '${E2E_PASSWORD}'`, {
    cwd,
    stdio: ['ignore', 'ignore', 'inherit'],
    env,
  })

  mkdirSync('/tmp/pl71', { recursive: true })
  writeFileSync(
    '/tmp/pl71/ids.php',
    `<?php
$agency = fn (string $slug) => \\App\\Modules\\Agencies\\Models\\Agency::query()->where('slug', $slug)->firstOrFail()->ulid;
$user = fn (string $email) => \\App\\Modules\\Identity\\Models\\User::query()->where('email', $email)->firstOrFail()->ulid;
$job = function (string $email) {
    $u = \\App\\Modules\\Identity\\Models\\User::query()->where('email', $email)->firstOrFail();
    return \\Illuminate\\Support\\Facades\\DB::table('editing_jobs')
        ->join('handoff_briefs', 'handoff_briefs.id', '=', 'editing_jobs.brief_id')
        ->join('wave_creators', 'wave_creators.id', '=', 'handoff_briefs.wave_creator_id')
        ->join('creators', 'creators.id', '=', 'wave_creators.creator_id')
        ->where('creators.user_id', $u->id)->orderBy('editing_jobs.id')->value('editing_jobs.ulid');
};
$hanaJob = $job('hana@pl32-walk.local');
$wave = \\Illuminate\\Support\\Facades\\DB::table('waves')
    ->where('id', \\Illuminate\\Support\\Facades\\DB::table('editing_jobs')->where('ulid', $hanaJob)->value('wave_id'))
    ->first(['ulid', 'brand_id', 'campaign_id']);
echo 'IDS='.json_encode([
    'agencyA' => $agency('pl32-walk-agency-a'),
    'agencyB' => $agency('pl32-walk-agency-b'),
    'edna' => $user('edna@pl71-walk.example.test'),
    'eli' => $user('eli@pl71-walk.example.test'),
    'ava' => $user('ava@pl71-walk.example.test'),
    'manager' => $user('manager@pl32-walk.local'),
    'staff' => $user('staff@pl32-walk.local'),
    'bea' => $user('admin@pl32-walk-b.local'),
    'filipJob' => $job('filip@pl32-walk.local'),
    'hanaJob' => $hanaJob,
    'brand' => \\Illuminate\\Support\\Facades\\DB::table('brands')->where('id', $wave->brand_id)->value('ulid'),
    'wave' => $wave->ulid,
    'campaign' => \\Illuminate\\Support\\Facades\\DB::table('campaigns')->where('id', $wave->campaign_id)->value('ulid'),
]).PHP_EOL;
`,
  )
  const out = execSync(`php artisan tinker --execute="include '/tmp/pl71/ids.php';"`, {
    cwd,
    env,
    encoding: 'utf8',
  })
  const line = out.split('\n').find((l) => l.startsWith('IDS='))
  if (line === undefined) throw new Error('could not read the seeded ids')
  writeFileSync('/tmp/pl71/ids.json', line.slice(4))
}
