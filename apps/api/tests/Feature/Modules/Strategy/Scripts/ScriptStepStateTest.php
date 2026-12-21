<?php

declare(strict_types=1);

use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\StrategyStepState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures;
use Tests\Support\ScriptFixtures as SF;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 G8/G9 — the state of steps 5 and 6 and the tracker rows ugc.creators and ugc.scripts under rule F1: written in the same
 * transaction as the change, a market is done only when EVERY creator has a live script and EVERY live script is Approved.
 */

beforeEach(fn () => Storage::fake('media'));

function ssRow(array $w, string $key): array
{
    $r = DB::table('wave_steps')->where('wave_id', $w['wave']->id)->where('step_key', $key)->sole();
    $r = (array) $r;

    return [$r['status'], $r['status_source']];
}

/** The state of SK on the scripts overview (the world has three markets; the wave is done only when every one is). */
function ssSk(array $w): array
{
    $res = S::call($w['staff'], 'GET', SF::url($w))->assertOk();
    $m = null;
    foreach ($res->json('data.markets') as $candidate) {
        if ($candidate['id'] === $w['mk']['SK']) {
            $m = $candidate;
        }
    }

    return [$m['state'], $res->json('data.step.state')];
}

function ssApprove(array $w, string $id): void
{
    $latest = (int) DB::table('wave_script_versions')->where('script_id', DB::table('wave_scripts')->where('ulid', $id)->value('id'))->max('number');
    if ($latest === 0) {
        S::call($w['staff'], 'POST', SF::url($w, "{$id}/versions"))->assertCreated();
        $latest = 1;
    }
    S::call($w['admin'], 'POST', SF::url($w, "{$id}/versions/{$latest}/decision"), ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'C', 'expected_latest_number' => $latest])->assertCreated();
}

it('G8: step 6 per market: not started, in progress, done only when every creator has a script and every script is Approved', function (): void {
    $w = SF::world();
    expect(ssSk($w))->toBe(['not_started', 'not_started']);

    [$slot1] = SF::slot($w, 'SK');
    [$slot2] = SF::slot($w, 'SK');
    $a = S::call($w['staff'], 'POST', SF::url($w), ['slot' => $slot1->ulid, 'concept' => SF::concept($slot1)->ulid])->assertCreated()->json('data.id');
    expect(ssSk($w))->toBe(['in_progress', 'in_progress'])->and(ssRow($w, 'ugc.scripts'))->toBe(['in_progress', 'system']);

    ssApprove($w, $a);
    // The second creator has no script yet: the market is not done although every script is Approved.
    expect(ssSk($w)[0])->toBe('in_progress');

    $b = S::call($w['staff'], 'POST', SF::url($w), ['slot' => $slot2->ulid, 'concept' => SF::concept($slot2)->ulid])->assertCreated()->json('data.id');
    expect(ssSk($w)[0])->toBe('in_progress');
    ssApprove($w, $b);
    // SK is done; the wave is not (the other two markets have nothing).
    expect(ssSk($w))->toBe(['done', 'in_progress'])->and(ssRow($w, 'ugc.scripts')[0])->toBe('in_progress');

    // A new, unapproved script takes SK back; archiving that script (archived counts for nothing) makes it done again.
    $c = S::call($w['staff'], 'POST', SF::url($w), ['slot' => $slot1->ulid, 'concept' => SF::concept($slot1)->ulid])->assertCreated()->json('data.id');
    expect(ssSk($w)[0])->toBe('in_progress');
    S::call($w['admin'], 'POST', SF::url($w, "{$c}/archive"))->assertSuccessful();
    expect(ssSk($w)[0])->toBe('done');
});

it('G8: the wave is done, and the tracker row with it, only when EVERY market is done; a hand-set row is taken back', function (): void {
    $w = SF::world();
    DB::table('wave_steps')->where('wave_id', $w['wave']->id)->where('step_key', 'ugc.scripts')->update(['status' => 'in_progress', 'status_source' => 'manual']);
    $ids = [];
    foreach (['SK', 'RO', 'CZ'] as $code) {
        $ids[] = SF::api($w, $code);
    }
    foreach ($ids as $n => $id) {
        expect(ssRow($w, 'ugc.scripts')[0])->not->toBe('done');
        ssApprove($w, $id);
    }
    expect(ssRow($w, 'ugc.scripts'))->toBe(['done', 'system']);
    expect(S::call($w['staff'], 'GET', SF::url($w))->json('data.step'))->toMatchArray(['state' => 'done', 'markets_done' => 3, 'approved' => 3]);
});

it('G8: an approved script edited afterwards stays Approved and its market stays done; the overview counts it', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    ssApprove($w, $id);
    expect(ssSk($w)[0])->toBe('done');

    $script = WaveScript::query()->where('ulid', $id)->firstOrFail();
    S::call($w['staff'], 'PUT', SF::url($w, "{$id}/brief"), ['duration_seconds' => 45, 'revision' => $script->revision])->assertSuccessful();
    $res = S::call($w['staff'], 'GET', SF::url($w))->assertOk();
    expect((string) DB::table('wave_scripts')->where('ulid', $id)->value('status'))->toBe('approved')
        ->and(ssSk($w)[0])->toBe('done')
        ->and($res->json('data.step.approved_edited_since'))->toBe(1)
        ->and($res->json('data.step.approved'))->toBe(1);
});

it('G8: a decision of changes requested takes the market back and the row follows', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    ssApprove($w, $id);
    S::call($w['admin'], 'POST', SF::url($w, "{$id}/versions/1/decision"), ['status' => 'changes_requested', 'reason' => 'Said so by phone', 'client_name' => 'C', 'comment' => 'no', 'expected_latest_number' => 1])->assertCreated();
    expect(ssSk($w)[0])->toBe('in_progress')->and(ssRow($w, 'ugc.scripts')[0])->toBe('in_progress');
});

it('G9: step 5 follows the creators: adding a creator through the API moves ugc.creators to in progress', function (): void {
    $w = CreatorFixtures::world();
    expect(ssRow($w, 'ugc.creators'))->toBe(['not_started', 'system']);
    $creator = CreatorFixtures::applicant($w['campaign']);
    S::call($w['admin'], 'POST', CreatorFixtures::url($w), ['market' => $w['mk']['SK'], 'creators' => [$creator->ulid]])->assertCreated();
    expect(ssRow($w, 'ugc.creators'))->toBe(['in_progress', 'system']);
});

it('G9: with the sprint flag OFF the tracker follows the four steps only and writes no creators or scripts row', function (): void {
    $w = SF::world();
    Feature::deactivate(CreatorsScriptsEnabled::NAME);
    expect(StrategyStepState::live())->toBe(StrategyStepState::STEPS);
    expect(ssRow($w, 'ugc.scripts'))->toBe(['not_started', 'system']);
});
