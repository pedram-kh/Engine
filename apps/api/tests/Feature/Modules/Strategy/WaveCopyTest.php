<?php

declare(strict_types=1);

use App\Modules\Strategy\Enums\MatrixLevel;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveCopy;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Models\Wave;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\StrategyFixtures as S;
use Tests\Support\WaveFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 G11 (ruling 2, option A) — copy from a previous wave: strategy rows in the create transaction, concept images by a queued job,
 * never creators, scripts, versions, decisions, notes or completion marks; independent copies; same agency and brand only.
 */

beforeEach(fn () => Storage::fake('media'));

function wcSource(): array
{
    $w = S::world();
    $persona = C::persona($w, 'SK');
    C::persona($w, 'RO');
    $usp = C::usp($w, 'A');
    C::usp($w, 'B');
    C::cell($persona, $usp, MatrixLevel::Priority);
    $a = C::make($w, $persona, ['title' => 'First']);
    $b = C::make($w, $persona, ['title' => 'Second']);
    C::upload($w, $a, C::png())->assertCreated();
    C::upload($w, $a, C::png(50, 20))->assertCreated();
    C::decide($w, $a)->assertOk();
    S::call($w['staff'], 'POST', S::u($w, 'notes'), ['step' => 'usps', 'body' => 'internal'])->assertCreated();
    S::call($w['admin'], 'PUT', S::u($w, 'completions/usps'), [])->assertSuccessful();

    return [$w, $a, $b];
}

