<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingAdReader;
use App\Modules\Editing\Services\EditingAdUploads;
use App\Modules\Editing\Services\EditingAssignments;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Handoff\HandoffSendService;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl63Video;
use Tests\Support\Pl71Fixtures as F;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-7.2 step i: the races of final ads, with TWO real PostgreSQL connections (skipped on SQLite). Each side is a real service call: the
 * test's own connection (HOLD: the locks are held in an open transaction) or a child process (tests/Support/lockproof_child.php). The
 * two share one file-backed object store.
 *
 * LOCK ORDER (plan §4): wave -> card -> job -> ad -> version; no lock is held across a call to the store. An upload's start takes job ->
 * ad -> version after the store made the multipart upload; its finish takes job -> ad -> version (A), lets go for the store (B), and takes
 * job -> ad -> version again (C). Submit, a give-back and a reassignment take the job lock (the last two after the wave lock); a removal
 * takes agency -> membership -> wave -> jobs; Send update takes the brief's jobs.
 *
 *   A1 RACE two first reads of the upload page: the ads are made once
 *   A2 RACE two starts of an upload to one ad: one opens, the other is told an upload is open
 *   A3 HOLD a start holds job, ad and version: a second start waits, then is told an upload is open
 *   A4 HOLD a finish (C) holds the job: a reassignment waits; the file is kept, attributed to its uploader
 *   A5 HOLD a finish (C) holds the job: the uploader's removal waits; the file is kept, attributed to them
 *   A6 HOLD a reassignment holds the job: the old editor's finish waits, then is refused (not your job); no version
 *   A7 HOLD a finish (C) of the last ad holds the job: submit waits, then goes through
 *   A8 RACE submit and the finish of the last ad: never a job in review with an ad missing; the file is never lost
 *   A9 HOLD a first finish (C) holds the job: the editor's give-back waits, then is refused (a cut exists)
 *   A10 HOLD the editor's give-back holds the job: their first finish waits, then is refused; no version
 *   A11 HOLD Send update holds the brief's jobs: a finish waits; the file is kept and the ad says the script changed since it
 */

/** @return array<string, mixed> a claimed job, real files, a platform admin, the agency's tenancy set */
function p72World(): array
{
    $w = F::sent();
    $w = ['store' => Pl63Fixtures::fileStore()] + $w;
    F::submitAndApprove($w);
    $w += ['job' => F::job($w), 'platform' => User::factory()->createOne(['type' => UserType::PlatformAdmin, 'two_factor_confirmed_at' => now()])];
    F::allFlags();
    app(TenancyContext::class)->setAgencyId($w['agency']->id);
    app(EditingAssignments::class)->claim($w['agency'], $w['editor'], $w['job']->ulid);
    expect(L::database())->toEndWith('_test');

    return $w;
}

/** @return array<string, mixed> */
function p72Job(array $w, string $op, array $more = []): array
{
    return $more + ['op' => $op, 'editing' => true, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id,
        'user_id' => $w['editor']->id, 'creator_id' => $w['creator']->id, 'assignment' => $w['assignment']->ulid, 'store_dir' => $w['store']->root()];
}

/** @return list<string> the job's ad ulids (made by a first read) */
function p72Ads(array $w): array
{
    $page = app(EditingAdReader::class)->page($w['agency'], $w['editor'], $w['job']->ulid);

    return array_values(array_map(static fn (array $a): string => (string) $a['id'], $page['ads']));
}

/** An upload started and every byte sent, not finished. Returns its ulid. */
function p72Sent(array $w, string $ad, ?User $as = null): string
{
    $bytes = Pl63Video::bytes();
    $up = app(EditingAdUploads::class)->start($w['agency'], $as ?? $w['editor'], $ad, strlen($bytes), 'cut.mp4', 'video/mp4', null)['upload'];
    $v = p72Version($up);
    $w['store']->putPart((string) $v->s3_upload_id, 1, $bytes);

    return $up;
}

/** Step A done and committed: the row is `completing`; returns it for finish(). */
function p72Begun(array $w, string $up): EditingAdVersion
{
    return app(EditingAdUploads::class)->begin(p72Version($up), $w['editor'], []) ?? throw new RuntimeException('not begun');
}

function p72Version(string $ulid): EditingAdVersion
{
    return EditingAdVersion::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
}

function p72Ad(string $ulid): EditingAd
{
    return EditingAd::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
}

