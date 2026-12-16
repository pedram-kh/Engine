<?php

declare(strict_types=1);

use Database\Seeders\GuideWalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Support\OnboardingScenes;
use Illuminate\Database\Query\Builder;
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
 * The picture guide, stage 10 ("Seeing the whole wave, and AI drafts"): the seeder's step "ai" (Database\Seeders\Guide\GuideStage10).
 * The set-up is GuideStage07Test.php's, under names of this file's own (helper functions are global). The AI is the pretend provider
 * (phpunit.xml: AI_PROVIDER=fake); the step works the AI's own queue itself, so every run here has ended before the step goes on.
 */

function guide10Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function guide10PutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) === 1) {
        guide10Store()->putPart($m[2], (int) $m[1], $bytes);
    }
}

function guide10Seed(string $until): void
{
    GuideWalkSeeder::$until = $until;
    try {
        Artisan::call('db:seed', ['--class' => GuideWalkSeeder::class, '--no-interaction' => true]);
    } finally {
        GuideWalkSeeder::$until = 'batch';
    }
}

/** @return array<string, int> the AI drafts of the wave that wait, by kind */
function guide10Waiting(): array
{
    $wave = DB::table('waves')->where('name', GuideWalkSeeder::WAVE)->value('id');

    return DB::table('ai_drafts')->where('wave_id', $wave)->where('state', 'proposed')->groupBy('kind')->selectRaw('kind, count(*) as n')
        ->pluck('n', 'kind')->map(static fn (mixed $n): int => (int) $n)->all();
}

/**
 * Mira's script 2 (the one made from the AI's draft): its status, its English texts by hook letter and line (origin), and which of
 * its hooks have no text at all.
 *
 * @return array{status: string, hooks: array<int, list<string>>, lines: list<string>}
 */
function guide10Script(): array
{
    $row = DB::table('wave_scripts')->where('ulid', GuideWalkSeeder::ids()['s10_script']);
    $id = (clone $row)->value('id') ?? throw new RuntimeException('Mira has no script 2.');
    $origins = static fn (Builder $q): array => array_values($q->where('language', 'en')->pluck('origin')->map(static fn (mixed $o): string => (string) $o)->all());
    $hooks = [];
    foreach (DB::table('wave_script_hooks')->where('script_id', $id)->orderBy('position')->pluck('id') as $i => $hook) {
        $hooks[$i + 1] = $origins(DB::table('wave_script_hook_texts')->where('hook_id', $hook));
    }

    return ['status' => (string) (clone $row)->value('status'), 'hooks' => $hooks, 'lines' => $origins(DB::table('wave_script_line_texts')->where('script_id', $id))];
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    guide10Store(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => guide10PutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        guide10PutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    GuideWalkSeeder::$until = 'batch';
});