/** @return TestResponse<Response> */
function wcCreate(array $w, array $copy = []): TestResponse
{
    $body = [
        'name' => 'Autumn',
        'go_live_on' => '2027-01-10',
        'markets' => [
            ['name' => 'Slovakia', 'code' => 'SK', 'countries' => ['SK']],
            ['name' => 'Romania', 'code' => 'RO', 'countries' => ['RO']],
            ['name' => 'Germany', 'code' => 'DE', 'countries' => ['DE']],
        ],
    ];
    if ($copy !== []) {
        $body['copy_from'] = $copy;
    }

    return S::call($w['admin'], 'POST', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves", $body);
}

function wcRearm(): void
{
    WaveFixtures::armed();
    Feature::activate(StrategyEnabled::NAME);
}

it('G11: the strategy is copied to markets matched by code; concepts only when ticked; decisions, notes, completions never', function (): void {
    [$w, $a] = wcSource();
    $res = wcCreate($w, ['wave' => $w['wave']->ulid, 'concepts' => true])->assertCreated();
    wcRearm();
    $new = Wave::query()->where('ulid', $res->json('data.id'))->firstOrFail();

    expect($new->created_from_wave_id)->toBe($w['wave']->id)
        ->and(WaveUsp::query()->where('wave_id', $new->id)->count())->toBe(2)
        ->and(WavePersona::query()->where('wave_id', $new->id)->count())->toBe(2)
        ->and(DB::table('wave_matrix_cells')->where('wave_id', $new->id)->count())->toBe(1)
        ->and(WaveConcept::query()->where('wave_id', $new->id)->count())->toBe(2)
        ->and(WaveConcept::query()->where('wave_id', $new->id)->get()->every(fn ($c) => $c->status->value === 'awaiting'))->toBeTrue()
        ->and(DB::table('wave_concept_decisions')->where('wave_id', $new->id)->count())->toBe(0)
        ->and(DB::table('wave_strategy_notes')->where('wave_id', $new->id)->count())->toBe(0)
        ->and(DB::table('wave_strategy_completions')->where('wave_id', $new->id)->count())->toBe(0)
        ->and(DB::table('wave_creators')->where('wave_id', $new->id)->count())->toBe(0)
        ->and(DB::table('wave_scripts')->where('wave_id', $new->id)->count())->toBe(0);

    // Without the tick: no concepts, no copy record.
    $res2 = wcCreate($w, ['wave' => $w['wave']->ulid])->assertCreated();
    wcRearm();
    $plain = Wave::query()->where('ulid', $res2->json('data.id'))->firstOrFail();
    expect(WaveConcept::query()->where('wave_id', $plain->id)->count())->toBe(0)->and(WaveCopy::query()->where('wave_id', $plain->id)->count())->toBe(0)
        ->and(WaveUsp::query()->where('wave_id', $plain->id)->count())->toBe(2);
});

it('G11: concept images are copied by the queued job to NEW objects with progress; the keys of the two waves never intersect', function (): void {
    [$w] = wcSource();
    $res = wcCreate($w, ['wave' => $w['wave']->ulid, 'concepts' => true])->assertCreated();
    wcRearm();
    $new = Wave::query()->where('ulid', $res->json('data.id'))->firstOrFail();

    $copy = WaveCopy::query()->where('wave_id', $new->id)->firstOrFail();
    expect($copy->state)->toBe('done')->and([$copy->images_total, $copy->images_done, $copy->images_failed])->toBe([2, 2, 0]);

    $keys = static fn (int $waveId): array => WaveConceptImage::query()->where('wave_id', $waveId)->get()->flatMap(fn ($i) => [$i->storage_key, $i->thumb_key])->filter()->all();
    $old = $keys($w['wave']->id);
    $nu = $keys($new->id);
    expect($nu)->not->toBeEmpty()->and(array_intersect($old, $nu))->toBe([]);
    Storage::disk('media')->assertExists($nu);
    expect(WaveConceptImage::query()->where('wave_id', $new->id)->where('status', 'ready')->count())->toBe(2);
});

it('G11: the copy is independent: change or delete things in the source and the copy (and its images) are unchanged', function (): void {
    [$w] = wcSource();
    $res = wcCreate($w, ['wave' => $w['wave']->ulid, 'concepts' => true])->assertCreated();
    wcRearm();
    $new = Wave::query()->where('ulid', $res->json('data.id'))->firstOrFail();
    $newImages = WaveConceptImage::query()->where('wave_id', $new->id)->get();

    DB::table('wave_usps')->where('wave_id', $w['wave']->id)->update(['title' => 'Changed in source']);
    foreach (WaveConceptImage::query()->where('wave_id', $w['wave']->id)->get() as $i) {
        Storage::disk('media')->delete(array_filter([$i->storage_key, $i->thumb_key]));
    }
    expect(WaveUsp::query()->where('wave_id', $new->id)->pluck('title')->all())->not->toContain('Changed in source');
    Storage::disk('media')->assertExists($newImages->flatMap(fn ($i) => [$i->storage_key, $i->thumb_key])->filter()->all());

    // Every parent of every copied row is a row of the new wave.
    expect(DB::table('wave_personas')->where('wave_id', $new->id)->whereNotIn('market_id', DB::table('wave_markets')->where('wave_id', $new->id)->select('id'))->count())->toBe(0)
        ->and(DB::table('wave_concepts')->where('wave_id', $new->id)->whereNotIn('persona_id', DB::table('wave_personas')->where('wave_id', $new->id)->select('id'))->count())->toBe(0);
});

it('G11: a source image that is gone fails only its own row (source_missing): the wave opens and the copy is partial', function (): void {
    [$w] = wcSource();
    $first = WaveConceptImage::query()->where('wave_id', $w['wave']->id)->orderBy('id')->firstOrFail();
    Storage::disk('media')->delete($first->storage_key);

    $res = wcCreate($w, ['wave' => $w['wave']->ulid, 'concepts' => true])->assertCreated();
    wcRearm();
    $new = Wave::query()->where('ulid', $res->json('data.id'))->firstOrFail();
    $copy = WaveCopy::query()->where('wave_id', $new->id)->firstOrFail();

    expect($copy->state)->toBe('partial')->and([$copy->images_done, $copy->images_failed])->toBe([1, 1])
        ->and(DB::table('wave_copy_images')->where('copy_id', $copy->id)->where('state', 'failed')->value('error_code'))->toBe('source_missing')
        ->and(WaveConceptImage::query()->where('wave_id', $new->id)->count())->toBe(1);
});

it('G11: the tracker rows of the new wave follow the copied data (rule F1), they are not copied', function (): void {
    [$w] = wcSource();
    DB::table('wave_steps')->where('wave_id', $w['wave']->id)->where('step_key', 'ugc.usps')->update(['status' => 'done', 'status_source' => 'manual']);
    $res = wcCreate($w, ['wave' => $w['wave']->ulid, 'concepts' => true])->assertCreated();
    wcRearm();
    $new = Wave::query()->where('ulid', $res->json('data.id'))->firstOrFail();
    $row = static fn (string $k): array => (array) DB::table('wave_steps')->where('wave_id', $new->id)->where('step_key', $k)->first(['status', 'status_source']);

    expect($row('ugc.usps'))->toBe(['status' => 'in_progress', 'status_source' => 'system'])
        ->and($row('ugc.concepts')['status'])->toBe('in_progress');
});

it('G11: another brand, another agency, a deleted or an unknown wave is one answer and no wave is created', function (): void {
    [$w] = wcSource();
    $deleted = Wave::factory()->forBrand($w['agency']->id, $w['brand']->id)->create();
    $deleted->delete();
    $before = Wave::query()->count();

    foreach ([$w['otherWave']->ulid, $deleted->ulid, '01HZZZZZZZZZZZZZZZZZZZZZZZ'] as $ulid) {
        wcCreate($w, ['wave' => $ulid])->assertStatus(422)->assertJsonPath('errors.0.code', 'wave.copy_source_unavailable');
        wcRearm();
    }
    expect(Wave::query()->count())->toBe($before);
});

it('G11: with strategy OFF the copy_from key is not looked at', function (): void {
    [$w] = wcSource();
    Feature::deactivate(StrategyEnabled::NAME);
    $res = wcCreate($w, ['wave' => $w['otherWave']->ulid])->assertCreated();
    $new = Wave::query()->where('ulid', $res->json('data.id'))->firstOrFail();
    expect($new->created_from_wave_id)->toBeNull();
});

it('S10: preview counts by part and market CODE (no names, no text); the new wave shows created_from and the copy progress', function (): void {
    [$w] = wcSource();
    $p = S::call($w['staff'], 'GET', S::u($w, 'copy-preview'))->assertOk()->json('data');
    expect($p['usps'])->toBe(2)->and($p['not_copied'])->toContain('scripts', 'decisions', 'creators');
    $sk = array_values(array_filter($p['markets'], fn ($m) => $m['code'] === 'SK'))[0];
    expect($sk)->toBe(['code' => 'SK', 'personas' => 1, 'cells' => 1, 'concepts' => 2, 'images' => 2])
        ->and(json_encode($p))->not->toContain('Affordability');

    $res = wcCreate($w, ['wave' => $w['wave']->ulid, 'concepts' => true])->assertCreated();
    wcRearm();
    expect($res->json('data.attributes.created_from'))->toBe(['id' => $w['wave']->ulid, 'name' => $w['wave']->name]);
    $new = $res->json('data.id');
    $url = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$new}/strategy/copy";
    S::call($w['staff'], 'GET', $url)->assertOk()->assertJsonPath('data', ['state' => 'done', 'images_total' => 2, 'images_done' => 2, 'images_failed' => 0]);
    // A wave that was not copied has no copy record.
    S::call($w['staff'], 'GET', S::u($w, 'copy'))->assertOk()->assertJsonPath('data', null);
});