/** Every ad but the last gets a version; the last gets an upload with every byte sent. Returns that upload. */
function p72AllButLast(array $w): string
{
    $ads = p72Ads($w);
    $last = array_pop($ads) ?? throw new RuntimeException('The job has no ad.');
    foreach ($ads as $ad) {
        app(EditingAdUploads::class)->complete($w['agency'], $w['editor'], p72Sent($w, $ad), []);
    }

    return p72Sent($w, $last);
}

it('A1 RACE: two first reads of the upload page make the ads once; both see the same ads', function (): void {
    $w = p72World();
    expect(EditingAd::query()->withoutGlobalScopes()->count())->toBe(0);
    $out = L::race([p72Job($w, 'ads_read', ['job' => $w['job']->ulid]), p72Job($w, 'ads_read', ['job' => $w['job']->ulid])]);
    expect($out[0]['result'] ?? null)->toBe('ok')->and($out[1]['result'] ?? null)->toBe('ok')
        ->and($out[0]['ads'])->toBe($out[1]['ads'])
        ->and(EditingAd::query()->withoutGlobalScopes()->count())->toBe(count($out[0]['ads']))
        ->and(count($out[0]['ads']))->toBeGreaterThan(1);
});

it('A2 RACE: two starts of an upload to one ad: one opens, the other is told an upload is open; one open upload in the store', function (): void {
    $w = p72World();
    $ad = p72Ads($w)[0];
    $start = p72Job($w, 'ad_start', ['ad' => $ad, 'size' => 5000]);
    $out = L::race([$start, $start]);
    $results = [$out[0]['result'] ?? null, $out[1]['result'] ?? null];
    sort($results);
    expect($results)->toBe(['editing.upload_in_progress', 'ok'])
        ->and(EditingAdVersion::query()->withoutGlobalScopes()->whereIn('status', EditingAdVersion::OPEN)->count())->toBe(1)
        ->and($w['store']->openUploads())->toBe(1);
});

it('A3 HOLD: a start holds the job, the ad and the version; a second start waits, then is told an upload is open', function (): void {
    $w = p72World();
    $ad = p72Ads($w)[0];
    $run = L::holdAndRun(
        fn () => app(EditingAdUploads::class)->start($w['agency'], $w['editor'], $ad, 5000, 'cut.mp4', 'video/mp4', null),
        p72Job($w, 'ad_start', ['ad' => $ad, 'size' => 5000]),
    );
    expect($run['waited'])->toBeTrue('the second start did not wait')->and($run['out']['result'] ?? null)->toBe('editing.upload_in_progress')
        ->and(EditingAdVersion::query()->withoutGlobalScopes()->whereIn('status', EditingAdVersion::OPEN)->count())->toBe(1);
});

