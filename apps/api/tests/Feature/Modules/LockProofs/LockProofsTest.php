<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveStep;
use Illuminate\Support\Facades\DB;
use Tests\PostgresCommittedTestCase;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\LockProof as L;
use Tests\Support\PortalFixtures as P;
use Tests\Support\ScriptFixtures as SF;
use Tests\Support\StrategyFixtures as S;
use Tests\Support\TrackerFixtures as T;
use Tests\Support\WaveFixtures;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL close-out R1 — lock proofs with TWO real PostgreSQL connections (skipped on SQLite by the case). Each test says which lock it
 * proves, what it would look like if only that lock were removed, and — where another mechanism also holds — which test is the gate.
 * The plants (one lock removed, one test file run, restored) are recorded in docs/reviews/pl-close-out-lock-proofs.md.
 *
 *   a1  PL-1 F2   WaveService::update locks the wave row, so two link edits chain their audit rows (the second sees the first's link)
 *   a2  PL-1.3    WaveStepService::add: the wave lock is the first statement (PROBE); the outcome of two adds is ALSO held by the unique
 *                 index + one retry, so the outcome test is NOT a gate for the lock, the probe is
 *   c   PL-2.5 B19 / PL-3  a writer that archives several scripts holds the wave lock against a save of a script of ANOTHER slot
 *   d   PL-4.1    two managers adding the same client person at once: the brand-row lock turns the second into "already listed"
 */

// ───────────────────────────── a1: the set-link race (WaveService::update, F2) ─────────────────────────────

/** @return array{w: array<string, mixed>, wave: Wave, a: string, b: string} */
function lpLinkWorld(): array
{
    $w = WaveFixtures::world();
    WaveFixtures::armed();
    $a = WaveFixtures::waveCampaign($w['agency'], $w['brand']);
    $b = WaveFixtures::waveCampaign($w['agency'], $w['brand']);
    $wave = Wave::factory()->forBrand($w['agency']->id, $w['brand']->id)->create();

    return ['w' => $w, 'wave' => $wave, 'a' => $a->ulid, 'b' => $b->ulid];
}

/** @return list<array{0: ?string, 1: ?string}> before and after campaign of every wave.updated row, in id order */
function lpLinkChain(): array
{
    $chain = [];
    foreach (AuditLog::query()->where('action', 'wave.updated')->orderBy('id')->get() as $row) {
        $chain[] = [WaveFixtures::auditCampaign($row, 'before'), WaveFixtures::auditCampaign($row, 'after')];
    }

    return $chain;
}

it('a1 HOLD (PL-1 F2): a link edit waits for the wave row another edit holds, then re-reads that edit\'s link (its audit says "from A to B", not "from nothing to B")', function (): void {
    ['w' => $w, 'wave' => $wave, 'a' => $a, 'b' => $b] = lpLinkWorld();
    expect(L::database())->toEndWith('_test');

    $run = L::holdAndRun(
        fn () => $this->actingAs($w['admin'], 'web')->patchJson(WaveFixtures::wavesUrl($w['agency'], $w['brand'], $wave->ulid), ['campaign_id' => $a])->assertOk(),
        ['op' => 'wave_link', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $wave->id, 'user_id' => $w['admin']->id, 'campaign' => $b],
    );

    expect($run['waited'])->toBeTrue('the second edit must wait for the wave row')
        ->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(lpLinkChain())->toBe([[null, $a], [$a, $b]], 'the second edit did not re-read the first one\'s link')
        ->and(Wave::query()->findOrFail($wave->id)->campaign_id)->toBe(DB::table('campaigns')->where('ulid', $b)->value('id'));
});

it('a1 RACE (PL-1 F2): two link edits at the same moment, to different campaigns, leave one chain of audit rows and the last one linked', function (): void {
    ['w' => $w, 'wave' => $wave, 'a' => $a, 'b' => $b] = lpLinkWorld();
    $job = ['op' => 'wave_link', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $wave->id, 'user_id' => $w['admin']->id];

    $out = L::race([$job + ['campaign' => $a], $job + ['campaign' => $b]]);

    $chain = lpLinkChain();
    expect(array_column($out, 'result'))->toBe(['ok', 'ok'])
        ->and($chain)->toHaveCount(2)
        ->and($chain[0][0])->toBeNull()
        ->and($chain[1][0])->toBe($chain[0][1], 'the second audit row does not start where the first one ended: two edits read the same old link')
        ->and(Wave::query()->findOrFail($wave->id)->campaign_id)->toBe(DB::table('campaigns')->where('ulid', $chain[1][1])->value('id'));
});

// ───────────────────────────── a2: one tracker write (WaveStepService::add) ─────────────────────────────

it('a2 PROBE (PL-1.3): a tracker step add takes the wave row lock as its first locking read and holds it against a second connection', function (): void {
    $w = T::world();

    $seen = L::probeWhile('waves', $w['wave']->id, fn () => T::call($w['admin'], 'POST', T::url($w['agency'], $w['brand'], $w['wave'], 'steps'), ['stream' => 'ugc_video', 'name' => 'Extra step'])->assertCreated());

    // Two locking reads of the wave row: the provisioner's own (its transaction ends at once) and the add's. Counting both is what
    // makes this a proof of the ADD's lock: with only the add's lock removed one is left.
    expect($seen)->toHaveCount(2, 'the add took no wave lock of its own (the provisioner\'s lock is the other one)')
        ->and(in_array(false, $seen, true))->toBeFalse('a second connection was not refused while the add held the lock');
});

it('a2 RACE (PL-1.3): two adds in the same stream at the same moment get two different positions (NOT a gate for the lock: the unique index and one retry also give this)', function (): void {
    $w = T::world();
    $job = ['op' => 'step_add', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['admin']->id, 'stream' => 'ugc_video'];
    $before = (int) WaveStep::query()->where('wave_id', $w['wave']->id)->where('stream', 'ugc_video')->max('position');

    $out = L::race([$job + ['name' => 'Race one'], $job + ['name' => 'Race two']]);

    $positions = WaveStep::query()->where('wave_id', $w['wave']->id)->whereIn('name', ['Race one', 'Race two'])->orderBy('position')->pluck('position')->map(fn ($p): int => (int) $p)->all();
    expect(array_column($out, 'result'))->toBe(['ok', 'ok'])
        ->and($positions)->toBe([$before + 10, $before + 20]);
});

// ───────────────────────────── c: one writer that touches several scripts, against a script save ─────────────────────────────

/**
 * Slot SK has three live scripts (the writer archives all three); slot RO belongs to ANOTHER creator and has one script (the save).
 *
 * @return array{w: array<string, mixed>, slot: WaveCreator, mine: list<WaveScript>, other: WaveScript}
 */
function lpScriptWorld(): array
{
    $w = SF::world();
    [$slot] = SF::slot($w, 'SK');
    $mine = [SF::script($slot), SF::script($slot), SF::script($slot)];
    [$otherSlot] = SF::slot($w, 'RO');

    return ['w' => $w, 'slot' => $slot, 'mine' => $mine, 'other' => SF::script($otherSlot)];
}

/** @param  array<string, mixed>  $w */
function lpSaveJob(array $w, WaveScript $script): array
{
    $hook = SF::hooksOf($script)[0];

    return ['op' => 'hook_save', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['admin']->id,
        'script' => $script->ulid, 'hook' => $hook->ulid, 'text' => 'Saved while the writer was working', 'revision' => $script->revision];
}

it('c HOLD (PL-2.5 B19, PL-3): while a writer archives three scripts, a save of a script of ANOTHER creator waits, then succeeds (waits for the wave lock AND the tracker row lock: NOT a gate for lockWave alone, see c PROBE)', function (): void {
    ['w' => $w, 'slot' => $slot, 'mine' => $mine, 'other' => $other] = lpScriptWorld();

    $run = L::holdAndRun(
        fn () => S::call($w['admin'], 'DELETE', F::url($w, $slot->ulid), ['scripts' => 'archive'])->assertOk(),
        lpSaveJob($w, $other),
    );

    expect($run['waited'])->toBeTrue('the save of another creator\'s script must wait for the wave lock the writer holds')
        ->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(DB::table('wave_scripts')->whereIn('id', array_map(fn ($s) => $s->id, $mine))->whereNotNull('archived_at')->count())->toBe(3)
        ->and((int) DB::table('wave_scripts')->where('id', $other->id)->value('revision'))->toBe($other->revision + 1);
});

it('c HOLD (PL-3): a save of one of the three scripts the writer archives waits, and is then refused (the script is archived): held by the SCRIPT row lock too, so NOT a gate for the wave lock', function (): void {
    ['w' => $w, 'slot' => $slot, 'mine' => $mine] = lpScriptWorld();

    $run = L::holdAndRun(
        fn () => S::call($w['admin'], 'DELETE', F::url($w, $slot->ulid), ['scripts' => 'archive'])->assertOk(),
        lpSaveJob($w, $mine[1]),
    );

    expect($run['waited'])->toBeTrue()
        ->and($run['out']['result'] ?? null)->not->toBe('ok')
        ->and(DB::table('wave_scripts')->where('id', $mine[1]->id)->whereNotNull('archived_at')->count())->toBe(1);
});

it('c PROBE (PL-2.5 B19, PL-3): each writer that touches several scripts (Remove with archive, Replace carrying the scripts over, Replace archiving them) takes the wave lock as its FIRST statement and holds it against a second connection (the gate for StrategyGuard::lockWave)', function (): void {
    $w = SF::world();
    $probe = L::second();
    $slots = [];
    foreach (['remove, archive' => 'SK', 'replace, carry over' => 'SK', 'replace, archive' => 'RO'] as $name => $market) {
        [$slot] = SF::slot($w, $market);
        SF::script($slot);
        SF::script($slot);
        SF::script($slot);
        $slots[$name] = $slot;
    }
    $newCreator = fn () => F::applicant($w['campaign']);
    $calls = [
        'remove, archive' => fn () => S::call($w['admin'], 'DELETE', F::url($w, $slots['remove, archive']->ulid), ['scripts' => 'archive'])->assertOk(),
        'replace, carry over' => fn () => S::call($w['admin'], 'POST', F::url($w, $slots['replace, carry over']->ulid.'/replace'), ['creator' => $newCreator()->ulid])->assertOk(),
        'replace, archive' => fn () => S::call($w['admin'], 'POST', F::url($w, $slots['replace, archive']->ulid.'/replace'), ['creator' => $newCreator()->ulid, 'scripts' => 'archive'])->assertOk(),
    ];

    foreach ($calls as $name => $act) {
        $statements = [];
        $refused = [];
        DB::listen(function ($query) use ($probe, $w, &$statements, &$refused): void {
            if ($query->connection === $probe) {
                return;
            }
            $sql = strtolower($query->sql);
            if (DB::transactionLevel() >= 1) {
                $statements[] = $sql;
            }
            if (str_contains($sql, 'from "waves"') && str_contains($sql, 'for update')) {
                $refused[] = L::lockedByAnother($probe, 'waves', $w['wave']->id);
            }
        });
        $act();

        $first = $statements[0] ?? '';
        expect(str_contains($first, 'from "waves"') && str_contains($first, 'for update'))->toBeTrue("{$name}: the first statement of the transaction is not the wave lock (it is: {$first})")
            ->and($refused)->not->toBeEmpty()
            ->and($refused[0])->toBeTrue("{$name}: a second connection was not refused right after the wave lock");
    }
});

// ───────────────────────────── d: two managers add the same client person (PL-4.1 brand-row lock) ─────────────────────────────

/** @return array{w: array<string, mixed>} */
function lpPortalWorld(): array
{
    $w = P::world();
    P::armed();

    return ['w' => $w];
}

it('d HOLD (PL-4.1): a second manager adding the same person waits for the brand row, then is told "already listed" (not a database error)', function (): void {
    ['w' => $w] = lpPortalWorld();
    $email = 'ana@client.example.test';

    $run = L::holdAndRun(
        fn () => $this->actingAs($w['admin'], 'web')->postJson(P::url($w['agency'], $w['brand'], 'people'), ['name' => 'Ana Client', 'email' => $email])->assertCreated(),
        ['op' => 'person_add', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'user_id' => $w['manager']->id, 'name' => 'Ana Client', 'email' => $email],
    );

    expect($run['waited'])->toBeTrue('the second add must wait for the brand row')
        ->and($run['out']['result'] ?? null)->toBe('client_person.already_listed')
        ->and(DB::table('client_people')->where('brand_id', $w['brand']->id)->count())->toBe(1);
});

it('d RACE (PL-4.1): two managers adding the same person at the same moment: one is added, one is told "already listed", one row', function (): void {
    ['w' => $w] = lpPortalWorld();
    $job = ['op' => 'person_add', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'user_id' => $w['manager']->id, 'name' => 'Ana Client', 'email' => 'ana@client.example.test'];

    $out = L::race([$job, $job]);

    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['client_person.already_listed', 'ok'])
        ->and(DB::table('client_people')->where('brand_id', $w['brand']->id)->count())->toBe(1);
});
