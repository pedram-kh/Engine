<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Models\WaveStrategyNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ScriptFixtures as SF;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 G7 — internal notes on ONE script: a thread of their own beside the market's scripts thread; never mixed with it.
 */

beforeEach(fn () => Storage::fake('media'));

function snPost(array $w, string $body, ?string $script, string $as = 'staff')
{
    $payload = ['step' => 'scripts', 'market' => $w['mk']['SK'], 'body' => $body];
    if ($script !== null) {
        $payload['script'] = $script;
    }

    return S::call($w[$as], 'POST', S::u($w, 'notes'), $payload);
}

function snList(array $w, ?string $script)
{
    $q = 'notes?step=scripts&market='.$w['mk']['SK'].($script !== null ? '&script='.$script : '');

    return S::call($w['staff'], 'GET', S::u($w, $q));
}

it('G7: a script has its own thread; the market thread and another script do not see it; counts are per thread', function (): void {
    $w = SF::world();
    $a = SF::api($w);
    $b = SF::api($w);
    snPost($w, 'about A', $a)->assertCreated()->assertJsonPath('data.attributes.script', $a);
    snPost($w, 'about market', null)->assertCreated()->assertJsonPath('data.attributes.script', null);

    expect(array_column(snList($w, $a)->json('data'), 'id'))->toHaveCount(1)
        ->and(snList($w, $a)->json('data.0.attributes.body'))->toBe('about A')
        ->and(snList($w, $b)->json('data'))->toHaveCount(0)
        ->and(snList($w, null)->json('data'))->toHaveCount(1)
        ->and(snList($w, null)->json('data.0.attributes.body'))->toBe('about market');
});

it('G7: script notes need the scripts step and a script of that market; an unknown script is 404; nothing is written', function (): void {
    $w = SF::world();
    $a = SF::api($w);
    S::call($w['staff'], 'POST', S::u($w, 'notes'), ['step' => 'personas', 'market' => $w['mk']['SK'], 'body' => 'x', 'script' => $a])->assertNotFound();
    snPost($w, 'x', '01HZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    expect(WaveStrategyNote::query()->count())->toBe(0);
});

it('G7: the audit row names the script and holds no text; the notes go with a permanently deleted script', function (): void {
    $w = SF::world();
    $a = SF::api($w);
    snPost($w, 'Hostile <b>note</b> text', $a)->assertCreated();
    $row = AuditLog::query()->where('action', 'wave_strategy_note.created')->firstOrFail();
    expect(array_keys($row->metadata))->toBe(['wave', 'step', 'market', 'script', 'length'])->and(json_encode($row->metadata))->not->toContain('Hostile');

    S::call($w['admin'], 'POST', SF::url($w, "{$a}/archive"))->assertSuccessful();
    S::call($w['admin'], 'DELETE', SF::url($w, "archived/{$a}"))->assertSuccessful();
    expect(WaveStrategyNote::query()->count())->toBe(0);
});
