<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl63Video;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.2 steps b, e and g: the ads follow the hooks of the job's version (plan §1.4); submit is per job and needs an uploaded version
 * on every ad; after it the editor cannot upload and nothing moves the job further; a job with a final ad uploaded cannot be given
 * back by its editor and its creator cannot be asked to re-film; the agency's bell rings on submit (no mail).
 */

function pl72CardStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

/**
 * Rewrite the hooks of the job's frozen version (as a new approved version with other hooks would).
 *
 * @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $edit
 */
function pl72Hooks(EditingJob $job, callable $edit): void
{
    // A version is frozen: a NEW version row with the other hooks, and the job moved to it (what Send update does).
    $v = WaveScriptVersion::query()->withoutGlobalScopes()->whereKey($job->script_version_id)->firstOrFail();
    $content = (array) $v->content;
    $content['hooks'] = array_values($edit(array_values((array) ($content['hooks'] ?? []))));
    $next = $v->replicate();
    $next->forceFill(['ulid' => (string) Str::ulid(), 'content' => $content, 'number' => (int) WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $v->script_id)->max('number') + 1])->save();
    EditingJob::query()->withoutGlobalScopes()->whereKey($job->id)->update(['script_version_id' => $next->id]);
}

/** @return list<array<string, mixed>> the hooks of the job's frozen version */
function pl72HooksOf(EditingJob $job): array
{
    $content = (array) WaveScriptVersion::query()->withoutGlobalScopes()->whereKey($job->script_version_id)->firstOrFail()->content;
    $out = [];
    foreach ((array) ($content['hooks'] ?? []) as $h) {
        $out[] = (array) $h;
    }

    return $out;
}

function pl72Bells(User $u): int
{
    return Notification::query()->where('recipient_user_id', $u->id)->where('type', NotificationType::EditingJobSubmitted->value)->count();
}

it('(b) a hook that leaves the version retires its ad (versions kept, hidden); it comes back uploaded; a new hook is a new empty ad', function (): void {
    $w = A::claimed();
    $ads = A::ads($w);
    $first = (string) $ads[0]['id'];
    A::upload($w, $first)->assertOk();
    $gone = pl72HooksOf(F::fresh($w['job']))[0];
    pl72Hooks(F::fresh($w['job']), function (array $hooks): array {
        $hooks = array_slice($hooks, 1);
        $hooks[] = ['ref' => 'new-hook-ref', 'letter' => 'Z', 'position' => 9, 'shot_type' => 'selfie', 'visual_description' => 'New', 'texts' => []];

        return $hooks;
    });
    $now = A::ads($w);
    $last = $now[count($now) - 1];
    expect(array_column($now, 'id'))->not->toContain($first)->and($last['code'])->toBe('Z')->and($last['state'])->toBe('empty')
        ->and(A::ad($first)->state)->toBe(EditingAd::RETIRED)->and(A::ad($first)->retired_at)->not->toBeNull()
        ->and(EditingAdVersion::query()->withoutGlobalScopes()->where('ad_id', A::ad($first)->id)->where('status', 'uploaded')->count())->toBe(1);
    A::start($w, $first, 5000)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ad_retired');

    pl72Hooks(F::fresh($w['job']), fn (array $hooks): array => array_merge([$gone], $hooks));
    $back = A::ads($w);
    expect($back[0]['id'])->toBe($first)->and($back[0]['state'])->toBe('uploaded')->and(A::ad($first)->retired_at)->toBeNull();
});

it('(b) an upload being sent to an ad whose hook left is aborted; nothing of it stays in the store', function (): void {
    $w = A::claimed();
    $first = (string) A::ads($w)[0]['id'];
    $up = (string) A::start($w, $first, 5000)->assertCreated()->json('data.upload');
    pl72Hooks(F::fresh($w['job']), fn (array $hooks): array => array_slice($hooks, 1));
    A::ads($w);
    expect(A::version($up)->status)->toBe('aborted')->and(A::version($up)->object_deleted_at)->not->toBeNull()->and(A::store()->openUploads())->toBe(0);
});

