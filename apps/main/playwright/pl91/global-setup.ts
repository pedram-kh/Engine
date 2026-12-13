import { execSync } from 'node:child_process'
import { writeFileSync } from 'node:fs'

import { E2E_PASSWORD } from '../pl71/kit'
import { API_DIR, DB, IDS, apiEnv, php } from './kit'

/**
 * PL-9.1, global setup. THROWAWAY DATABASE ONLY: it refuses the databases named `catalyst` and `catalyst_demo`, prints the name it works
 * in, then runs `migrate:fresh` and `walk:seed-pl8 --without-batch --ai-waves` there: the PL-8 world, and the invented brand "Oatvane" with
 * its five waves, plus one brand that told us nothing. No limit is set and no run is made. The ids go to /tmp/pl91/ids.json.
 */
export default async function globalSetup(): Promise<void> {
  if (!process.env.TEST_HELPERS_TOKEN)
    throw new Error(
      'TEST_HELPERS_TOKEN is required (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  console.log(`[pl91 e2e] database: ${DB}`)
  const env = apiEnv()
  console.log(`[pl91 e2e] migrate:fresh on ${DB}`)
  execSync('php artisan migrate:fresh --force', { cwd: API_DIR, stdio: 'inherit', env })
  console.log(`[pl91 e2e] walk:seed-pl8 --without-batch --ai-waves on ${DB}`)
  execSync(
    `php -d memory_limit=1G artisan walk:seed-pl8 '${E2E_PASSWORD}' --without-batch --ai-waves`,
    { cwd: API_DIR, stdio: ['ignore', 'ignore', 'inherit'], env },
  )

  const got = JSON.parse(
    php(`
$a = \\App\\Modules\\Agencies\\Models\\Agency::query()->where('slug', 'pl32-walk-agency-a')->firstOrFail();
$b = \\App\\Modules\\Brands\\Models\\Brand::query()->where('agency_id', $a->id)->where('name', 'Oatvane')->firstOrFail();
$admin = \\App\\Modules\\Identity\\Models\\User::query()->where('email', 'admin@pl32-walk.local')->firstOrFail();
$silent = \\App\\Modules\\Brands\\Models\\Brand::factory()->forAgency($a->id)->create(['name' => 'Silent Brand', 'slug' => 'pl91-silent', 'description' => null, 'industry' => null, 'website_url' => null]);
\\Illuminate\\Support\\Facades\\Artisan::call('cache:clear');
$s = (new \\Database\\Seeders\\Pl73WalkSeeder)->emptyWave($a, $silent, $admin, "/api/v1/agencies/{$a->ulid}/editing", 'Silent wave', 'Silent campaign')['wave'];
\\Laravel\\Pennant\\Feature::activate('ai_enabled');
$w = \\Illuminate\\Support\\Facades\\DB::table('waves')->where('brand_id', $b->id)->orderBy('id')->pluck('ulid')->all();
echo 'OUT='.json_encode(['agency' => $a->ulid, 'brand' => $b->ulid, 'silent' => $silent->ulid, 'silentWave' => $s->ulid, 'waves' => $w,
    'key' => app(\\App\\Modules\\Portal\\Services\\BrandPortalAddress::class)->find($b)?->public_key]).PHP_EOL;
`),
  ) as { waves: string[] }
  if (got.waves.length !== 5)
    throw new Error(`expected the five AI waves, found ${got.waves.length}`)
  writeFileSync(IDS, JSON.stringify(got))
}
