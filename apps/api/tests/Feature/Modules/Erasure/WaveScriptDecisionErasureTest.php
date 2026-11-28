<?php

declare(strict_types=1);

use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Subject\SubjectSet;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ErasureGraph;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 ruling 6 — erasing a creator KEEPS their scripts, versions and images (agency work) and scrubs the free text of every client
 * decision on their scripts (note and comment); another creator's decisions are untouched.
 */

it('G9: erasing a creator keeps scripts and versions and nulls note and comment of their decisions only', function (): void {
    $a = ErasureGraph::seedSubject('a');
    $b = ErasureGraph::seedSubject('b');
    $slotA = WaveCreator::query()->withoutGlobalScopes()->where('creator_id', $a->creator->id)->firstOrFail();
    $slotB = WaveCreator::query()->withoutGlobalScopes()->where('creator_id', $b->creator->id)->firstOrFail();
    $scriptA = WaveScript::factory()->createOne(['wave_creator_id' => $slotA->id]);
    $scriptB = WaveScript::factory()->createOne(['wave_creator_id' => $slotB->id]);
    $vA = WaveScriptVersion::factory()->createOne(['script_id' => $scriptA->id]);
    $vB = WaveScriptVersion::factory()->createOne(['script_id' => $scriptB->id]);
    WaveScriptDecision::factory()->createOne(['version_id' => $vA->id, 'status' => 'approved', 'client_name' => 'Anna K.', 'note' => 'lovely tone']);
    WaveScriptDecision::factory()->createOne(['version_id' => $vA->id, 'status' => 'changes_requested', 'client_name' => 'Anna K.', 'comment' => 'her accent is too strong']);
    WaveScriptDecision::factory()->createOne(['version_id' => $vB->id, 'status' => 'approved', 'client_name' => 'Bo', 'note' => 'keep me']);
    $bBefore = DB::table('wave_script_decisions')->where('version_id', $vB->id)->get()->map(fn ($r) => (array) $r)->all();

    (new ErasureEngine)->run(SubjectSet::resolve($a->user));

    $after = DB::table('wave_script_decisions')->where('script_id', $scriptA->id)->get();
    expect($after)->toHaveCount(2)
        ->and($after->whereNotNull('note')->count())->toBe(0)->and($after->whereNotNull('comment')->count())->toBe(0)
        ->and($after->pluck('client_name')->unique()->all())->toBe(['Anna K.'])
        ->and($after->pluck('status')->sort()->values()->all())->toBe(['approved', 'changes_requested'])
        ->and(DB::table('wave_scripts')->where('id', $scriptA->id)->exists())->toBeTrue()
        ->and(DB::table('wave_script_versions')->where('id', $vA->id)->exists())->toBeTrue()
        ->and(DB::table('wave_script_decisions')->where('version_id', $vB->id)->get()->map(fn ($r) => (array) $r)->all())->toBe($bBefore);
});
