<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\WaveEditingSettings;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Handoff\ApprovedScriptSet;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersion;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.1 step B (a), (b), (g): the editing tables, and the jobs following the footage (plan §1.3, §1.4).
 *  - a job per script of the brief is made ONCE, when the creator's whole footage is approved, never before; `ready`, due from the wave;
 *  - with `editing_enabled` off the footage code makes no job and runs no query of an editing table;
 *  - a re-film before anyone edits puts the job on hold, and the next approval wakes it; after a claim a re-film is refused;
 *  - Send update moves the job to the new script version; with an editor on it the job keeps the editor and says the script changed;
 *  - a script that left the brief puts its job on hold for good;
 *  - a claim moves the board card to "In edits".
 */

function pl71CardStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

/** @return list<string> every SQL statement run by the callback */
function pl71Queries(callable $act): array
{
    $sql = [];
    DB::listen(static function ($q) use (&$sql): void {
        $sql[] = (string) $q->sql;
    });
    $act();

    return $sql;
}

it('(a) the four tables exist with their keys; one job per brief and script is a database rule', function (): void {
    foreach (['wave_editing_settings', 'editing_jobs', 'editing_job_messages', 'brand_editing_kit_files'] as $table) {
        expect(DB::getSchemaBuilder()->hasTable($table))->toBeTrue($table);
    }
    $w = F::approved();
    $job = $w['job'];
    $copy = array_diff_key($job->getAttributes(), array_flip(['id', 'ulid', 'created_at', 'updated_at']));

    expect(fn () => DB::transaction(fn () => DB::table('editing_jobs')->insert($copy + ['ulid' => (string) str()->ulid(), 'created_at' => now(), 'updated_at' => now()])))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(F::jobs($w))->toBe(1);
});

it('(a) on PostgreSQL the CHECKs refuse a state, a source, notes over 4000, a message over 2000 and a kit file over 500 MB', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The CHECK constraints are PostgreSQL only; run on PostgreSQL by file.');
    }
    $w = F::approved();
    $id = $w['job']->id;
    // Each refusal must come from the named CHECK (not from another rule), so a missing CHECK turns the test red.
    $bad = static fn (Closure $q, string $check) => expect(static function () use ($q): void {
        DB::transaction(static function () use ($q): void {
            $q();
        });
    })->toThrow(QueryException::class, $check);

    $bad(fn () => DB::table('editing_jobs')->where('id', $id)->update(['state' => 'nonsense']), 'chk_editing_jobs_state');
    $bad(fn () => DB::table('editing_jobs')->where('id', $id)->update(['assignment_source' => 'stolen']), 'chk_editing_jobs_source');
    $bad(fn () => DB::table('editing_jobs')->where('id', $id)->update(['notes' => str_repeat('x', 4001)]), 'chk_editing_jobs_notes');
    // positive controls: the edge values are accepted
    DB::table('editing_jobs')->where('id', $id)->update(['state' => 'editing', 'assignment_source' => 'claimed', 'notes' => str_repeat('x', 4000)]);
    expect(F::fresh($w['job'])->state)->toBe('editing');

    $msg = ['ulid' => (string) str()->ulid(), 'agency_id' => $w['agency']->id, 'job_id' => $id, 'author_user_id' => $w['admin']->id, 'request_id' => 'req-00001', 'created_at' => now(), 'updated_at' => now()];
    $bad(fn () => DB::table('editing_job_messages')->insert($msg + ['body' => str_repeat('y', 2001)]), 'chk_ejm_body');
    $bad(fn () => DB::table('editing_job_messages')->insert($msg + ['body' => '']), 'chk_ejm_body');
    DB::table('editing_job_messages')->insert($msg + ['body' => str_repeat('y', 2000)]);

    $kit = ['ulid' => (string) str()->ulid(), 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'kind' => 'music', 'status' => 'uploading',
        'original_filename' => 'a.mp3', 'object_key' => 'k/'.str()->ulid(), 'part_size' => 16_777_216, 'started_at' => now(), 'last_activity_at' => now(), 'expires_at' => now()->addDays(2), 'uploaded_by_user_id' => $w['admin']->id, 'created_at' => now(), 'updated_at' => now()];
    $bad(fn () => DB::table('brand_editing_kit_files')->insert($kit + ['declared_bytes' => 524_288_001]), 'chk_bekf_declared');
    $bad(fn () => DB::table('brand_editing_kit_files')->insert(array_merge($kit, ['kind' => 'virus', 'declared_bytes' => 1])), 'chk_bekf_kind');
    DB::table('brand_editing_kit_files')->insert($kit + ['declared_bytes' => 524_288_000]);
    expect(DB::table('brand_editing_kit_files')->count())->toBe(1);
});