it('A4 HOLD: a finish holds the job; a reassignment waits; the file is kept as V1, attributed to its uploader; the new editor is on the job', function (): void {
    $w = p72World();
    $ad = p72Ads($w)[0];
    $v = p72Begun($w, p72Sent($w, $ad));
    $run = L::holdAndRun(
        fn () => app(EditingAdUploads::class)->finish($v, $w['editor']),
        p72Job($w, 'editing_assign', ['user_id' => $w['manager']->id, 'job' => $w['job']->ulid, 'editor' => $w['editor2']->ulid, 'revision' => F::fresh($w['job'])->revision]),
    );
    $kept = p72Version($v->ulid);
    expect($run['waited'])->toBeTrue('the reassignment did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and($kept->status)->toBe('uploaded')->and($kept->number)->toBe(1)->and($kept->uploaded_by_user_id)->toBe($w['editor']->id)
        ->and(p72Ad($ad)->current_version_id)->toBe($kept->id)->and(F::fresh($w['job'])->editor_user_id)->toBe($w['editor2']->id);
});

it('A5 HOLD: a finish holds the job; the uploader\'s removal waits; the file is kept, attributed to them', function (): void {
    $w = p72World();
    $ad = p72Ads($w)[0];
    $v = p72Begun($w, p72Sent($w, $ad));
    $run = L::holdAndRun(
        fn () => app(EditingAdUploads::class)->finish($v, $w['editor']),
        p72Job($w, 'member_remove', ['user_id' => $w['platform']->id, 'member_id' => $w['editor']->id]),
    );
    $kept = p72Version($v->ulid);
    expect($run['waited'])->toBeTrue('the removal did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and($kept->status)->toBe('uploaded')->and($kept->uploaded_by_user_id)->toBe($w['editor']->id)
        ->and(F::fresh($w['job'])->editor_user_id)->toBeNull();
});

it('A6 HOLD: a reassignment holds the job; the old editor\'s finish waits, then is refused (not your job); no version is made', function (): void {
    $w = p72World();
    $ad = p72Ads($w)[0];
    $up = p72Sent($w, $ad);
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->assign($w['agency'], $w['manager'], $w['job']->ulid, $w['editor2']->ulid, F::fresh($w['job'])->revision),
        p72Job($w, 'ad_complete', ['upload' => $up]),
    );
    expect($run['waited'])->toBeTrue('the finish did not wait')->and($run['out']['result'] ?? null)->toBe('editing.not_your_job')
        ->and(p72Version($up)->status)->toBe('uploading')->and(p72Version($up)->number)->toBeNull()
        ->and(p72Ad($ad)->current_version_id)->toBeNull();
});

it('A7 HOLD: the finish of the last ad holds the job; submit waits, then goes through with every ad in review', function (): void {
    $w = p72World();
    $v = p72Begun($w, p72AllButLast($w));
    $run = L::holdAndRun(fn () => app(EditingAdUploads::class)->finish($v, $w['editor']), p72Job($w, 'ad_submit', ['job' => $w['job']->ulid]));
    expect($run['waited'])->toBeTrue('submit did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(F::fresh($w['job'])->state)->toBe(EditingJob::IN_REVIEW)
        ->and(EditingAd::query()->withoutGlobalScopes()->where('job_id', $w['job']->id)->where('state', '!=', EditingAd::IN_REVIEW)->count())->toBe(0);
});

it('A8 RACE: submit and the finish of the last ad: the file is never lost; the job is in review only with every ad uploaded', function (): void {
    $w = p72World();
    $up = p72AllButLast($w);
    $out = L::race([p72Job($w, 'ad_complete', ['upload' => $up]), p72Job($w, 'ad_submit', ['job' => $w['job']->ulid])]);
    expect($out[0]['result'] ?? null)->toBe('ok')->and(p72Version($up)->status)->toBe('uploaded');
    $job = F::fresh($w['job']);
    if (($out[1]['result'] ?? null) === 'ok') {
        expect($job->state)->toBe(EditingJob::IN_REVIEW);
    } else {
        expect($out[1]['result'] ?? null)->toBeIn(['editing.ads_missing', 'editing.upload_in_progress'])->and($job->state)->toBe(EditingJob::EDITING);
    }
    expect(EditingAd::query()->withoutGlobalScopes()->where('job_id', $w['job']->id)->whereNull('current_version_id')->count())->toBe(0);
});

it('A9 HOLD: a first finish holds the job; the editor\'s give-back waits, then is refused because a cut exists', function (): void {
    $w = p72World();
    $v = p72Begun($w, p72Sent($w, p72Ads($w)[0]));
    $run = L::holdAndRun(
        fn () => app(EditingAdUploads::class)->finish($v, $w['editor']),
        p72Job($w, 'editing_unassign', ['job' => $w['job']->ulid, 'revision' => F::fresh($w['job'])->revision]),
    );
    expect($run['waited'])->toBeTrue('the give-back did not wait')->and($run['out']['result'] ?? null)->toBe('editing.release_after_upload')
        ->and(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id)->and(p72Version($v->ulid)->status)->toBe('uploaded');
});

it('A10 HOLD: the editor\'s give-back holds the job; their first finish waits, then is refused; no version is made', function (): void {
    $w = p72World();
    $up = p72Sent($w, p72Ads($w)[0]);
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->unassign($w['agency'], $w['editor'], $w['job']->ulid, F::fresh($w['job'])->revision),
        p72Job($w, 'ad_complete', ['upload' => $up]),
    );
    expect($run['waited'])->toBeTrue('the finish did not wait')->and($run['out']['result'] ?? null)->toBe('editing.not_your_job')
        ->and(F::fresh($w['job'])->editor_user_id)->toBeNull()
        ->and(EditingAdVersion::query()->withoutGlobalScopes()->where('status', 'uploaded')->count())->toBe(0);
});

it('A11 HOLD: Send update holds the brief\'s jobs; a finish waits; the file is kept and the ad says the script changed since it', function (): void {
    $w = p72World();
    $ad = p72Ads($w)[0];
    $up = p72Sent($w, $ad);
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    $before = F::fresh($w['job'])->script_version_id;
    $run = L::holdAndRun(
        fn () => app(HandoffSendService::class)->update($w['brand'], $w['wave'], $w['agency'], $w['admin'], $w['slot']->ulid),
        p72Job($w, 'ad_complete', ['upload' => $up]),
    );
    expect($run['waited'])->toBeTrue('the finish did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(F::fresh($w['job'])->script_version_id)->not->toBe($before)
        ->and(p72Version($up)->status)->toBe('uploaded')->and(p72Ad($ad)->changed_since_upload)->toBeTrue();
});
