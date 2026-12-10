<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Editing\Services\ClientAdBatches;
use App\Modules\Editing\Services\ClientAdConversation;
use App\Modules\Editing\Services\ClientAdDrafts;
use App\Modules\Editing\Services\ClientAdFeedback;
use App\Modules\Editing\Services\ClientAdMedia;
use App\Modules\Editing\Services\ClientAdSubmit;
use App\Modules\Editing\Services\EditingAdUploads;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl63Video;
use Tests\Support\Pl8Fixtures as P;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-8 Stage 1 Part 2 (plan §6): the races of the client round, with TWO real PostgreSQL connections (skipped on SQLite).
 *
 * LOCK ORDER: wave -> batch -> submission -> job(s) by id -> ad -> version. Submit, send again and Send to editor take the WAVE row FOR
 * UPDATE first (the board rule), then the BATCH row FOR UPDATE; a client comment takes only the batch row FOR SHARE and re-reads whether
 * the current sending was submitted; Send to editor then locks the submission; the finish of a new upload locks the job (PL-7.2).
 *
 *   S1 HOLD Submit holds the batch: a colleague's comment waits, then is refused (comment.batch_submitted); no unsubmitted comment
 *   S2 HOLD a colleague's comment holds the batch (FOR SHARE): Submit waits, then takes the comment into the submission
 *   S3 HOLD Submit holds the batch: send again waits, then sees the Submit and goes through (sending 2)
 *   S4 HOLD send again holds the batch: a colleague's Submit of sending 1 waits, then hears that the sending moved (submit.stale)
 *   S5 RACE two managers Send to editor at once: one client round per job; the other hears submission.forwarded
 *   S6 HOLD one Send to editor holds the submission: the second waits, then hears submission.forwarded
 *   S7 HOLD the finish of a REAL new upload (V2) of an ad that is out with the client holds the job: the brand's play is not blocked
 *      and names the SENT version (V1), during and after; the item keeps V1; the ad's current version is V2
 */

/** @return array<string, mixed> an approved job, every flag on, a batch sent (sending 1); the agency's tenancy set; a file store */
function p82World(): array
{
    $w = P::approved();
    $w['childStore'] = Pl63Fixtures::fileStore();
    expect(L::database())->toEndWith('_test');
    $w['batch'] = (string) P::send($w)->assertCreated()->json('data.id');
    $w['items'] = P::items($w['batch']);
    $w['item'] = $w['items'][0];
    P::allFlags();
    app(TenancyContext::class)->setAgencyId($w['agency']->id);

    return $w;
}

/** @return array<string, mixed> */
function p82Job(array $w, string $op, array $more = []): array
{
    return $more + ['op' => $op, 'editing' => true, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id,
        'user_id' => $w['manager']->id, 'store_dir' => $w['childStore']->root()];
}

/**
 * Zelda sets a draft on every item of the current sending (committed); `$changes` positions ask for changes with a note.
 *
 * @param  list<int>  $changes
 */
function p82DecideAll(array $w, array $changes = []): void
{
    foreach (P::current($w['batch']) as $i => $item) {
        in_array($i, $changes, true)
            ? app(ClientAdDrafts::class)->decide($w['zelda'], $item, 'changes_requested', 'Shorter, please.', 0)
            : app(ClientAdDrafts::class)->decide($w['zelda'], $item, 'approved', null, 0);
    }
}

function p82Unsubmitted(): int
{
    return EditingComment::query()->withoutGlobalScopes()->where('audience', EditingComment::CLIENT)->where('author_kind', EditingComment::BY_CLIENT)
        ->whereNull('client_submission_id')->count();
}

