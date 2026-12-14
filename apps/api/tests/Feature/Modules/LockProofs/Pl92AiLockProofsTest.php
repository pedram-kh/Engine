<?php

declare(strict_types=1);

use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Strategy\Models\WaveScript;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\Pl92Fixtures as X;
use Tests\Support\ScriptFixtures as F;
use Tests\Support\StrategyFixtures as S;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-9.2 — accepting a draft of a script against a person who works on the same script, with TWO real PostgreSQL connections (skipped on SQLite).
 * The second side is a child process (tests/Support/lockproof_child.php). Everything that writes a script takes the wave's row first.
 *
 *   L8 HOLD a person writes a hook: accepting the draft waits, then is refused; the person's text stays and nothing of the draft is in the script
 *   L9 HOLD a person sends the script to review: accepting waits, then is refused
 *  L10 RACE two people accept the same draft of a NEW script: one script, not two
 */

/** @return array<string, mixed> a child job that accepts these drafts */
function lpAccept(array $w, array $drafts, ?int $as = null): array
{
    return ['op' => 'ai_accept', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $as ?? $w['staff']->id, 'drafts' => $drafts];
}

it('L8 HOLD: a person writes a hook; accepting the draft of it waits, then is refused, and the person\'s text stays', function (): void {
    $w = X::world();
    $script = F::script($w['slot']);
    expect(AI::ask($w, "scripts/{$script->ulid}", X::from($w))->state->value)->toBe('done');
    $drafts = AI::waiting();
    $hook = F::hooksOf($script)[0];

    $held = L::holdAndRun(
        fn () => S::call($w['staff'], 'PUT', F::url($w, "{$script->ulid}/hooks/{$hook->ulid}"), ['texts' => ['audio' => ['en' => 'Mine']], 'revision' => $hook->revision])->assertOk(),
        lpAccept($w, $drafts),
    );
    expect($held['waited'])->toBeTrue('the accepting did not wait')->and($held['out']['result'] ?? null)->toBe('ai.place_taken', (string) json_encode($held['out']))
        ->and(X::texts($script))->toBe([['hook_1_audio', 'Mine', 'manual']])->and(AI::waiting())->toBe($drafts);
});

it('L9 HOLD: a person sends the script to review; accepting a translation waits, then is refused', function (): void {
    $w = X::world();
    $script = X::written($w);
    expect(AI::ask($w, "scripts/{$script->ulid}/languages/sk", ['speaker' => 'not_said'])->state->value)->toBe('done');
    $drafts = AI::waiting();
    $held = L::holdAndRun(
        fn () => S::call($w['manager'], 'POST', F::url($w, "{$script->ulid}/status"), ['to' => 'internal_review', 'expected_from' => 'draft'])->assertOk(),
        lpAccept($w, $drafts),
    );
    expect($held['waited'])->toBeTrue('the accepting did not wait')->and($held['out']['result'] ?? null)->toBe('ai.script_not_draft', (string) json_encode($held['out']))
        ->and(X::texts($script, 'sk'))->toBe([])->and(AI::waiting())->toBe($drafts);
});

it('L10 RACE: two people accept the same draft of a new script: one script', function (): void {
    $w = X::world();
    expect(AI::ask($w, $w['new'], X::from($w))->state->value)->toBe('done');
    $drafts = AI::waiting();
    $out = L::race([lpAccept($w, $drafts), lpAccept($w, $drafts, $w['admin']->id)]);
    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['ai.draft_decided', 'ok'], (string) json_encode($out))->and(WaveScript::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(AiDraft::query()->withoutGlobalScopes()->sole()->state->value)->toBe('accepted')->and(AiRun::query()->withoutGlobalScopes()->count())->toBe(1);
});