it('ai: Pat sets the three limits; Ada asks the pretend AI in the six places; one USP and one script come from a draft', function (): void {
    guide10Seed('ai');
    $wave = DB::table('waves')->where('name', GuideWalkSeeder::WAVE)->value('id');
    $sk = DB::table('wave_markets')->where('wave_id', $wave)->where('code', 'SK')->value('id');
    $limits = DB::table('ai_limits')->pluck('amount_micros', 'scope')->map(static fn (mixed $m): int => (int) $m)->all();

    // The platform admin's limits (10-12): three set, each with Pat's reason; Catalyst has no amount of its own, so its row offers "Set"
    // (10-13).
    expect($limits)->toBe(['platform' => 250_000_000, 'agency_default' => 50_000_000, 'run' => 500_000])
        ->and(DB::table('ai_limit_changes')->count())->toBe(3)
        ->and(DB::table('ai_limits')->whereNotNull('agency_id')->count())->toBe(0)
        // Every run asked by the step ended with drafts, by the pretend provider, and cost the agency something (the page's "used").
        ->and(DB::table('ai_runs')->where('wave_id', $wave)->count())->toBe(7)
        ->and(DB::table('ai_runs')->where('wave_id', $wave)->where('state', '!=', 'done')->count())->toBe(0)
        ->and(DB::table('ai_runs')->where('provider', '!=', 'fake')->count())->toBe(0)
        ->and((int) DB::table('ai_usage_months')->whereNotNull('agency_id')->sum('spent_micros'))->toBeGreaterThan(0)
        // What waits: two USPs, three matrix cells, three concepts, the gap of script 2 and the second new script (two "scripts"), the
        // Slovak texts of script 2.
        ->and(guide10Waiting())->toBe(['concepts' => 3, 'matrix' => 3, 'scripts' => 2, 'translation' => 1, 'usps' => 2]);

    // The accepted USP is the wave's fourth; its column of the matrix is the empty one, and the three cell drafts are for it.
    $became = DB::table('ai_drafts')->where('kind', 'usps')->where('state', 'accepted')->value('became_usp_id');
    expect(DB::table('wave_usps')->where('wave_id', $wave)->count())->toBe(4)
        ->and($became)->not->toBeNull()
        ->and(DB::table('wave_matrix_cells')->where('market_id', $sk)->where('usp_id', $became)->count())->toBe(0)
        ->and(DB::table('wave_matrix_cells')->where('market_id', $sk)->count())->toBe(9)
        ->and(DB::table('ai_drafts')->where('kind', 'matrix')->where('state', 'proposed')->distinct()->pluck('usp_id')->all())->toBe([$became])
        // No concept was accepted: the market keeps its two.
        ->and(DB::table('wave_concepts')->where('market_id', $sk)->count())->toBe(2);

    // Mira's script 2: a Draft from the AI's draft, hook C emptied by Ada before accepting; script 1 is untouched (still approved).
    $script = guide10Script();
    expect($script['status'])->toBe('draft')
        ->and($script['hooks'][1])->toContain('ai')
        ->and($script['hooks'][2])->toContain('ai')
        ->and($script['hooks'][3])->toBe([])
        ->and($script['lines'])->toBe(['ai', 'ai', 'ai', 'ai'])
        ->and(DB::table('wave_scripts')->where('ulid', GuideWalkSeeder::ids()['script'])->value('status'))->toBe('approved')
        ->and(DB::table('wave_script_hook_texts')->where('script_id', DB::table('wave_scripts')->where('ulid', GuideWalkSeeder::ids()['script'])->value('id'))->where('origin', 'ai')->count())->toBe(0);

    // The drafts of script 2 wait in its own places: one for its empty part, one for its Slovak; the second new script under Mira's name.
    $s2 = DB::table('wave_scripts')->where('ulid', GuideWalkSeeder::ids()['s10_script'])->value('id');
    $slot = DB::table('wave_creators')->where('ulid', GuideWalkSeeder::ids()['slot'])->value('id');
    expect(DB::table('ai_drafts')->where('state', 'proposed')->where('kind', 'scripts')->where('script_id', $s2)->count())->toBe(1)
        ->and(DB::table('ai_drafts')->where('state', 'proposed')->where('kind', 'translation')->where('script_id', $s2)->value('language'))->toBe('sk')
        ->and(DB::table('ai_drafts')->where('state', 'proposed')->where('kind', 'scripts')->where('wave_creator_id', $slot)->whereNull('script_id')->count())->toBe(1);
});

it('ai: a second run of the step changes nothing (reachedAi)', function (): void {
    guide10Seed('ai');
    $runs = DB::table('ai_runs')->count();
    $drafts = DB::table('ai_drafts')->count();

    guide10Seed('ai');

    // Positive control: the first run asked (seven runs); the second asked nothing more.
    expect($runs)->toBe(7)
        ->and(DB::table('ai_runs')->count())->toBe($runs)
        ->and(DB::table('ai_drafts')->count())->toBe($drafts)
        ->and(DB::table('ai_limit_changes')->count())->toBe(3);
});

it('signed: before the step "ai" nothing is asked of the AI and no limit is set', function (): void {
    guide10Seed('signed');

    expect(DB::table('ai_runs')->count())->toBe(0)
        ->and(DB::table('ai_limits')->count())->toBe(0)
        ->and(GuideWalkSeeder::ids()['s10_script'])->toBeNull()
        // Positive control: the example is there (Mira's first script), only the AI work is not.
        ->and(GuideWalkSeeder::ids()['script'])->not->toBeNull();
});