it('S1 HOLD: Submit holds the batch; a colleague\'s comment waits, then is refused (comment.batch_submitted); no unsubmitted comment', function (): void {
    $w = p82World();
    p82DecideAll($w);
    $run = L::holdAndRun(
        fn () => app(ClientAdSubmit::class)->submit($w['zelda'], P::batch($w['batch']), 1, 'req-p82-s1-submit'),
        p82Job($w, 'client_comment', ['person_id' => $w['ben']->id, 'item_id' => $w['item']->id, 'request_id' => 'req-p82-s1-comment']),
    );
    expect($run['waited'])->toBeTrue('the comment did not wait')->and($run['out']['result'] ?? null)->toBe('comment.batch_submitted')
        ->and(ClientAdSubmission::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(p82Unsubmitted())->toBe(0);
});

it('S2 HOLD: a colleague\'s comment holds the batch (FOR SHARE); Submit waits, then takes the comment into the submission', function (): void {
    $w = p82World();
    p82DecideAll($w);
    $run = L::holdAndRun(
        fn () => app(ClientAdConversation::class)->post($w['ben'], $w['item'], 100, 'A comment held open.', null, 'req-p82-s2-comment'),
        p82Job($w, 'client_submit', ['person_id' => $w['zelda']->id, 'batch_id' => P::batch($w['batch'])->id, 'send_number' => 1, 'request_id' => 'req-p82-s2-submit']),
    );
    $sub = ClientAdSubmission::query()->withoutGlobalScopes()->sole();
    expect($run['waited'])->toBeTrue('Submit did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and($sub->comment_count)->toBe(1)
        ->and(EditingComment::query()->withoutGlobalScopes()->where('request_id', 'req-p82-s2-comment')->sole()->client_submission_id)->toBe($sub->id)
        ->and(p82Unsubmitted())->toBe(0);
});

it('S3 HOLD: Submit holds the batch; send again waits, then sees the Submit and goes through (sending 2)', function (): void {
    $w = p82World();
    p82DecideAll($w);
    P::testOnlyNewVersion($w['item'], 'p82-s3');   // TEST FACTORY ONLY: a newer approved version, so send again has something new
    $run = L::holdAndRun(
        fn () => app(ClientAdSubmit::class)->submit($w['zelda'], P::batch($w['batch']), 1, 'req-p82-s3-submit'),
        p82Job($w, 'batch_send_again', ['batch' => $w['batch']]),
    );
    expect($run['waited'])->toBeTrue('send again did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(P::batch($w['batch'])->send_count)->toBe(2)
        ->and(ClientAdSubmission::query()->withoutGlobalScopes()->sole()->send_number)->toBe(1)
        ->and(P::current($w['batch']))->toHaveCount(1);
});

it('S4 HOLD: send again holds the batch; a colleague\'s Submit of sending 1 waits, then hears that the sending moved (submit.stale)', function (): void {
    $w = p82World();
    p82DecideAll($w);
    app(ClientAdSubmit::class)->submit($w['zelda'], P::batch($w['batch']), 1, 'req-p82-s4-first');
    P::testOnlyNewVersion($w['item'], 'p82-s4');   // TEST FACTORY ONLY
    $run = L::holdAndRun(
        fn () => app(ClientAdBatches::class)->sendAgain($w['agency'], $w['manager'], $w['batch']),
        p82Job($w, 'client_submit', ['person_id' => $w['ben']->id, 'batch_id' => P::batch($w['batch'])->id, 'send_number' => 1, 'request_id' => 'req-p82-s4-late']),
    );
    expect($run['waited'])->toBeTrue('Submit did not wait')->and($run['out']['result'] ?? null)->toBe('submit.stale')
        ->and(P::batch($w['batch'])->send_count)->toBe(2)
        ->and(ClientAdSubmission::query()->withoutGlobalScopes()->count())->toBe(1);
});

/** Sending 1 submitted with changes on the first ad; returns the submission's ulid. */
function p82Submitted(array $w): string
{
    p82DecideAll($w, [0]);
    app(ClientAdSubmit::class)->submit($w['zelda'], P::batch($w['batch']), 1, 'req-p82-submitted');

    return (string) ClientAdSubmission::query()->withoutGlobalScopes()->sole()->ulid;
}

it('S5 RACE: two managers Send to editor at once: one client round per job; the other hears submission.forwarded', function (): void {
    $w = p82World();
    $sub = p82Submitted($w);
    $out = L::race([
        p82Job($w, 'send_to_editor', ['submission' => $sub]),
        p82Job($w, 'send_to_editor', ['submission' => $sub, 'user_id' => $w['admin']->id]),
    ]);
    $results = [$out[0]['result'] ?? null, $out[1]['result'] ?? null];
    sort($results);
    expect($results)->toBe(['ok', 'submission.forwarded'])
        ->and(EditingRound::query()->withoutGlobalScopes()->where('reason', EditingRound::REASON_CLIENT)->count())->toBe(1)
        ->and(ClientAdSubmission::query()->withoutGlobalScopes()->sole()->forwarded_at)->not->toBeNull();
});

it('S6 HOLD: one Send to editor holds the submission; the second waits, then hears submission.forwarded; one round', function (): void {
    $w = p82World();
    $sub = p82Submitted($w);
    $run = L::holdAndRun(
        fn () => app(ClientAdFeedback::class)->sendToEditor($w['agency'], $w['manager'], $sub, []),
        p82Job($w, 'send_to_editor', ['submission' => $sub, 'user_id' => $w['admin']->id]),
    );
    expect($run['waited'])->toBeTrue('the second Send to editor did not wait')->and($run['out']['result'] ?? null)->toBe('submission.forwarded')
        ->and(EditingRound::query()->withoutGlobalScopes()->where('reason', EditingRound::REASON_CLIENT)->count())->toBe(1)
        ->and(ClientAdSubmission::query()->withoutGlobalScopes()->sole()->forwarded_by_user_id)->toBe($w['manager']->id);
});

it('S7 HOLD: the finish of a REAL new upload of an ad out with the client holds the job; the brand\'s play names the SENT version, during and after', function (): void {
    $w = p82World();
    $sub = p82Submitted($w);
    app(ClientAdFeedback::class)->sendToEditor($w['agency'], $w['manager'], $sub, []);
    $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($w['item']->ad_id)->firstOrFail();
    expect($ad->state)->toBe(EditingAd::CHANGES_REQUESTED);
    $sentKey = (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey($w['item']->ad_version_id)->value('object_key');

    // A real upload by the editor: start, every byte sent to the store, step A (begin) committed; the finish is held below.
    $bytes = Pl63Video::bytes();
    $up = app(EditingAdUploads::class)->start($w['agency'], $w['editor'], $ad->ulid, strlen($bytes), 'cut.mp4', 'video/mp4', null)['upload'];
    $v2 = EditingAdVersion::query()->withoutGlobalScopes()->where('ulid', $up)->firstOrFail();
    $w['childStore']->putPart((string) $v2->s3_upload_id, 1, $bytes);
    $begun = app(EditingAdUploads::class)->begin($v2, $w['editor'], []) ?? throw new RuntimeException('not begun');

    $run = L::holdAndRun(
        fn () => app(EditingAdUploads::class)->finish($begun, $w['editor']),
        p82Job($w, 'client_play', ['item_id' => $w['item']->id, 'new_version_id' => $v2->id]),
    );
    expect($run['out']['result'] ?? null)->toBe('ok')
        ->and($run['out']['sent_key'] ?? null)->toBeTrue()
        ->and($run['out']['new_key'] ?? null)->toBeFalse();

    // After the commit: V2 is the ad's current version; the item still names V1, and the brand's play still signs V1.
    $newKey = (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v2->id)->value('object_key');
    expect(EditingAd::query()->withoutGlobalScopes()->whereKey($ad->id)->value('current_version_id'))->toBe($v2->id)
        ->and(ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($w['item']->id)->value('ad_version_id'))->toBe($w['item']->ad_version_id)
        ->and($newKey)->not->toBe($sentKey);
    $url = rawurldecode((string) ClientAdMedia::play(ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($w['item']->id)->firstOrFail())['url']);
    expect(str_contains($url, $sentKey))->toBeTrue()
        ->and(str_contains($url, $newKey))->toBeFalse();
    $after = L::race([p82Job($w, 'client_play', ['item_id' => $w['item']->id, 'new_version_id' => $v2->id])]);
    expect($after[0]['sent_key'] ?? null)->toBeTrue()->and($after[0]['new_key'] ?? null)->toBeFalse();
});
