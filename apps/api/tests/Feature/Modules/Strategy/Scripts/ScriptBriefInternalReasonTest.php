<?php

declare(strict_types=1);

use App\Modules\Strategy\Enums\MatrixLevel;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ScriptBriefReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\ScriptFixtures as SC;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Ruling Q11 of 2026-12-13 (PL-9.1): the reason in a cell of the messaging matrix is for the agency only. It used to stand in for a missing
 * angle line in a script's brief, and a script goes to a creator.
 */

it('the internal reason of a cell is not the angle of a script, not even when there is no angle line', function (): void {
    $w = SC::world();
    $persona = C::persona($w);
    $usp = C::usp($w, 'Fast');
    $cell = C::cell($persona, $usp, MatrixLevel::Priority);
    $cell->update(['rationale' => 'INTERNAL-REASON']);
    [$slot] = SC::slot($w, 'SK', ['persona_id' => $persona->id]);
    $script = SC::script($slot);
    $brief = ScriptBriefReader::read(WaveScript::query()->withoutGlobalScopes()->findOrFail($script->id), $persona->id);
    expect($cell->fresh()?->rationale)->toBe('INTERNAL-REASON');   // control: it is there
    expect($brief['angle'])->toBe(['value' => null, 'source' => 'none', 'custom' => false])->and(array_column($brief['usps'], 'title'))->toBe(['Fast'])
        ->and((string) json_encode($brief))->not->toContain('INTERNAL-REASON');

    // And through the route the script page and the hand-off read.
    $page = S::call($w['admin'], 'GET', SC::url($w, $script->ulid))->assertOk();
    $page->assertJsonPath('data.brief.angle.value', null);
    expect((string) $page->getContent())->not->toContain('INTERNAL-REASON');
});
