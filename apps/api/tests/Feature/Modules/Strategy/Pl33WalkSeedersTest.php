<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Services\ScriptDecisionService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Strategy\Services\WaveScriptStepState;
use App\Modules\Waves\Features\WavesEnabled;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl33WalkCleanupSeeder;
use Database\Seeders\Pl33WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => Storage::fake('media'));

function pl33Wave(string $name = 'Scripts Wave 1'): Wave
{
    $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();

    return Wave::query()->where('agency_id', $agency->id)->where('name', $name)->firstOrFail();
}

it('S1: every script status is there, v1 approved and edited since, v1 changes requested with v2 sent; flags stay off; idempotent', function (): void {
    $this->seed(Pl33WalkSeeder::class);
    $wave = pl33Wave();

    $statuses = DB::table('wave_scripts')->where('wave_id', $wave->id)->whereNull('archived_at')->pluck('status')->countBy()->all();
    expect($statuses)->toHaveKeys(['draft', 'internal_review', 'client_review', 'approved'])
        ->and(Feature::active(WavesEnabled::NAME))->toBeFalse()->and(Feature::active(StrategyEnabled::NAME))->toBeFalse()->and(Feature::active(CreatorsScriptsEnabled::NAME))->toBeFalse();

    $edited = DB::table('wave_scripts')->join('wave_script_versions', 'wave_script_versions.script_id', '=', 'wave_scripts.id')
        ->where('wave_scripts.wave_id', $wave->id)->where('wave_scripts.status', 'approved')->whereColumn('wave_scripts.revision', '>', 'wave_script_versions.script_revision')->count();
    expect($edited)->toBe(1);

    $martin = DB::table('wave_script_versions')->where('wave_id', $wave->id)->selectRaw('script_id, count(*) as n')->groupBy('script_id')->havingRaw('count(*) = 2')->pluck('script_id');
    expect($martin)->toHaveCount(1)
        ->and(DB::table('wave_client_answers')->where('subject_kind', 'script')->whereIn('script_id', $martin)->where('status', 'changes_requested')->count())->toBe(1);

    $before = [DB::table('wave_script_versions')->count(), DB::table('waves')->count(), DB::table('wave_client_answers')->count()];
    $this->seed(Pl33WalkSeeder::class);
    expect([DB::table('wave_script_versions')->count(), DB::table('waves')->count(), DB::table('wave_client_answers')->count()])->toBe($before);
});

it('S2: the Nordics are one script short of done; sending the sent-back script again and approving it completes the market but not the wave', function (): void {
    $this->seed(Pl33WalkSeeder::class);
    Feature::activate(WavesEnabled::NAME);
    Feature::activate(StrategyEnabled::NAME);
    Feature::activate(CreatorsScriptsEnabled::NAME);
    $wave = pl33Wave();
    $nor = (int) DB::table('wave_markets')->where('wave_id', $wave->id)->where('code', 'NOR')->value('id');

    $m = WaveScriptStepState::readMarkets($wave)[$nor];
    expect($m['state'])->not->toBe('done')->and($m['live'] - $m['approved'])->toBe(1);

    $draft = DB::table('wave_scripts')->where('wave_id', $wave->id)->where('market_id', $nor)->where('status', 'changes_requested')->value('ulid');
    $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
    $brand = $wave->brand;
    app(ScriptVersionService::class)->send($brand, $wave, $admin, $draft);
    app(ScriptDecisionService::class)->record($brand, $wave, $admin, $draft, 2, ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'Anna K.', 'expected_latest_number' => 2]);

    $after = WaveScriptStepState::readMarkets($wave)[$nor];
    expect($after['state'])->toBe('done')
        ->and(WaveScriptStepState::wave(array_values(array_map(fn ($x) => $x['state'], WaveScriptStepState::readMarkets($wave))))['state'])->not->toBe('done');
});