it('(b) makes the job once, when the WHOLE footage is approved: none after the first approval, one after the last; ready, due ten days before go-live', function (): void {
    Carbon::setTestNow('2026-12-08 10:00:00');
    $w = F::sent(lines: 1);
    Pl63Fixtures::fillAndSubmit($w);
    $files = array_values(array_filter(Pl63Fixtures::reviewFiles($w), static fn (array $f): bool => $f['clip'] !== null));
    expect(count($files))->toBeGreaterThan(1);

    F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$files[0]['clip']['id']}/approve"))->assertOk();
    expect(F::jobs($w))->toBe(0);

    F::approveAll($w);
    expect(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::APPROVED)->and(F::jobs($w))->toBe(1);
    $job = F::job($w);
    $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($w['brief']->id)->firstOrFail();
    $sent = ApprovedScriptSet::sentIds($brief);
    expect($job->state)->toBe(EditingJob::READY)
        ->and($job->editor_user_id)->toBeNull()
        ->and($job->script_id)->toBe($w['script']->id)
        ->and($job->script_version_id)->toBe($sent[$w['script']->id])
        ->and($job->creator_id)->toBe($w['creator']->id)
        ->and($job->due_on?->toDateString())->toBe(Carbon::parse($w['wave']->refresh()->go_live_on)->subDays(10)->toDateString());

    $audit = AuditLog::query()->where('action', 'editing.job_created')->sole();
    $meta = F::meta($audit);
    expect(array_keys($meta))->toBe(['job_id', 'wave_id', 'brief_id', 'script_id', 'script_version_id'])
        ->and(array_filter($meta, static fn ($v): bool => ! is_int($v)))->toBe([]);

    // Approving again (nothing left to approve) or settling again makes no second job.
    DB::transaction(fn () => EditingJobs::follow($brief, Pl63Fixtures::submission($w), EditingJobs::CAUSE_APPROVED, null));
    expect(F::jobs($w))->toBe(1)->and(AuditLog::query()->where('action', 'editing.job_created')->count())->toBe(1);
});

it('(b) the due date follows the wave spec\'s days', function (): void {
    $w = F::sent();
    WaveEditingSettings::query()->create(['agency_id' => $w['agency']->id, 'wave_id' => $w['wave']->id, 'aspect_ratios' => ['9:16'], 'edits_due_days_before_go_live' => 3, 'revision' => 0]);
    F::submitAndApprove($w);
    expect(F::job($w)->due_on?->toDateString())->toBe(Carbon::parse($w['wave']->refresh()->go_live_on)->subDays(3)->toDateString());

});

it('(b) with editing_enabled OFF, approving the whole footage makes no job and runs no query of an editing table; on, it does (control)', function (): void {
    $w = F::sent();
    Pl63Fixtures::fillAndSubmit($w);
    Feature::deactivate(EditingEnabled::NAME);
    $sql = pl71Queries(function () use ($w): void {
        foreach (Pl63Fixtures::reviewFiles($w) as $file) {
            if ($file['clip'] !== null && $file['state'] === 'uploaded') {
                Pl62Fixtures::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$file['clip']['id']}/approve"))->assertOk();
            }
        }
    });
    expect(Feature::active(EditingEnabled::NAME))->toBeFalse()
        ->and(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::APPROVED)
        ->and(F::jobs($w))->toBe(0)
        ->and(array_values(array_filter($sql, static fn (string $s): bool => (bool) preg_match('/editing_job|wave_editing|brand_editing/', $s))))->toBe([]);

    // Control: the same world, the flag on, a settle makes the job and the query log shows the editing table.
    F::allFlags();
    $sql = pl71Queries(fn () => DB::transaction(fn () => EditingJobs::follow($w['brief']->refresh(), Pl63Fixtures::submission($w), EditingJobs::CAUSE_APPROVED, null)));
    expect(F::jobs($w))->toBe(1)
        ->and(array_values(array_filter($sql, static fn (string $s): bool => str_contains($s, 'editing_jobs'))))->not->toBe([]);
});

it('(b) a re-film asked before anyone edits puts the job ON HOLD (out of the pool); the next approval wakes it, still one job', function (): void {
    $w = F::approved();
    $first = Pl63Fixtures::reviewFiles($w)[0];
    F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$first['clip']['id']}/refilm"), ['note' => 'Too dark.'])->assertOk();
    $held = F::fresh($w['job']);
    expect($held->state)->toBe(EditingJob::ON_HOLD)->and(EditingJobs::inPool($held))->toBeFalse()->and($held->revision)->toBe(1);
    expect(F::meta(AuditLog::query()->where('action', 'editing.job_changed')->latest('id')->firstOrFail()))
        ->toMatchArray(['job_id' => $held->id, 'state' => 'on_hold', 'cause' => 'refilm']);

    // A claim of a job on hold is refused.
    F::claim($w, $held)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.on_hold');

    // She films it again; the agency approves: the job is ready again, in the pool, and there is still one.
    foreach (Pl63Fixtures::slots($w) as $slot) {
        if ($slot['state'] === 'refilm_asked') {
            Pl63Fixtures::upload($w, $slot['id']);
        }
    }
    F::as($w['user'])->postJson(Pl63Fixtures::creatorUrl($w, '/submit'), ['broll_acknowledged' => true])->assertOk();
    F::approveAll($w);
    $woke = F::fresh($w['job']);
    expect($woke->state)->toBe(EditingJob::READY)->and(EditingJobs::inPool($woke))->toBeTrue()->and(F::jobs($w))->toBe(1);
});

