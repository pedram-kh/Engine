<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Drafting\SentFields;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl91WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1: the AI waves of the walk and of the browser spec. Built by the product's own calls; no limit and no cost, so that the admin sets the
 * first amounts by hand and the first draft is asked for by a person.
 */
it('builds one invented brand with a rich questionnaire and six waves, and sets no limit', function (): void {
    config(['mail.default' => 'array', 'queue.default' => 'null']);
    $this->seed(Pl32WalkSeeder::class);
    $this->seed(Pl91WalkSeeder::class);

    $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->sole();
    $brand = Brand::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('name', 'Oatvane')->sole();
    $wave = static fn (string $name): int => Wave::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('name', $name)->sole()->id;
    $usps = static fn (string $name): int => WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $wave($name))->count();
    expect([$usps(Pl91WalkSeeder::EMPTY), $usps(Pl91WalkSeeder::TWO), $usps(Pl91WalkSeeder::APPROVED), $usps(Pl91WalkSeeder::HALF), $usps(Pl91WalkSeeder::LIVE)])->toBe([0, 2, 2, 3, 1])
        ->and(WaveClientAnswer::query()->withoutGlobalScopes()->where('wave_id', $wave(Pl91WalkSeeder::APPROVED))->where('section_key', 'usps')->value('status'))->toBe('approved')
        ->and(WaveMatrixCell::query()->withoutGlobalScopes()->where('wave_id', $wave(Pl91WalkSeeder::HALF))->pluck('source')->unique()->all())->toBe(['manual'])
        ->and(WaveMatrixCell::query()->withoutGlobalScopes()->where('wave_id', $wave(Pl91WalkSeeder::HALF))->count())->toBe(5);

    // Rich enough to write from: every question a USP draft may use has an answer.
    $answered = BrandQuestionnaireAnswer::query()->withoutGlobalScopes()->pluck('question_key')->all();
    expect(array_values(array_diff(SentFields::USP_QUESTIONS, $answered)))->toBe([]);

    expect(Feature::active(AiEnabled::NAME))->toBeTrue()
        ->and(AiLimit::query()->count())->toBe(0)->and(AiRun::query()->withoutGlobalScopes()->sole()->cost_micros)->toBe(0);
    // "Oat 6": drafts that wait, one with each mark.
    $drafts = AiDraft::query()->withoutGlobalScopes()->where('wave_id', $wave(Pl91WalkSeeder::MARKED))->orderBy('position')->get();
    expect($drafts->map(static fn (AiDraft $d): array => [$d->internalCodes(), $d->tooLong()])->all())
        ->toBe([[[], []], [['rationale'], []], [[], []], [[], ['message_line']], [[], []], [[], []], [[], []]]);

    // A second time changes nothing.
    $this->seed(Pl91WalkSeeder::class);
    expect(Brand::query()->withoutGlobalScopes()->where('name', 'Oatvane')->count())->toBe(1);
});

it('refuses to run outside local and testing', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    expect(fn () => (new Pl91WalkSeeder)->run())->toThrow(RuntimeException::class, 'only allowed in local and testing');
});
