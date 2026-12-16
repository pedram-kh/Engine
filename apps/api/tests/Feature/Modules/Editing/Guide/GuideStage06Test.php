<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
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
use Illuminate\Support\Str;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * The picture guide, stage 06 ("The client approves creators and scripts"): the seeder's step "decisions"
 * (Database\Seeders\Guide\GuideStage06). The set-up is GuideWalkSeederTest.php's, under names of this file's own (its helper functions
 * are global). The store is faked as in the PL-7.3 walk seeder's test.
 */

function guide06Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function guide06PutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) === 1) {
        guide06Store()->putPart($m[2], (int) $m[1], $bytes);
    }
}

function guide06Seed(string $until): void
{
    GuideWalkSeeder::$until = $until;
    try {
        Artisan::call('db:seed', ['--class' => GuideWalkSeeder::class, '--no-interaction' => true]);
    } finally {
        GuideWalkSeeder::$until = 'batch';
    }
}

/** The example's wave "Oatvane Spring". */
function guide06Wave(): Wave
{
    return Wave::query()->withoutGlobalScopes()->where('name', GuideWalkSeeder::WAVE)->firstOrFail();
}

/** @return list<int> the ids of the wave's slots in Slovakia, in the order they joined the wave */
function guide06Slots(Wave $wave): array
{
    $sk = DB::table('wave_markets')->where('wave_id', $wave->id)->where('code', 'SK')->value('id');

    return array_values(DB::table('wave_creators')->where('wave_id', $wave->id)->where('market_id', $sk)->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
}

/** How many client answers (the brand's own or recorded by the agency) the wave has on creators and on scripts. */
function guide06Answers(Wave $wave): int
{
    return DB::table('wave_client_answers')->where('wave_id', $wave->id)->whereIn('subject_kind', ['creator', 'script'])->count();
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    guide06Store(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => guide06PutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        guide06PutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    GuideWalkSeeder::$until = 'batch';
});

it('brings the example to the state of stage 06: creators and scripts shared, every creator put forward, the script sent, nothing answered', function (): void {
    guide06Seed('scripts');
    $wave = guide06Wave();
    $sk = DB::table('wave_markets')->where('wave_id', $wave->id)->where('code', 'SK')->value('id');
    $ada = (int) User::query()->where('email', GuideWalkSeeder::ADA)->value('id');
    $ids = GuideWalkSeeder::ids();
    $mira = (int) DB::table('wave_creators')->where('ulid', $ids['slot'])->value('id');
    $script = (int) DB::table('wave_scripts')->where('ulid', $ids['script'])->value('id');

    // Before the step: Creators and Scripts are not shared, nobody is put forward, and the script is a draft with no version.
    // (The control for each "not" is the same query after the step, below.)
    expect(DB::table('wave_client_shares')->where('wave_id', $wave->id)->whereIn('section', ['creators', 'scripts'])->count())->toBe(0)
        ->and(DB::table('wave_client_creators')->where('wave_id', $wave->id)->count())->toBe(0)
        ->and(DB::table('wave_script_versions')->where('script_id', $script)->count())->toBe(0);

    guide06Seed('decisions');

    // Ada shared Creators and Scripts for Slovakia, in that order (Scripts needs Creators).
    expect(DB::table('wave_client_shares')->where('wave_id', $wave->id)->whereIn('section', ['creators', 'scripts'])->orderBy('id')->get(['section', 'market_id', 'shared_by_user_id'])->map(fn (object $r): array => (array) $r)->all())
        ->toBe([
            ['section' => 'creators', 'market_id' => $sk, 'shared_by_user_id' => $ada],
            ['section' => 'scripts', 'market_id' => $sk, 'shared_by_user_id' => $ada],
        ]);

    // Every creator of the market is put forward, in the order they joined the wave: Mira first (and Lena, once stage 05 adds her).
    $slots = guide06Slots($wave);
    expect($slots)->not->toBe([])
        ->and($slots[0])->toBe($mira)
        ->and(DB::table('wave_client_creators')->where('wave_id', $wave->id)->orderBy('wave_creator_id')->pluck('wave_creator_id')->map(fn (mixed $id): int => (int) $id)->all())->toBe($slots)
        ->and(DB::table('wave_client_creators')->where('wave_id', $wave->id)->distinct()->pluck('put_forward_by_user_id')->map(fn (mixed $id): int => (int) $id)->all())->toBe([$ada])
        ->and(GuideWalkSeeder::ids()['s06_second_slot'])->toBe(isset($slots[1]) ? (string) DB::table('wave_creators')->where('id', $slots[1])->value('ulid') : null);

    // Mira's Script 1 is sent once, by Ada: version 1, and the script waits in Client review.
    expect(DB::table('wave_script_versions')->where('script_id', $script)->get(['number', 'sent_by_user_id'])->map(fn (object $r): array => [(int) $r->number, (int) $r->sent_by_user_id])->all())->toBe([[1, $ada]])
        ->and(DB::table('wave_scripts')->where('id', $script)->value('status'))->toBe('client_review');

    // Nobody has answered a creator or a script: not Vera, not the agency on her behalf (stage 07's step "handoff" is the first answer).
    // So the portal's wave task counts every creator, the script and stage 04's second concept as waiting.
    $brand = Brand::query()->findOrFail($wave->brand_id);
    $awaiting = static fn (): int => app(TenancyContext::class)->runAs($wave->agency_id, static fn (): int => app(SharedWaveView::class)->awaiting($wave));
    expect(guide06Answers($wave))->toBe(0)
        ->and($awaiting())->toBe(count($slots) + 1 + 1)
        // Nothing of the strategy is marked complete yet, and concept 2 still waits (stage 07's step "handoff" closes the strategy: its
        // test is the positive control). The stage 03 to 06 pictures show the strategy "In progress".
        ->and(DB::table('wave_strategy_completions')->where('wave_id', $wave->id)->count())->toBe(0)
        ->and(DB::table('wave_concepts')->where('wave_id', $wave->id)->orderBy('id')->pluck('status')->all())->toBe(['approved', 'awaiting']);

    // Control: Vera's approval of Mira, by the service the portal's controller calls, is such an answer, and one item less waits.
    $vera = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', GuideWalkSeeder::VERA)->firstOrFail();
    app(TenancyContext::class)->runAs($wave->agency_id, static fn () => app(ClientAnswerService::class)->creator($brand, $wave, (string) $ids['slot'], 'approved', ClientActor::client($vera->id, $vera), null, (string) Str::uuid()));
    expect(guide06Answers($wave))->toBe(1)
        ->and($awaiting())->toBe(count($slots) + 1);
});

it('finds the step "decisions" again from the data, and a second run moves nothing', function (): void {
    guide06Seed('decisions');
    $wave = guide06Wave();
    $rows = static fn (): array => [
        DB::table('wave_client_shares')->where('wave_id', $wave->id)->count(),
        DB::table('wave_client_creators')->where('wave_id', $wave->id)->count(),
        DB::table('wave_script_versions')->count(),
        DB::table('wave_client_answers')->count(),
    ];
    $before = $rows();
    // Control: the step did write (six shares: four of stage 04, two here; at least Mira put forward; one version).
    expect($before[0])->toBe(6)
        ->and($before[1])->toBeGreaterThanOrEqual(1)
        ->and($before[2])->toBe(1);

    guide06Seed('decisions');
    expect($rows())->toBe($before);
});