it('(b)(g) once an editor has claimed the job the card is "In edits" and a re-film is refused; before the claim it was allowed (control above)', function (): void {
    $w = F::approved();
    $before = pl71CardStage($w);
    expect($before)->not->toBe('in_edits');

    F::claim($w, $w['job'])->assertOk()->assertJsonPath('data.state', 'editing');
    expect(pl71CardStage($w))->toBe('in_edits');

    $first = Pl63Fixtures::reviewFiles($w)[0];
    F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$first['clip']['id']}/refilm"), ['note' => 'Too dark.'])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');
    expect(F::fresh($w['job'])->state)->toBe(EditingJob::EDITING)
        ->and(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::APPROVED);
});

it('(b) the job refuses a re-film by itself even if the card was moved back by hand (the second check, under the job lock)', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    // Put the card back to "submitted" by hand: the stage check passes, the job check must still refuse.
    $card = BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail();
    $boardId = $card->column->board_id ?? throw new RuntimeException('The card has no column.');
    $submitted = $card->column()->getRelated()->newQuery()->withoutGlobalScopes()->where('board_id', $boardId)->where('stage_key', 'submitted')->firstOrFail();
    $card->forceFill(['column_id' => $submitted->id])->save();
    expect(pl71CardStage($w))->toBe('submitted');

    $first = Pl63Fixtures::reviewFiles($w)[0];
    F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$first['clip']['id']}/refilm"), ['note' => 'Too dark.'])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');
});

it('(b) Send update: a job with no editor follows the new version; ready only while the footage is approved', function (): void {
    $w = F::approved();
    $v1 = $w['job']->script_version_id;
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better line');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();

    $job = F::fresh($w['job']);
    $approved = Pl63Fixtures::submission($w)->refresh()->state === FootageSubmission::APPROVED;
    expect($job->script_version_id)->not->toBe($v1)
        ->and($job->state)->toBe($approved ? EditingJob::READY : EditingJob::ON_HOLD)
        ->and($job->script_changed_at)->toBeNull()
        ->and(F::jobs($w))->toBe(1);
});

it('(b) Send update under an editor: the job keeps its editor, follows the version, says the script changed and rings the editor\'s bell', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    $v1 = F::fresh($w['job'])->script_version_id;
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better line');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();

    $job = F::fresh($w['job']);
    expect($job->editor_user_id)->toBe($w['editor']->id)
        ->and($job->state)->toBe(EditingJob::EDITING)
        ->and($job->script_version_id)->not->toBe($v1)
        ->and($job->script_changed_at)->not->toBeNull();
    $bell = Notification::query()->where('recipient_user_id', $w['editor']->id)->where('type', NotificationType::EditingScriptChanged->value)->sole();
    // PL-7.3 walk C10: the same ulids again under the route keys the bell's destination reads.
    expect($bell->data)->toBe(['job' => $job->ulid, 'wave' => $w['wave']->ulid, 'brand' => $w['brand']->ulid,
        'job_ulid' => $job->ulid, 'wave_ulid' => $w['wave']->ulid, 'brand_ulid' => $w['brand']->ulid]);
});

it('(b) a script that left the brief puts its job on hold for good, editor or not; it never wakes', function (): void {
    $w = F::approved();
    $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($w['brief']->id)->firstOrFail();
    $version = HandoffBriefVersion::query()->where('brief_id', $brief->id)->where('number', $brief->current_version)->firstOrFail();
    HandoffBriefVersionScript::query()->where('version_id', $version->id)->where('script_id', $w['script']->id)->delete();

    DB::transaction(fn () => EditingJobs::follow($brief, Pl63Fixtures::submission($w), EditingJobs::CAUSE_UPDATE, null));
    $job = F::fresh($w['job']);
    expect($job->state)->toBe(EditingJob::ON_HOLD)->and($job->script_removed_at)->not->toBeNull()->and(EditingJobs::inPool($job))->toBeFalse();

    DB::transaction(fn () => EditingJobs::follow($brief, Pl63Fixtures::submission($w), EditingJobs::CAUSE_APPROVED, null));
    expect(F::fresh($w['job'])->state)->toBe(EditingJob::ON_HOLD)->and(F::jobs($w))->toBe(1);
});
