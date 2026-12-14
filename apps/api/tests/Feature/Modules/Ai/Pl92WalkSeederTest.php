<?php

declare(strict_types=1);

use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Brands\Models\Brand;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl91WalkSeeder;
use Database\Seeders\Pl92WalkSeeder as Seeded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl92Fixtures as X;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.2: the waves Oat 7 to Oat 12 of the walk and of the browser specs. Built by the product's own calls; no limit, no run, no draft.
 */
it('adds six waves to the invented brand, each in the state its walk line needs, and sets no limit', function (): void {
    config(['mail.default' => 'array', 'queue.default' => 'null']);
    $this->seed(Pl32WalkSeeder::class);
    $this->seed(Pl91WalkSeeder::class);
    $before = [AiRun::query()->withoutGlobalScopes()->count(), AiDraft::query()->withoutGlobalScopes()->count()];
    $this->seed(Seeded::class);

    $brand = Brand::query()->withoutGlobalScopes()->where('name', Pl91WalkSeeder::BRAND)->sole();
    $wave = static fn (string $name): int => Wave::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('name', $name)->sole()->id;
    $concepts = static fn (string $name): int => WaveConcept::query()->withoutGlobalScopes()->where('wave_id', $wave($name))->count();
    $script = static fn (string $name): WaveScript => WaveScript::query()->withoutGlobalScopes()->where('wave_id', $wave($name))->sole();

    expect($concepts(Seeded::NO_CONCEPTS))->toBe(0)
        ->and(WaveMatrixCell::query()->withoutGlobalScopes()->where('wave_id', $wave(Seeded::NO_CONCEPTS))->count())->toBe(9)
        ->and($concepts(Seeded::NO_SCRIPT))->toBe(3)
        ->and(WaveScript::query()->withoutGlobalScopes()->where('wave_id', $wave(Seeded::NO_SCRIPT))->count())->toBe(0);

    $half = $script(Seeded::HALF);
    expect($half->status)->toBe(ScriptStatus::Draft)
        ->and(array_column(X::texts($half), 0))->toBe(['hook_1_audio', 'hook_1_overlay', 'hook_2_audio', 'hook_2_overlay', 'line_1', 'line_2'])
        ->and(array_unique(array_column(X::texts($half), 2)))->toBe(['manual'])
        ->and(DB::table('wave_script_lines')->where('script_id', $half->id)->count())->toBe(4);

    $two = $script(Seeded::TWO_LANGUAGES);
    expect(X::texts($two))->toHaveCount(9)->and(X::texts($two, 'hu'))->toBe([])
        ->and(array_column(X::texts($two, 'sk'), 2))->toBe(['ai', 'ai', 'ai', 'ai', 'ai', 'ai', 'ai', 'manual', 'ai'])
        ->and(X::texts($two, 'sk')[7][1])->toBe(Seeded::BY_PERSON);

    expect(X::texts($script(Seeded::IRISH)))->toHaveCount(9)->and(X::texts($script(Seeded::IRISH), 'ga'))->toBe([]);
    $given = $script(Seeded::GIVEN);
    expect($given->status)->toBe(ScriptStatus::Approved)->and(array_unique(array_column([...X::texts($given), ...X::texts($given, 'sk')], 2)))->toBe(['ai'])
        ->and(DB::table('wave_client_creators')->where('wave_id', $given->wave_id)->count())->toBe(1)
        ->and(DB::table('wave_client_shares')->where('wave_id', $given->wave_id)->orderBy('section')->pluck('section')->all())->toBe(['creators', 'scripts']);

    expect(AiLimit::query()->count())->toBe(0)
        ->and([AiRun::query()->withoutGlobalScopes()->count(), AiDraft::query()->withoutGlobalScopes()->count()])->toBe($before);

    // A second time changes nothing.
    $this->seed(Seeded::class);
    expect(Wave::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->count())->toBe(12);
});

it('refuses to run outside local and testing', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    expect(fn () => (new Seeded)->run())->toThrow(RuntimeException::class, 'only allowed in local and testing');
});
