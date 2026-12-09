<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdDraft;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Services\ClientAdBatches;
use App\Modules\Editing\Services\ClientAdDrafts;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl8Fixtures as P;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-8 Stage 1 Part 1: the races of client batches and the brand's drafts, with TWO real PostgreSQL connections (skipped on SQLite).
 *
 * LOCK ORDER (plan §4): job(s) by id -> batch -> draft. Send locks the jobs it sends (FOR UPDATE, by id) before it reads their ads and
 * the live batches; withdraw and the downloads switch lock the batch row; a draft decision locks the batch row, then the draft row; a
 * client comment takes the batch row FOR SHARE (many comments at once, none during a withdraw).
 *
 *   C1 RACE two people of the brand decide one ad at once, both from revision 0: one draft; the other is told it is stale
 *   C2 HOLD a withdraw holds the batch: a decision and a comment of the brand wait, then are refused (the fixed not-found); no row
 *   C3 RACE two sends of the same job in two new batches at once: one batch; the other is told the job is with the client already
 *   C4 PROBE the send holds each job row while it reads the ads' current versions, so the finish of a new version (which takes the job
 *      lock, PL-7.2) cannot slip between the read and the item insert. (A new version of an APPROVED ad cannot be uploaded in Part 1;
 *      the full HOLD with a real upload belongs to Part 2's client round.)
 */

/** @return array<string, mixed> an approved job, every flag on, a batch sent; the agency's tenancy set */
function p8World(bool $send = true): array
{
    $w = P::approved();
    $w['childStore'] = Pl63Fixtures::fileStore();   // the child process's store (a folder); the world's own `store` is in memory
    expect(L::database())->toEndWith('_test');
    if ($send) {
        $w['batch'] = (string) P::send($w)->assertCreated()->json('data.id');
        $w['item'] = P::items($w['batch'])[0];
    }
    P::allFlags();
    app(TenancyContext::class)->setAgencyId($w['agency']->id);

    return $w;
}

/** @return array<string, mixed> */
function p8Job(array $w, string $op, array $more = []): array
{
    return $more + ['op' => $op, 'editing' => true, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id,
        'user_id' => $w['manager']->id, 'store_dir' => $w['childStore']->root()];
}

it('C1 RACE: two people of the brand decide one ad from revision 0 at once: one draft; the other is told it is stale', function (): void {
    $w = p8World();
    $out = L::race([
        p8Job($w, 'client_decide', ['person_id' => $w['zelda']->id, 'item_id' => $w['item']->id, 'decision' => 'approved', 'revision' => 0]),
        p8Job($w, 'client_decide', ['person_id' => $w['ben']->id, 'item_id' => $w['item']->id, 'decision' => 'changes_requested', 'note' => 'No.', 'revision' => 0]),
    ]);
    $results = [$out[0]['result'] ?? null, $out[1]['result'] ?? null];
    sort($results);
    expect($results)->toBe(['ok', 'stale'])
        ->and(ClientAdDraft::query()->withoutGlobalScopes()->where('item_id', $w['item']->id)->count())->toBe(1)
        ->and(ClientAdDraft::query()->withoutGlobalScopes()->sole()->revision)->toBe(1);
});

it('C2 HOLD: a withdraw holds the batch; a decision (and, below, a comment) of the brand waits, then is refused; no row', function (string $op, array $more): void {
    $w = p8World();
    $run = L::holdAndRun(
        fn () => app(ClientAdBatches::class)->withdraw($w['agency'], $w['manager'], $w['batch']),
        p8Job($w, $op, $more + ['person_id' => $w['zelda']->id, 'item_id' => $w['item']->id]),
    );
    expect($run['waited'])->toBeTrue("{$op} did not wait")->and($run['out']['result'] ?? null)->toBe('not_found')
        ->and(P::batch($w['batch'])->state)->toBe(ClientAdBatch::WITHDRAWN)
        ->and(ClientAdDraft::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(EditingComment::query()->withoutGlobalScopes()->where('audience', 'client')->count())->toBe(0);
})->with([
    'a decision' => ['client_decide', ['decision' => 'approved', 'revision' => 0]],
    'a comment' => ['client_comment', ['request_id' => 'req-lock-p8-c2-01']],
]);

it('C2 control: with nothing held, the same decision goes in at once', function (): void {
    $w = p8World();
    $out = L::race([p8Job($w, 'client_decide', ['person_id' => $w['zelda']->id, 'item_id' => $w['item']->id, 'decision' => 'approved', 'revision' => 0])]);
    expect($out[0]['result'] ?? null)->toBe('ok')->and(ClientAdDraft::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('C2 reverse HOLD: a draft decision holds the batch; the withdraw waits, then goes through', function (): void {
    $w = p8World();
    $run = L::holdAndRun(
        fn () => app(ClientAdDrafts::class)->decide($w['zelda'], $w['item'], 'approved', null, 0),
        p8Job($w, 'batch_withdraw', ['batch' => $w['batch']]),
    );
    expect($run['waited'])->toBeTrue('the withdraw did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(P::batch($w['batch'])->state)->toBe(ClientAdBatch::WITHDRAWN);
});

it('C3 RACE: two sends of the same job in two new batches at once: one batch; the other is told the job is with the client', function (): void {
    $w = p8World(false);
    $out = L::race([
        p8Job($w, 'batch_send', ['wave' => $w['wave']->ulid, 'name' => 'Race one', 'job' => $w['job']->ulid]),
        p8Job($w, 'batch_send', ['wave' => $w['wave']->ulid, 'name' => 'Race two', 'job' => $w['job']->ulid]),
    ]);
    $results = [$out[0]['result'] ?? null, $out[1]['result'] ?? null];
    sort($results);
    expect($results)->toBe(['batch.job_in_live_batch', 'ok'])
        ->and(ClientAdBatch::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(ClientAdBatchItem::query()->withoutGlobalScopes()->count())->toBe(count($w['ads']));
});

it('C4 PROBE: the send holds the job row while it reads the ads\' current versions; the item pins what it read', function (): void {
    $w = p8World(false);
    $seen = L::probeWhile('editing_jobs', $w['job']->id, fn () => app(ClientAdBatches::class)->send($w['agency'], $w['manager'], $w['wave']->ulid, 'Probe', [$w['job']->ulid], true, null));
    expect($seen)->not->toBe([])->and(array_unique($seen))->toBe([true]);
    $batch = ClientAdBatch::query()->withoutGlobalScopes()->sole();
    foreach (ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->get() as $item) {
        expect($item->ad_version_id)->toBe(EditingAd::query()->withoutGlobalScopes()->whereKey($item->ad_id)->value('current_version_id'));
    }
    // Control: with nothing held, the probe gets the row.
    expect(L::lockedByAnother(L::second(), 'editing_jobs', $w['job']->id))->toBeFalse();
});
