import { execSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import {
  API,
  ADMIN,
  Agent,
  FLAGS5,
  MAIN,
  MANAGER,
  PASSWORD,
  STAFF,
  allFlags,
  creatorEmail,
  setFlag,
  type Ids,
} from '../pl61/kit'

export {
  API,
  ADMIN,
  Agent,
  FLAGS5,
  MAIN,
  MANAGER,
  PASSWORD,
  STAFF,
  allFlags,
  creatorEmail,
  setFlag,
}

export function ids(): Ids {
  return JSON.parse(readFileSync('/tmp/pl62/ids.json', 'utf8')) as Ids
}

export const strategyBase = (i: Ids) =>
  `/agencies/${i.agency}/brands/${i.bolt}/waves/${i.wave}/strategy`

const DB = process.env.DB_DATABASE ?? 'pl62_e2e'
const API_DIR = fileURLToPath(new URL('../../../api', import.meta.url))

/** Run a small PHP script in the throwaway database (never `catalyst`) and return what it printed after `OUT=`. */
export function tinker(code: string, env: Record<string, string> = {}): string {
  if (DB === 'catalyst') throw new Error('Refusing to touch the database named "catalyst".')
  writeFileSync('/tmp/pl62/script.php', `<?php\n${code}\n`)
  const out = execSync(`php artisan tinker --execute="include '/tmp/pl62/script.php';"`, {
    cwd: API_DIR,
    encoding: 'utf8',
    env: { ...process.env, APP_ENV: 'local', CACHE_STORE: 'array', DB_DATABASE: DB, ...env },
  })
  return (
    out
      .split('\n')
      .find((l) => l.startsWith('OUT='))
      ?.slice(4) ?? ''
  )
}

const HEAD = `
use App\\Modules\\Brands\\Models\\Brand;
use App\\Modules\\Campaigns\\Enums\\AssignmentStatus;
use App\\Modules\\Campaigns\\Models\\Campaign;
use App\\Modules\\Campaigns\\Models\\CampaignAssignment;
use App\\Modules\\Creators\\Features\\CampaignBrandExclusivityEnabled;
use App\\Modules\\Creators\\Models\\Creator;
use App\\Modules\\Waves\\Models\\Wave;
use Illuminate\\Support\\Facades\\DB;
use Laravel\\Pennant\\Feature;
`

/** Another brand's campaign that holds `first` exclusively against the wave's brand; `ends` null = no end date. Returns the campaign id. */
export function placeHold(first: string, ends: string | null): string {
  return tinker(
    `${HEAD}
Feature::activate(CampaignBrandExclusivityEnabled::NAME);
$creator = Creator::query()->withoutGlobalScopes()->where('display_name', 'like', getenv('P62_FIRST').'%')->firstOrFail();
$wave = Wave::query()->where('name', 'Scripts Wave 1')->firstOrFail();
$brand = Brand::query()->withoutGlobalScopes()->findOrFail($wave->brand_id);
$other = Brand::factory()->forAgency($wave->agency_id)->createOne();
$ends = getenv('P62_ENDS') === 'none' ? null : getenv('P62_ENDS');
$campaign = Campaign::factory()->blocking([$brand], $ends)->createOne(['agency_id' => $wave->agency_id, 'brand_id' => $other->id]);
CampaignAssignment::factory()->createOne(['campaign_id' => $campaign->id, 'creator_id' => $creator->id, 'status' => AssignmentStatus::Accepted]);
echo 'OUT='.$campaign->id.PHP_EOL;`,
    { P62_FIRST: first, P62_ENDS: ends ?? 'none' },
  )
}

export function releaseHold(id: string): void {
  tinker(
    `${HEAD}
DB::table('campaign_assignments')->where('campaign_id', (int) getenv('P62_ID'))->delete();
DB::table('campaigns')->where('id', (int) getenv('P62_ID'))->delete();
echo 'OUT=ok'.PHP_EOL;`,
    { P62_ID: id },
  )
}

export function moveHoldEnd(id: string, ends: string): void {
  tinker(
    `${HEAD}
DB::table('campaigns')->where('id', (int) getenv('P62_ID'))->update(['exclusivity_ends_on' => getenv('P62_ENDS')]);
echo 'OUT=ok'.PHP_EOL;`,
    { P62_ID: id, P62_ENDS: ends },
  )
}