it('S10: Retry re-queues only the failed images and ends done when the source is back; a finished copy is not run twice', function (): void {
    [$w] = wcSource();
    $first = WaveConceptImage::query()->where('wave_id', $w['wave']->id)->orderBy('id')->firstOrFail();
    $bytes = Storage::disk('media')->get($first->storage_key) ?? throw new RuntimeException('The seeded object is missing.');
    Storage::disk('media')->delete($first->storage_key);
    $new = wcCreate($w, ['wave' => $w['wave']->ulid, 'concepts' => true])->assertCreated()->json('data.id');
    wcRearm();
    $url = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$new}/strategy/copy/retry";

    S::call($w['staff'], 'POST', $url)->assertOk()->assertJsonPath('data.state', 'partial')->assertJsonPath('data.images_failed', 1);
    wcRearm();
    Storage::disk('media')->put($first->storage_key, $bytes);
    S::call($w['staff'], 'POST', $url)->assertOk();
    wcRearm();
    $copy = WaveCopy::query()->where('wave_id', Wave::query()->where('ulid', $new)->value('id'))->firstOrFail();
    expect([$copy->state, $copy->images_done, $copy->images_failed])->toBe(['done', 2, 0])
        ->and(WaveConceptImage::query()->where('wave_id', $copy->wave_id)->count())->toBe(2);
    S::call($w['staff'], 'POST', $url)->assertOk()->assertJsonPath('data.state', 'done');
    expect(WaveConceptImage::query()->where('wave_id', $copy->wave_id)->count())->toBe(2);
});

it('S10: any flag off is 404 and another agency is 404, on all three copy routes', function (): void {
    [$w] = wcSource();
    $routes = [['GET', 'copy-preview'], ['GET', 'copy'], ['POST', 'copy/retry']];
    foreach ($routes as [$m, $s]) {
        S::call($w['otherAdmin'], $m, S::u($w, $s))->assertNotFound();
    }
    Feature::deactivate(StrategyEnabled::NAME);
    foreach ($routes as [$m, $s]) {
        S::call($w['staff'], $m, S::u($w, $s))->assertNotFound();
    }
});

it('FIX 5: the local script languages of a market are copied to the market with the same code, in order; the source keeps its own', function (): void {
    [$w] = wcSource();
    $sourceSk = (int) DB::table('wave_markets')->where('wave_id', $w['wave']->id)->where('code', 'SK')->value('id');
    foreach (['sk' => 0, 'hu' => 1] as $language => $position) {
        DB::table('wave_market_script_languages')->insert([
            'agency_id' => $w['agency']->id, 'wave_id' => $w['wave']->id, 'market_id' => $sourceSk,
            'language' => $language, 'position' => $position, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $res = wcCreate($w, ['wave' => $w['wave']->ulid])->assertCreated();
    wcRearm();
    $new = Wave::query()->where('ulid', $res->json('data.id'))->firstOrFail();
    $languagesOf = static fn (int $waveId, string $code): array => DB::table('wave_market_script_languages as l')
        ->join('wave_markets as m', 'm.id', '=', 'l.market_id')
        ->where('l.wave_id', $waveId)->where('m.code', $code)->orderBy('l.position')->pluck('l.language')->all();

    expect($languagesOf($new->id, 'SK'))->toBe(['sk', 'hu'])
        ->and($languagesOf($new->id, 'RO'))->toBe([])
        ->and($languagesOf($new->id, 'DE'))->toBe([])
        ->and($languagesOf($w['wave']->id, 'SK'))->toBe(['sk', 'hu']);
});
