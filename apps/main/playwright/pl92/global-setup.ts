import { execSync } from 'node:child_process'
import { writeFileSync } from 'node:fs'

import { E2E_PASSWORD } from '../pl71/kit'
import { API_DIR, apiEnv, DB, php } from '../pl91/kit'
import { IDS } from './kit'

/**
 * PL-9.2, global setup. THROWAWAY DATABASE ONLY (`pl91/kit.ts` refuses the databases named `catalyst` and `catalyst_demo`): it prints the
 * name it works in, then runs `migrate:fresh` and the walk's seed with Oatvane's twelve waves. No limit is set and no run is made.
 */
export default async function globalSetup(): Promise<void> {
  if (!process.env.TEST_HELPERS_TOKEN)
    throw new Error(
      'TEST_HELPERS_TOKEN is required (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  console.log(
    `[pl92 e2e] database: ${DB}; migrate:fresh, then walk:seed-pl8 --ai-waves --ai-scripts`,
  )
  const env = apiEnv()
  execSync('php artisan migrate:fresh --force', { cwd: API_DIR, stdio: 'inherit', env })
  execSync(
    `php -d memory_limit=1G artisan walk:seed-pl8 '${E2E_PASSWORD}' --without-batch --ai-waves --ai-scripts`,
    { cwd: API_DIR, stdio: ['ignore', 'ignore', 'inherit'], env },
  )
  const got = php(`
use Illuminate\\Support\\Facades\\DB;
$a = DB::table('agencies')->where('slug', 'pl32-walk-agency-a')->first();
$b = \\App\\Modules\\Brands\\Models\\Brand::query()->where('agency_id', $a->id)->where('name', 'Oatvane')->firstOrFail();
$out = [];
foreach (DB::table('waves')->where('brand_id', $b->id)->orderBy('id')->get() as $i => $w) {
  $script = DB::table('wave_scripts')->where('wave_id', $w->id)->value('ulid');
  $slot = DB::table('wave_creators')->where('wave_id', $w->id)->first();
  $out[] = ['id' => $w->ulid, 'market' => DB::table('wave_markets')->where('wave_id', $w->id)->value('ulid'), 'slot' => $slot?->ulid, 'script' => $script];
}
$olga = DB::table('users')->where('email', 'like', 'oat-olga@%')->first();
$task = DB::table('campaign_assignments')->where('creator_id', DB::table('creators')->where('user_id', $olga->id)->value('id'))->value('ulid');
\\Laravel\\Pennant\\Feature::activate('ai_enabled');
echo 'OUT='.json_encode(['agency' => $a->ulid, 'brand' => $b->ulid, 'waves' => $out, 'olga' => $olga->email, 'assignment' => $task,
    'key' => app(\\App\\Modules\\Portal\\Services\\BrandPortalAddress::class)->find($b)?->public_key]).PHP_EOL;
`)
  const waves = (JSON.parse(got) as { waves: unknown[] }).waves.length
  if (waves !== 12) throw new Error(`expected Oatvane's twelve waves, found ${waves}`)
  writeFileSync(IDS, got)
}