it('S3: the source wave is ready to be copied (same market codes, USPs, personas, cells, concepts with images); hostile text is stored as typed', function (): void {
    $this->seed(Pl33WalkSeeder::class);
    $src = pl33Wave(Pl33WalkSeeder::SOURCE_WAVE);

    expect(DB::table('wave_markets')->where('wave_id', $src->id)->pluck('code')->sort()->values()->all())->toBe(['NOR', 'SK'])
        ->and(DB::table('wave_usps')->where('wave_id', $src->id)->count())->toBe(3)
        ->and(DB::table('wave_personas')->where('wave_id', $src->id)->count())->toBe(3)
        ->and(DB::table('wave_matrix_cells')->where('wave_id', $src->id)->count())->toBe(3)
        ->and(DB::table('wave_concepts')->where('wave_id', $src->id)->count())->toBe(3)
        ->and(DB::table('wave_concept_images')->where('wave_id', $src->id)->where('status', 'ready')->count())->toBe(3)
        ->and(DB::table('wave_concepts')->where('wave_id', $src->id)->where('status', 'approved')->count())->toBe(1)
        ->and(DB::table('wave_client_comments')->where('body', Pl32WalkSeeder::HOSTILE)->count())->toBe(1)
        ->and(DB::table('wave_strategy_notes')->where('body', Pl32WalkSeeder::HOSTILE)->whereNotNull('script_id')->count())->toBe(1);
    Storage::disk('media')->assertExists(DB::table('wave_concept_images')->where('wave_id', $src->id)->pluck('storage_key')->all());
});

it('S4: the cleanup removes the walk rows and objects and nothing else, twice', function (): void {
    $other = Wave::factory()->create();
    $this->seed(Pl33WalkSeeder::class);
    $keys = DB::table('wave_concept_images')->pluck('storage_key')->all();
    $this->seed(Pl33WalkCleanupSeeder::class);
    $this->seed(Pl33WalkCleanupSeeder::class);

    expect(Agency::query()->whereIn('slug', [Pl32WalkSeeder::AGENCY_A_SLUG, Pl32WalkSeeder::AGENCY_B_SLUG])->count())->toBe(0)
        ->and(DB::table('wave_script_versions')->count())->toBe(0)
        ->and(DB::table('wave_client_answers')->count())->toBe(0)
        ->and(DB::table('wave_concept_images')->count())->toBe(0)
        ->and(Wave::withoutGlobalScopes()->whereKey($other->id)->exists())->toBeTrue();
    Storage::disk('media')->assertMissing($keys);
});

it('S5: the seeder refuses to run outside local and testing', function (): void {
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new Pl33WalkSeeder)->run())->toThrow(RuntimeException::class);
    expect(fn () => (new Pl33WalkCleanupSeeder)->run())->toThrow(RuntimeException::class);
});

it('S6 (fix prompt): the source SK market writes in Slovak, one script is sent back with a long comment, and one draft is too long for 30 s', function (): void {
    $this->seed(Pl33WalkSeeder::class);
    $src = pl33Wave(Pl33WalkSeeder::SOURCE_WAVE);
    $sk = (int) DB::table('wave_markets')->where('wave_id', $src->id)->where('code', 'SK')->value('id');
    expect(DB::table('wave_market_script_languages')->where('market_id', $sk)->pluck('language')->all())->toBe(['sk']);

    $long = DB::table('wave_client_comments')->where('is_reason', true)->whereRaw('length(body) > 500')->count();
    expect($long)->toBe(1);

    $wave = pl33Wave();
    $tooLong = DB::table('wave_script_lines as l')->join('wave_scripts as s', 's.id', '=', 'l.script_id')->join('wave_script_line_texts as t', 't.line_id', '=', 'l.id')
        ->where('s.wave_id', $wave->id)->where('s.status', 'draft')->where('t.language', 'en')->get(['t.body'])
        ->contains(fn ($row) => str_word_count((string) $row->body) > 82);
    expect($tooLong)->toBeTrue();
});
