<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Editing\Services\EditingAdReader;
use App\Modules\Editing\Services\EditingAdUploads;
use App\Modules\Editing\Services\EditingAssignments;
use App\Modules\Editing\Services\EditingComments;
use App\Modules\Editing\Services\EditingReview;
use App\Modules\Strategy\Handoff\HandoffSendService;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl63Video;
use Tests\Support\Pl71Fixtures as F;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-7.3 step i: the races of the review and the revision round, with TWO real PostgreSQL connections (skipped on SQLite). Each side is
 * a real service call: the test's own connection (HOLD: its locks held in an open transaction) or a child process
 * (tests/Support/lockproof_child.php).
 *
 * LOCK ORDER (plan §4): wave -> card -> job -> round -> ad -> version -> comment; no lock across a call to the store. A decision, a
 * comment (add, edit, remove, tick) and the resubmit all start with the JOB lock, so on one job they run one after the other; an upload's
 * finish takes the job lock too (PL-7.2); Send update takes the brief's jobs.
 *
 *   B1 RACE two reviewers decide one ad (approve, ask for changes): one decision; the other is told it was decided
 *   B2 HOLD a reviewer's approval holds the job: a second reviewer's ask waits, then is told it was decided
 *   B3 HOLD the finish of a new version holds the job: a decision on the version the reviewer watched waits, then is refused (a newer
 *      version arrived); no decision row
 *   B4 HOLD the resubmit holds the job: a comment waits, then goes in on the resubmitted version
 *   B5 HOLD a comment holds the job: the resubmit waits, then goes through; the comment is kept
 *   B6 HOLD an ask for changes on another ad holds the job: the resubmit waits, then is refused (that ad is not fixed yet)
 *   B7 HOLD the resubmit holds the job: an ask for changes waits, then opens round 2
 *   B8 HOLD an approval holds the job: Send update (the hook's words changed) waits; then the approved ad is back in review, marked changed
 *   B9 HOLD Send update holds the job: an approval waits, then goes through on the version it named
 *   B10 HOLD (PL-7.3 walk C1) the finish of a new version holds the job: a reply under a comment of the old version waits, then is
 *      refused (replies closed); no reply row. Control: with nothing held, a reply goes in at once.
 */

/** @return array<string, mixed> a job in review: three ads with a first version each (30 s), real files, the agency's tenancy set */
function p73World(): array
{
    $w = F::sent();
    $w = ['store' => Pl63Fixtures::fileStore()] + $w;
    F::submitAndApprove($w);
    $w += ['job' => F::job($w)];
    F::allFlags();
    app(TenancyContext::class)->setAgencyId($w['agency']->id);
    app(EditingAssignments::class)->claim($w['agency'], $w['editor'], $w['job']->ulid);
    expect(L::database())->toEndWith('_test');
    $ads = [];
    $versions = [];
    foreach (app(EditingAdReader::class)->page($w['agency'], $w['editor'], $w['job']->ulid)['ads'] as $a) {
        $ads[] = (string) $a['id'];
        $versions[] = p73Upload($w, (string) $a['id']);
    }
    app(EditingAdReader::class)->submit($w['agency'], $w['editor'], $w['job']->ulid);

    return $w + ['ads' => $ads, 'versions' => $versions];
}

/** A whole upload by the editor (30 s reported). Returns the version's ulid. */
function p73Upload(array $w, string $ad): string
{
    return (string) app(EditingAdUploads::class)->complete($w['agency'], $w['editor'], p73Sent($w, $ad), ['width' => null, 'height' => null, 'duration_ms' => 30_000])['id'];
}

/** An upload started and every byte sent, not finished. */
function p73Sent(array $w, string $ad): string
{
    $bytes = Pl63Video::bytes();
    $up = app(EditingAdUploads::class)->start($w['agency'], $w['editor'], $ad, strlen($bytes), 'cut.mp4', 'video/mp4', null)['upload'];
    $w['store']->putPart((string) p73Version($up)->s3_upload_id, 1, $bytes);

    return $up;
}

function p73Version(string $ulid): EditingAdVersion
{
    return EditingAdVersion::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
}

function p73Ad(string $ulid): EditingAd
{
    return EditingAd::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
}

/** @return array<string, mixed> */
function p73Job(array $w, string $op, array $more = []): array
{
    return $more + ['op' => $op, 'editing' => true, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id,
        'user_id' => $w['manager']->id, 'store_dir' => $w['store']->root()];
}

/** Ad 1 sent back and its second version uploaded: the round is open and ready to resubmit. Returns the new version's ulid. */
function p73SentBackAndFixed(array $w): string
{
    app(EditingReview::class)->changes($w['agency'], $w['manager'], $w['ads'][0], $w['versions'][0], 'Shorter.');

    return (string) app(EditingAdUploads::class)->complete($w['agency'], $w['editor'], p73Sent($w, $w['ads'][0]), ['width' => null, 'height' => null, 'duration_ms' => 30_000])['id'];
}

it('B1 RACE: two reviewers decide one ad at once: one decision row; the other is told it was already decided', function (): void {
    $w = p73World();
    $out = L::race([
        p73Job($w, 'ad_approve', ['ad' => $w['ads'][0], 'version' => $w['versions'][0]]),
        p73Job($w, 'ad_changes', ['ad' => $w['ads'][0], 'version' => $w['versions'][0], 'user_id' => $w['staff']->id]),
    ]);
    $results = [$out[0]['result'] ?? null, $out[1]['result'] ?? null];
    sort($results);
    expect($results)->toBe(['editing.already_decided', 'ok'])
        ->and(EditingAdDecision::query()->withoutGlobalScopes()->where('ad_id', p73Ad($w['ads'][0])->id)->count())->toBe(1)
        ->and(EditingRound::query()->withoutGlobalScopes()->count())->toBe(p73Ad($w['ads'][0])->state === EditingAd::CHANGES_REQUESTED ? 1 : 0);
});

it('B2 HOLD: a reviewer\'s approval holds the job; a second reviewer\'s ask waits, then is told it was decided', function (): void {
    $w = p73World();
    $run = L::holdAndRun(
        fn () => app(EditingReview::class)->approve($w['agency'], $w['manager'], $w['ads'][0], $w['versions'][0]),
        p73Job($w, 'ad_changes', ['ad' => $w['ads'][0], 'version' => $w['versions'][0], 'user_id' => $w['staff']->id]),
    );
    expect($run['waited'])->toBeTrue('the second decision did not wait')->and($run['out']['result'] ?? null)->toBe('editing.already_decided')
        ->and(p73Ad($w['ads'][0])->state)->toBe(EditingAd::APPROVED)->and(EditingAdDecision::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(EditingRound::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('B3 HOLD: the finish of a new version holds the job; a decision on the version watched waits, then is refused; no decision row', function (): void {
    $w = p73World();
    app(EditingReview::class)->changes($w['agency'], $w['manager'], $w['ads'][0], $w['versions'][0], 'Shorter.');
    $v = app(EditingAdUploads::class)->begin(p73Version(p73Sent($w, $w['ads'][0])), $w['editor'], ['duration_ms' => 30_000]) ?? throw new RuntimeException('not begun');
    $before = EditingAdDecision::query()->withoutGlobalScopes()->count();
    $run = L::holdAndRun(
        fn () => app(EditingAdUploads::class)->finish($v, $w['editor']),
        p73Job($w, 'ad_approve', ['ad' => $w['ads'][0], 'version' => $w['versions'][0]]),
    );
    expect($run['waited'])->toBeTrue('the decision did not wait')->and($run['out']['result'] ?? null)->toBe('editing.version_changed')
        ->and(EditingAdDecision::query()->withoutGlobalScopes()->count())->toBe($before)
        ->and(p73Ad($w['ads'][0])->current_version_id)->toBe($v->id)->and(p73Version($v->ulid)->status)->toBe('uploaded');
});

it('B4 HOLD: the resubmit holds the job; a comment waits, then goes in on the resubmitted version', function (): void {
    $w = p73World();
    $v2 = p73SentBackAndFixed($w);
    $run = L::holdAndRun(
        fn () => app(EditingReview::class)->resubmit($w['agency'], $w['editor'], $w['job']->ulid),
        p73Job($w, 'comment_add', ['version' => $v2, 'request_id' => 'req-lock-b4-0001']),
    );
    expect($run['waited'])->toBeTrue('the comment did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(F::fresh($w['job'])->state)->toBe(EditingJob::IN_REVIEW)
        ->and(EditingComment::query()->withoutGlobalScopes()->where('ad_version_id', p73Version($v2)->id)->count())->toBe(1);
});

it('B5 HOLD: a comment holds the job; the resubmit waits, then goes through; the comment is kept', function (): void {
    $w = p73World();
    $v2 = p73SentBackAndFixed($w);
    $run = L::holdAndRun(
        fn () => app(EditingComments::class)->create($w['agency'], $w['manager'], $v2, 100, 'Held comment', null, 'req-lock-b5-0001'),
        p73Job($w, 'job_resubmit', ['job' => $w['job']->ulid, 'user_id' => $w['editor']->id]),
    );
    expect($run['waited'])->toBeTrue('the resubmit did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(F::fresh($w['job'])->state)->toBe(EditingJob::IN_REVIEW)->and(EditingComment::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('B6 HOLD: an ask for changes on another ad holds the job; the resubmit waits, then is refused (that ad is not fixed)', function (): void {
    $w = p73World();
    p73SentBackAndFixed($w);
    $run = L::holdAndRun(
        fn () => app(EditingReview::class)->changes($w['agency'], $w['staff'], $w['ads'][1], $w['versions'][1], 'This one too.'),
        p73Job($w, 'job_resubmit', ['job' => $w['job']->ulid, 'user_id' => $w['editor']->id]),
    );
    expect($run['waited'])->toBeTrue('the resubmit did not wait')->and($run['out']['result'] ?? null)->toBe('editing.ads_not_fixed')
        ->and(F::fresh($w['job'])->state)->toBe(EditingJob::CHANGES_REQUESTED)->and(EditingRound::query()->withoutGlobalScopes()->sole()->state)->toBe('open');
});

it('B7 HOLD: the resubmit holds the job; an ask for changes waits, then opens round 2', function (): void {
    $w = p73World();
    p73SentBackAndFixed($w);
    $run = L::holdAndRun(
        fn () => app(EditingReview::class)->resubmit($w['agency'], $w['editor'], $w['job']->ulid),
        p73Job($w, 'ad_changes', ['ad' => $w['ads'][1], 'version' => $w['versions'][1]]),
    );
    expect($run['waited'])->toBeTrue('the ask did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(F::fresh($w['job'])->state)->toBe(EditingJob::CHANGES_REQUESTED)->and(F::fresh($w['job'])->round)->toBe(2)
        ->and(EditingRound::query()->withoutGlobalScopes()->orderBy('number')->pluck('state')->all())->toBe(['resubmitted', 'open']);
});

it('B8 HOLD: an approval holds the job; Send update (the hook\'s words changed) waits; then the approved ad is back in review, marked changed', function (): void {
    $w = p73World();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    $run = L::holdAndRun(
        fn () => app(EditingReview::class)->approve($w['agency'], $w['manager'], $w['ads'][0], $w['versions'][0]),
        p73Job($w, 'handoff_update', ['user_id' => $w['admin']->id, 'slot' => $w['slot']->ulid]),
    );
    expect($run['waited'])->toBeTrue('Send update did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(p73Ad($w['ads'][0])->state)->toBe(EditingAd::IN_REVIEW)->and(p73Ad($w['ads'][0])->changed_since_upload)->toBeTrue()
        ->and(EditingAdDecision::query()->withoutGlobalScopes()->count())->toBe(1)->and(F::fresh($w['job'])->state)->toBe(EditingJob::IN_REVIEW);
});

it('B9 HOLD: Send update holds the job; an approval waits, then goes through on the version it named', function (): void {
    $w = p73World();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    $run = L::holdAndRun(
        fn () => app(HandoffSendService::class)->update($w['brand'], $w['wave'], $w['agency'], $w['admin'], $w['slot']->ulid),
        p73Job($w, 'ad_approve', ['ad' => $w['ads'][0], 'version' => $w['versions'][0]]),
    );
    expect($run['waited'])->toBeTrue('the approval did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(p73Ad($w['ads'][0])->state)->toBe(EditingAd::APPROVED)->and(p73Ad($w['ads'][0])->changed_since_upload)->toBeTrue();
});

it('B10 HOLD (C1): the finish of a new version holds the job; a reply on the old version waits, then is refused (replies closed)', function (): void {
    $w = p73World();
    $comment = (string) app(EditingComments::class)->create($w['agency'], $w['manager'], $w['versions'][0], 1500, 'Shorter here.', null, 'req-lock-b10-c001')['id'];
    // control: with nothing held, the editor's reply goes in at once
    $control = L::finish(L::spawn(p73Job($w, 'comment_reply', ['comment' => $comment, 'request_id' => 'req-lock-b10-r001', 'user_id' => $w['editor']->id])));
    expect($control['result'] ?? null)->toBe('ok');
    app(EditingReview::class)->changes($w['agency'], $w['manager'], $w['ads'][0], $w['versions'][0], 'Shorter.');
    $v = app(EditingAdUploads::class)->begin(p73Version(p73Sent($w, $w['ads'][0])), $w['editor'], ['duration_ms' => 30_000]) ?? throw new RuntimeException('not begun');
    $run = L::holdAndRun(
        fn () => app(EditingAdUploads::class)->finish($v, $w['editor']),
        p73Job($w, 'comment_reply', ['comment' => $comment, 'request_id' => 'req-lock-b10-r002', 'user_id' => $w['editor']->id]),
    );
    expect($run['waited'])->toBeTrue('the reply did not wait')->and($run['out']['result'] ?? null)->toBe('editing.replies_closed')
        ->and(EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->count())->toBe(1)
        ->and(p73Ad($w['ads'][0])->current_version_id)->toBe($v->id);
});
