<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\GuideWalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Support\OnboardingScenes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * The picture guide, stage 05 ("Creators and scripts"): the seeder's step "scripts" (Database\Seeders\Guide\GuideStage05). The set-up
 * is GuideWalkSeederTest.php's, under names of this file's own (its helper functions are global). The store is faked as in the PL-7.3
 * walk seeder's test.
 */

function guide05Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function guide05PutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) === 1) {
        guide05Store()->putPart($m[2], (int) $m[1], $bytes);
    }
}

function guide05Seed(string $until): void
{
    GuideWalkSeeder::$until = $until;
    try {
        Artisan::call('db:seed', ['--class' => GuideWalkSeeder::class, '--no-interaction' => true]);
    } finally {
        GuideWalkSeeder::$until = 'batch';
    }
}

/** The example's wave "Oatvane Spring". */
function guide05Wave(): Wave
{
    return Wave::query()->withoutGlobalScopes()->where('name', GuideWalkSeeder::WAVE)->firstOrFail();
}

/** The creator id of an invented person of the example, by the local part of the e-mail address (mira, lena). */
function guide05Creator(string $who): int
{
    $user = User::query()->where('email', $who.'@guide.example.test')->value('id');

    return (int) DB::table('creators')->where('user_id', $user)->value('id');
}

/**
 * The wave's places in Slovakia, in the order they joined the wave: creator, slot code and persona (as an index into the wave's
 * personas, 0 = the first).
 *
 * @return list<array{creator: int, code: string, persona: int}>
 */
function guide05Slots(Wave $wave): array
{
    $sk = DB::table('wave_markets')->where('wave_id', $wave->id)->where('code', 'SK')->value('id');
    // Each persona's place among the wave's personas, by its id.
    $index = [];
    foreach (DB::table('wave_personas')->where('wave_id', $wave->id)->orderBy('id')->pluck('id') as $i => $id) {
        $index[(int) $id] = (int) $i;
    }

    return array_values(DB::table('wave_creators')->where('wave_id', $wave->id)->where('market_id', $sk)->orderBy('id')->get()
        ->map(static fn (object $row): array => [
            'creator' => (int) $row->creator_id,
            'code' => (string) $row->slot_code,
            'persona' => $index[(int) $row->persona_id] ?? -1,
        ])->all());
}

/**
 * One creator's scripts in the wave: how many are live, how many archived, and each one's lines.
 *
 * @return array{live: int, archived: int, lines: list<int>}
 */
function guide05Scripts(Wave $wave, int $creator): array
{
    $scripts = DB::table('wave_scripts')->where('wave_id', $wave->id)->where('creator_id', $creator)->orderBy('id')->get();

    return [
        'live' => $scripts->whereNull('archived_at')->count(),
        'archived' => $scripts->whereNotNull('archived_at')->count(),
        'lines' => array_values($scripts->map(static fn (object $s): int => DB::table('wave_script_lines')->where('script_id', $s->id)->count())->all()),
    ];
}

/** The languages of the spoken text of a creator's hooks, sorted and unique. @return list<string> */
function guide05HookLanguages(int $creator): array
{
    $scripts = DB::table('wave_scripts')->where('creator_id', $creator)->pluck('id');
    $hooks = DB::table('wave_script_hooks')->whereIn('script_id', $scripts)->pluck('id');

    return DB::table('wave_script_hook_texts')->whereIn('hook_id', $hooks)->where('field', 'audio')->orderBy('language')->pluck('language')
        ->unique()->values()->all();
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    guide05Store(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => guide05PutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        guide05PutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    GuideWalkSeeder::$until = 'batch';
});

it('puts Mira first and Lena second in Slovakia, each for a persona of her own, and both have accepted', function (): void {
    guide05Seed('shared');
    $wave = guide05Wave();
    $mira = guide05Creator('mira');
    $lena = guide05Creator('lena');
    // Before the step: nobody is in the wave yet, and the ids say so.
    expect(guide05Slots($wave))->toBe([])
        ->and(GuideWalkSeeder::ids())->toMatchArray(['lena_slot' => null, 'lena_archived' => null]);

    guide05Seed('scripts');
    // Mira's place is the wave's first (slotOf() and the pilots rely on it), for SK1; Lena's the second, for SK2.
    expect(guide05Slots($wave))->toBe([
        ['creator' => $mira, 'code' => 'SK-C1', 'persona' => 0],
        ['creator' => $lena, 'code' => 'SK-C2', 'persona' => 1],
    ])
        ->and(DB::table('wave_creators')->where('ulid', GuideWalkSeeder::ids()['slot'])->value('creator_id'))->toBe($mira)
        ->and(DB::table('wave_creators')->where('ulid', GuideWalkSeeder::ids()['lena_slot'])->value('creator_id'))->toBe($lena);

    $status = static fn (int $creator): AssignmentStatus => CampaignAssignment::query()->withoutGlobalScopes()
        ->where('campaign_id', $wave->campaign_id)->where('creator_id', $creator)->firstOrFail()->status;
    expect($status($mira))->toBe(AssignmentStatus::Contracted)
        ->and($status($lena))->toBe(AssignmentStatus::Contracted);
});

it('writes Mira\'s script and archives the one Ada started for Lena, so Lena has no live script', function (): void {
    guide05Seed('scripts');
    $wave = guide05Wave();
    $mira = guide05Creator('mira');
    $lena = guide05Creator('lena');

    // Mira: one live script with four lines, in English and Slovak (positive control for Lena's lines below).
    expect(guide05Scripts($wave, $mira))->toBe(['live' => 1, 'archived' => 0, 'lines' => [4]])
        ->and(guide05HookLanguages($mira))->toBe(['en', 'sk'])
        // The wave's first script is Mira's (GuideWalkSeederTest reads the first row).
        ->and((int) DB::table('wave_scripts')->orderBy('id')->value('creator_id'))->toBe($mira)
        ->and(DB::table('wave_scripts')->where('ulid', GuideWalkSeeder::ids()['script'])->value('creator_id'))->toBe($mira);

    // Lena: one script, archived, with one line, in English only; none live.
    expect(guide05Scripts($wave, $lena))->toBe(['live' => 0, 'archived' => 1, 'lines' => [1]])
        ->and(guide05HookLanguages($lena))->toBe(['en'])
        ->and(DB::table('wave_scripts')->where('ulid', GuideWalkSeeder::ids()['lena_archived'])->value('creator_id'))->toBe($lena)
        ->and(DB::table('wave_scripts')->where('ulid', GuideWalkSeeder::ids()['lena_archived'])->value('archived_at'))->not->toBeNull()
        // Every text of the step is a person's (no AI mark): one count over both creators' lines, which do exist.
        ->and(DB::table('wave_script_line_texts')->count())->toBe(9)
        ->and(DB::table('wave_script_line_texts')->where('origin', '!=', 'manual')->count())->toBe(0);
});

it('moves nothing when the step is run again', function (): void {
    guide05Seed('scripts');
    $count = static fn (): array => [
        'creators' => DB::table('wave_creators')->count(),
        'scripts' => DB::table('wave_scripts')->count(),
        'lines' => DB::table('wave_script_lines')->count(),
        'assignments' => DB::table('campaign_assignments')->count(),
    ];
    $before = $count();
    $ids = GuideWalkSeeder::ids();

    guide05Seed('scripts');
    expect($before)->toBe(['creators' => 2, 'scripts' => 2, 'lines' => 5, 'assignments' => $before['assignments']])
        ->and($count())->toBe($before)
        ->and(GuideWalkSeeder::ids())->toBe($ids);
});