it('(b) Send update that changes the hooks: the same ads, an uploaded one marked changed, an approved one back to uploaded', function (): void {
    $w = A::claimed();
    [$one, $two, $three] = array_column(A::ads($w), 'id');
    A::upload($w, (string) $one)->assertOk();
    A::upload($w, (string) $two)->assertOk();
    A::ad((string) $two)->forceFill(['state' => EditingAd::APPROVED])->save();   // PL-7.3 approves; set by hand here
    $count = EditingAd::query()->withoutGlobalScopes()->count();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();

    $ads = A::ads($w);   // the read that syncs
    expect(array_column($ads, 'id'))->toBe([$one, $two, $three])
        ->and(array_column($ads, 'changed_since_upload'))->toBe([true, true, false])
        ->and(array_column($ads, 'state'))->toBe(['uploaded', 'uploaded', 'empty'])
        ->and(EditingAd::query()->withoutGlobalScopes()->count())->toBe($count);
    // a new upload clears the mark
    A::upload($w, (string) $one)->assertOk()->assertJsonPath('data.number', 2);
    expect(A::ad((string) $one)->changed_since_upload)->toBeFalse();
});

it('(e) submit needs a version on every ad; it names the ads still missing', function (): void {
    $w = A::claimed();
    $ads = A::ads($w);
    A::submit($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ads_missing')->assertJsonPath('errors.0.meta.missing', array_column($ads, 'position'));
    A::upload($w, (string) $ads[0]['id'])->assertOk();
    A::submit($w)->assertStatus(409)->assertJsonPath('errors.0.meta.missing', array_slice(array_column($ads, 'position'), 1));
    expect(A::page($w)->json('data.can.submit'))->toBeFalse()->and(F::fresh($w['job'])->state)->toBe(EditingJob::EDITING);
});

it('(e) submit is refused while an upload of the job is open', function (): void {
    $w = A::claimed();
    A::uploadAll($w);
    A::start($w, (string) A::ads($w)[0]['id'], 5000)->assertCreated();
    expect(A::page($w)->json('data.can.submit'))->toBeFalse();
    A::submit($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.upload_in_progress');
});

it('(e)(g)(h) submit: the job and its ads go in review, the revision moves, audited with ids, the agency bell rings, no mail', function (): void {
    $w = A::claimed();
    A::uploadAll($w);
    Mail::fake();
    expect(A::page($w)->json('data.can.submit'))->toBeTrue();
    $rev = F::fresh($w['job'])->revision;
    $page = A::submit($w)->assertOk()->json('data');
    expect($page['job']['state'])->toBe('in_review')->and(array_unique(array_column($page['ads'], 'state')))->toBe(['in_review'])
        ->and($page['can'])->toBe(['upload' => false, 'submit' => false, 'release' => false])
        ->and(F::fresh($w['job'])->revision)->toBe($rev + 1)->and(pl72CardStage($w))->toBe('in_edits');

    $row = AuditLog::query()->where('action', 'editing.job_submitted')->sole();
    expect(F::meta($row))->toBe(['job_id' => $w['job']->id, 'wave_id' => $w['wave']->id, 'ad_count' => count($page['ads'])]);

    expect(pl72Bells($w['admin']))->toBe(1)->and(pl72Bells($w['manager']))->toBe(1)
        ->and(pl72Bells($w['staff']))->toBe(0)->and(pl72Bells($w['editor']))->toBe(0);
    $bell = Notification::query()->where('recipient_user_id', $w['admin']->id)->where('type', 'editing.job_submitted')->sole();
    // PL-7.3 walk C10: the same ulids again under the route keys the bell's destination reads.
    expect($bell->data)->toBe(['job' => $w['job']->ulid, 'wave' => $w['wave']->ulid, 'brand' => $w['brand']->ulid,
        'job_ulid' => $w['job']->ulid, 'wave_ulid' => $w['wave']->ulid, 'brand_ulid' => $w['brand']->ulid]);
    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

it('(g) the staff member recorded as having assigned the job is told too (staff cannot assign today: recorded by hand, as in PL-7.1)', function (): void {
    $w = A::claimed();
    DB::table('editing_jobs')->where('id', $w['job']->id)->update(['assigned_by_user_id' => $w['staff']->id]);
    A::uploadAll($w);
    A::submit($w)->assertOk();
    expect(pl72Bells($w['staff']))->toBe(1)->and(pl72Bells($w['manager']))->toBe(1);
});

it('(e) after submit: no upload, no second submit, no give-back; nothing moves the job further', function (): void {
    $w = A::claimed();
    A::uploadAll($w);
    A::submit($w)->assertOk();
    $ad = (string) A::ads($w)[0]['id'];
    A::start($w, $ad, 5000)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ad_locked');
    A::submit($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.already_submitted');
    F::as($w['editor'])->postJson(F::jobUrl($w, $w['job'], '/unassign'), ['revision' => F::fresh($w['job'])->revision])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.release_after_upload');
    expect(F::fresh($w['job'])->state)->toBe('in_review')->and(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id);
});

it('(e) one final ad uploaded: the editor cannot give the job back (before it they can); the agency still can and the card stays In edits', function (): void {
    $w = A::claimed();
    expect(A::page($w)->json('data.can.release'))->toBeTrue();   // positive control: no cut yet
    A::upload($w, (string) A::ads($w)[0]['id'])->assertOk();
    expect(A::page($w)->json('data.can.release'))->toBeFalse()
        ->and(F::as($w['editor'])->getJson(F::jobUrl($w, $w['job']))->json('data.can.release'))->toBeFalse();
    F::as($w['editor'])->postJson(F::jobUrl($w, $w['job'], '/unassign'), ['revision' => F::fresh($w['job'])->revision])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.release_after_upload');

    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/unassign'), ['revision' => F::fresh($w['job'])->revision])->assertOk();
    expect(F::fresh($w['job'])->editor_user_id)->toBeNull()->and(pl72CardStage($w))->toBe('in_edits');
});

it('(e) before a cut the editor gives the job back (the positive control of the rule above)', function (): void {
    $w = A::claimed();
    A::ads($w);
    F::as($w['editor'])->postJson(F::jobUrl($w, $w['job'], '/unassign'), ['revision' => F::fresh($w['job'])->revision])->assertOk();
    expect(F::fresh($w['job'])->editor_user_id)->toBeNull();
});

it('(e) a job with a final ad uploaded: its creator cannot be asked to re-film, even with no editor on it', function (): void {
    $w = A::claimed();
    A::upload($w, (string) A::ads($w)[0]['id'])->assertOk();
    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/unassign'), ['revision' => F::fresh($w['job'])->revision])->assertOk();
    $clip = Pl63Fixtures::reviewFiles($w)[0]['clip']['id'];
    F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$clip}/refilm"), ['note' => 'Too dark.'])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');
});

it('(e) reassigned: the file stays, attributed to its uploader; the new editor sees it and uploads V2; the old one is told the job is not theirs', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    A::upload($w, $ad)->assertOk();
    $open = (string) A::start($w, (string) A::ads($w)[1]['id'], 5000)->json('data.upload');
    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/assign'), ['editor' => $w['editor2']->ulid, 'revision' => F::fresh($w['job'])->revision])->assertOk();

    $v1 = A::page($w, $w['editor2'])->assertOk()->json('data.ads.0.versions.0');
    expect($v1['uploaded_by']['id'])->toBe($w['editor']->ulid)->and($v1['number'])->toBe(1);
    F::as($w['editor'])->getJson(F::url($w, "/ad-uploads/{$open}"))->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.not_your_job');
    A::page($w, $w['editor'])->assertNotFound();
    A::upload($w, $ad, 'mp4', [], $w['editor2'])->assertOk()->assertJsonPath('data.number', 2);
    // the open upload the first editor left on the second ad is taken over by the new editor
    A::start($w, (string) A::ads($w, $w['editor2'])[1]['id'], 5000, [], $w['editor2'])->assertCreated();
    expect(A::version($open)->status)->toBe('aborted');
});

it('(b) the hook changes WHILE a file is being sent: the file is kept as the new version and the ad says the script changed since it', function (): void {
    $w = A::claimed();
    [$one, $two] = array_column(A::ads($w), 'id');
    $bytes = Pl63Video::bytes();
    $before = (string) A::start($w, (string) $one, strlen($bytes))->assertCreated()->json('data.upload');
    A::putAll($before, $bytes);
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
    A::complete($w, $before)->assertOk()->assertJsonPath('data.number', 1);
    expect(A::ad((string) $one)->changed_since_upload)->toBeTrue()->and(A::ad((string) $one)->current_version_id)->toBe(A::version($before)->id);
    // Control: a file STARTED after the change is cut for the new hook: no mark.
    A::upload($w, (string) $two)->assertOk();
    expect(A::ad((string) $two)->changed_since_upload)->toBeFalse();
});
