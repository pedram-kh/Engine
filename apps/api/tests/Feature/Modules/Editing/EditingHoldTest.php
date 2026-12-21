<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk, part 4 (Pedram's ruling 2026-12-21): a job made when the footage is approved is HELD. No editor sees it on any route until
 * the agency (admin, manager) releases it to the pool or puts an editor on it. Every "cannot" has its positive control in the same test.
 */

function holdBells(User $u): int
{
    return Notification::query()->where('recipient_user_id', $u->id)->where('type', NotificationType::EditingPoolGrew->value)->count();
}

function holdAudits(string $action): int
{
    return AuditLog::query()->where('action', $action)->count();
}

/** One more held job of the same wave: a copy of the first, on another script of the brief's creator. */
function holdAnother(array $w, int $number = 2): EditingJob
{
    $row = (array) DB::table('editing_jobs')->where('id', $w['job']->id)->first();
    unset($row['id']);
    $script = (array) DB::table('wave_scripts')->where('id', $row['script_id'])->first();
    unset($script['id']);
    $scriptId = DB::table('wave_scripts')->insertGetId(['ulid' => (string) Str::ulid(), 'number' => $number] + $script);
    $id = DB::table('editing_jobs')->insertGetId(['ulid' => (string) Str::ulid(), 'script_id' => $scriptId] + $row);

    return EditingJob::query()->withoutGlobalScopes()->findOrFail($id);
}

it('an approved footage makes a HELD job: ready, held since now, not in the pool, and no editor hears of it', function (): void {
    $w = F::held();
    $job = $w['job'];
    expect($job->state)->toBe('ready')->and($job->held_at)->not->toBeNull()->and($job->released_at)->toBeNull()
        ->and(EditingJobs::isHeld($job))->toBeTrue()->and(EditingJobs::inPool($job))->toBeFalse()
        ->and(holdBells($w['editor']))->toBe(0)->and(holdAudits('editing.job_created'))->toBe(1);
});

it('no editor learns of a held job, on any route: the answer is the one of a job that does not exist', function (string $method, string $suffix, array $body, string $control): void {
    config(['app.debug' => false]);   // the answer as production gives it: no stack trace
    $w = F::held();
    $real = ['EDITOR' => $w['editor']->ulid, 'CLIP' => [collect(Pl63Fixtures::reviewFiles($w))->pluck('clip.id')->filter()->first()]];
    $body = array_map(static fn (mixed $v): mixed => is_string($v) ? ($real[$v] ?? $v) : $v, $body);
    $call = static fn (User $u, string $job, int $revision = 0) => F::as($u)->json($method, F::url($w, "/jobs/{$job}{$suffix}"), array_key_exists('revision', $body) ? ['revision' => $revision] + $body : $body);

    $held = $call($w['editor'], $w['job']->ulid)->assertNotFound();
    $none = $call($w['editor'], (string) Str::ulid())->assertNotFound();
    expect(F::body($held))->toBe(F::body($none))->and(F::fresh($w['job'])->revision)->toBe(0);

    if ($control === 'agency') {
        expect($call($w['admin'], $w['job']->ulid)->status())->toBe(200);

        return;
    }
    // A route only an editor uses: it answers them once the job is released and theirs.
    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertOk();
    if ($suffix !== '/claim') {
        F::claim($w, $w['job'])->assertOk();
    }
    expect($call($w['editor'], $w['job']->ulid, F::fresh($w['job'])->revision)->status())->not->toBe(404);
})->with([
    'the job page' => ['GET', '', [], 'agency'],
    'claim' => ['POST', '/claim', [], 'editor'],
    'assign' => ['POST', '/assign', ['editor' => 'EDITOR', 'revision' => 0], 'agency'],
    'release' => ['POST', '/release', ['revision' => 0], 'agency'],
    'give back' => ['POST', '/unassign', ['revision' => 0], 'editor'],
    'notes' => ['PUT', '/notes', ['notes' => 'x', 'revision' => 0], 'agency'],
    'due date' => ['PUT', '/due', ['due_on' => null, 'revision' => 0], 'agency'],
    'clip links' => ['POST', '/footage/links', ['files' => 'CLIP'], 'agency'],
    'the questions' => ['GET', '/messages', [], 'agency'],
    'a question' => ['POST', '/messages', ['body' => 'hello', 'request_id' => 'req-hold-0001'], 'agency'],
    'the ads' => ['GET', '/ads', [], 'agency'],
    'send for review' => ['POST', '/submit', ['revision' => 0], 'editor'],
    'the review' => ['GET', '/review', [], 'agency'],
    'the rounds' => ['GET', '/revisions', [], 'agency'],
    'send again' => ['POST', '/resubmit', ['revision' => 0], 'editor'],
]);

it('the lists, the counts, the wave\'s settings, the brand kit and an upload to its ad say nothing of a held job to an editor', function (): void {
    $w = F::held();
    $list = static fn (User $u, string $scope): array => array_column(F::as($u)->getJson(F::url($w, "/jobs?scope={$scope}"))->assertOk()->json('data'), 'id');
    $ready = static fn (): int => F::as($w['editor'])->getJson(F::url($w, '/jobs/counts'))->assertOk()->json('data.ready_to_edit');
    F::as($w['admin'])->getJson(F::jobUrl($w, $w['job'], '/ads'))->assertOk();
    $ad = EditingAd::query()->withoutGlobalScopes()->where('job_id', $w['job']->id)->first();

    expect($list($w['editor'], 'pool'))->toBe([])->and($list($w['editor'], 'mine'))->toBe([])->and($ready())->toBe(0)
        ->and($list($w['admin'], 'all'))->toBe([$w['job']->ulid])->and($list($w['staff'], 'all'))->toBe([$w['job']->ulid]);
    F::as($w['editor'])->getJson(F::url($w, "/waves/{$w['wave']->ulid}/settings"))->assertNotFound();
    F::as($w['editor'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/kit"))->assertNotFound();
    F::as($w['editor'])->getJson(F::url($w, "/waves/{$w['wave']->ulid}/deliverables"))->assertNotFound();
    if ($ad !== null) {
        F::as($w['editor'])->postJson(F::url($w, "/ads/{$ad->ulid}/uploads"), ['filename' => 'a.mp4', 'size' => 10, 'mime' => 'video/mp4'])->assertNotFound();
    }

    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertOk();
    expect($list($w['editor'], 'pool'))->toBe([$w['job']->ulid])->and($ready())->toBe(1);
});

it('an editor with a job of the wave does not find the held one in the wave\'s numbers; the agency does', function (): void {
    $w = F::held();
    $second = holdAnother($w);
    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/assign'), ['editor' => $w['editor']->ulid, 'revision' => 0])->assertOk();
    $read = static fn (User $u): array => F::as($u)->getJson(F::url($w, "/waves/{$w['wave']->ulid}/deliverables"))->assertOk()->json('data');

    expect($read($w['editor'])['counts']['jobs'])->toBe(1)->and($read($w['admin'])['counts']['jobs'])->toBe(2)
        ->and((string) json_encode($read($w['editor'])))->not->toContain($second->ulid)
        ->and((string) json_encode($read($w['admin'])))->toContain($second->ulid);
    F::as($w['admin'])->postJson(F::jobUrl($w, $second, '/release'), ['revision' => 0])->assertOk();
    expect($read($w['editor'])['counts']['jobs'])->toBe(2);
});

it('admin and manager release a held job: in the pool, its editors told once, audited with ids only, revision up; the bell names that job', function (string $who): void {
    $w = F::held();
    $second = holdAnother($w);   // newer, and still held: the bell must not name it
    F::as($w[$who])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertOk()
        ->assertJsonPath('data.held', false)->assertJsonPath('data.in_pool', true)->assertJsonPath('data.revision', 1);
    $job = F::fresh($w['job']);
    $row = AuditLog::query()->where('action', 'editing.job_released_to_pool')->sole();
    expect($job->released_at)->not->toBeNull()->and($job->released_by_user_id)->toBe($w[$who]->id)->and($job->held_at)->not->toBeNull()
        ->and(F::meta($row))->toBe(['job_id' => $job->id, 'wave_id' => $job->wave_id])->and($row->actor_id)->toBe($w[$who]->id)
        ->and(holdBells($w['editor']))->toBe(1)->and(holdBells($w['editor2']))->toBe(1)->and(holdBells($w['admin']))->toBe(0);
    $bell = (string) json_encode(Notification::query()->where('recipient_user_id', $w['editor']->id)->sole()->data);
    expect($bell)->toContain($job->ulid)->and($bell)->not->toContain($second->ulid);
    F::claim($w, $job)->assertOk();
})->with(['admin', 'manager']);

it('a job is released once: the same revision again is stale, a fresh one is told it was released; nothing is written twice', function (): void {
    $w = F::held();
    $url = F::jobUrl($w, $w['job'], '/release');
    F::as($w['admin'])->postJson($url, ['revision' => 0])->assertOk();
    F::as($w['manager'])->postJson($url, ['revision' => 0])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.stale');
    F::as($w['manager'])->postJson($url, ['revision' => 1])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.not_held');
    expect(F::fresh($w['job'])->released_by_user_id)->toBe($w['admin']->id)->and(holdAudits('editing.job_released_to_pool'))->toBe(1)->and(holdBells($w['editor']))->toBe(1);
});

it('staff, a creator, a client person\'s side and another agency cannot release (one, or many); the job stays held', function (): void {
    $w = F::held();
    $other = F::sent();
    $one = F::jobUrl($w, $w['job'], '/release');
    $many = F::url($w, "/waves/{$w['wave']->ulid}/release");
    foreach ([$w['staff'], $w['editor'], $w['creator']->user, $other['admin']] as $who) {
        expect(F::as($who)->postJson($one, ['revision' => 0])->status())->toBeIn([403, 404])
            ->and(F::as($who)->postJson($many, ['jobs' => [$w['job']->ulid]])->status())->toBeIn([403, 404]);
    }
    // From inside their own agency, with the other agency's ids.
    F::as($other['admin'])->postJson(F::url($other, "/jobs/{$w['job']->ulid}/release"), ['revision' => 0])->assertNotFound();
    F::as($other['admin'])->postJson(F::url($other, "/waves/{$w['wave']->ulid}/release"), ['jobs' => [$w['job']->ulid]])->assertNotFound();
    F::as($other['admin'])->postJson(F::url($other, "/waves/{$other['wave']->ulid}/release"), ['jobs' => [$w['job']->ulid]])->assertNotFound();
    expect(EditingJobs::isHeld(F::fresh($w['job'])))->toBeTrue()->and(holdAudits('editing.job_released_to_pool'))->toBe(0);
    F::as($w['manager'])->postJson($many, ['jobs' => [$w['job']->ulid]])->assertOk();
    expect(EditingJobs::isHeld(F::fresh($w['job'])))->toBeFalse();
});

it('assigning an editor gives a held job out with the same write; given back, it is in the pool and never held again', function (): void {
    $w = F::held();
    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/assign'), ['editor' => $w['editor']->ulid, 'revision' => 0])->assertOk()->assertJsonPath('data.held', false);
    $job = F::fresh($w['job']);
    expect($job->released_at)->not->toBeNull()->and($job->released_by_user_id)->toBe($w['manager']->id)->and($job->revision)->toBe(1)
        ->and(F::meta(AuditLog::query()->where('action', 'editing.job_assigned')->sole()))->toBe(['job_id' => $job->id, 'wave_id' => $job->wave_id, 'assignment_source' => 'assigned', 'editor_user_id' => $w['editor']->id, 'previous_editor_user_id' => null, 'was_held' => true])
        ->and(holdAudits('editing.job_released_to_pool'))->toBe(0)->and(holdBells($w['editor2']))->toBe(0);

    F::as($w['editor'])->postJson(F::jobUrl($w, $job, '/unassign'), ['revision' => 1])->assertOk()->assertJsonPath('data.in_pool', true);
    F::claim($w, $job, $w['editor2'])->assertOk();
});

it('a re-film while the job is held leaves it held and cannot be released; after the new clip it can, and a released job never goes back to held', function (): void {
    $w = F::held();
    $refilm = static function () use ($w): void {
        $first = Pl63Fixtures::reviewFiles($w)[0];
        F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$first['clip']['id']}/refilm"), ['note' => 'Again.'])->assertOk();
    };
    $filmAgain = static function () use ($w): void {
        foreach (Pl63Fixtures::slots($w) as $slot) {
            if ($slot['state'] === 'refilm_asked') {
                Pl63Fixtures::upload($w, $slot['id']);
            }
        }
        F::as($w['user'])->postJson(Pl63Fixtures::creatorUrl($w, '/submit'), ['broll_acknowledged' => true])->assertOk();
        F::approveAll($w, held: true);
    };
    $refilm();
    $job = F::fresh($w['job']);
    expect($job->state)->toBe('on_hold')->and(EditingJobs::isHeld($job))->toBeTrue()->and(EditingJobs::canRelease($job))->toBeFalse();
    F::as($w['admin'])->postJson(F::jobUrl($w, $job, '/release'), ['revision' => $job->revision])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.on_hold');
    F::as($w['editor'])->postJson(F::jobUrl($w, $job, '/claim'))->assertNotFound();

    $filmAgain();
    $job = F::fresh($w['job']);
    expect($job->state)->toBe('ready')->and(EditingJobs::isHeld($job))->toBeTrue();
    F::as($w['admin'])->postJson(F::jobUrl($w, $job, '/release'), ['revision' => $job->revision])->assertOk();

    $refilm();
    $filmAgain();
    expect(F::fresh($w['job'])->state)->toBe('ready')->and(EditingJobs::inPool(F::fresh($w['job'])))->toBeTrue();
});

it('Release all takes the jobs the person saw: one audit row each, one bell, the others passed over; an unknown id refuses the whole call', function (): void {
    $w = F::held();
    $second = holdAnother($w);
    $third = holdAnother($w, 3);
    $url = F::url($w, "/waves/{$w['wave']->ulid}/release");
    F::as($w['admin'])->postJson($url, ['jobs' => [$w['job']->ulid, (string) Str::ulid()]])->assertNotFound();
    expect(EditingJobs::isHeld(F::fresh($w['job'])))->toBeTrue();
    F::as($w['admin'])->postJson($url, ['jobs' => []])->assertStatus(422);

    $assigned = F::as($w['manager'])->postJson(F::jobUrl($w, $second, '/assign'), ['editor' => $w['editor']->ulid, 'revision' => 0]);
    $assigned->assertOk();
    F::as($w['admin'])->postJson($url, ['jobs' => [$w['job']->ulid, $second->ulid]])->assertOk()->assertExactJson(['data' => ['released' => 1, 'passed_over' => 1]]);
    expect(EditingJobs::inPool(F::fresh($w['job'])))->toBeTrue()->and(F::fresh($second)->editor_user_id)->toBe($w['editor']->id)
        ->and(EditingJobs::isHeld(F::fresh($third)))->toBeTrue()   // made meanwhile, not named: not given out
        ->and(holdAudits('editing.job_released_to_pool'))->toBe(1)->and(holdBells($w['editor2']))->toBe(1);
    F::as($w['admin'])->postJson($url, ['jobs' => [$w['job']->ulid]])->assertOk()->assertExactJson(['data' => ['released' => 0, 'passed_over' => 1]]);
    expect(holdAudits('editing.job_released_to_pool'))->toBe(1);
});

it('a job from before the hold (no mark) is in the pool as it was, and its editor keeps it', function (): void {
    $w = F::approved();
    expect($w['job']->held_at)->toBeNull()->and(EditingJobs::isHeld($w['job']))->toBeFalse()->and(EditingJobs::inPool($w['job']))->toBeTrue();
    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.not_held');
    F::claim($w, $w['job'])->assertOk()->assertJsonPath('data.held', false);
});

it('the job answers gain exactly `held` and `can.release_to_pool`; the held jobs come first; staff may read but not release', function (): void {
    $w = F::held();
    $second = holdAnother($w);
    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertOk();
    $rows = F::as($w['staff'])->getJson(F::url($w, '/jobs?scope=all'))->assertOk()->json('data');
    expect(array_column($rows, 'id'))->toBe([$second->ulid, $w['job']->ulid])->and(array_column($rows, 'held'))->toBe([true, false])->and(array_column($rows, 'in_pool'))->toBe([false, true])
        ->and(array_keys($rows[0]))->toBe(['id', 'state', 'in_pool', 'held', 'script_removed', 'script_changed_at', 'script_number', 'slot', 'creator', 'wave', 'brand', 'editor', 'assignment_source', 'assigned_at', 'started_at', 'due_on', 'revision', 'round', 'ads', 'thumbnail_url']);
    $can = static fn (User $u, EditingJob $j): array => F::as($u)->getJson(F::jobUrl($w, $j))->assertOk()->json('data.can');
    expect($can($w['manager'], $second))->toBe(['download' => true, 'claim' => false, 'release' => false, 'release_to_pool' => true, 'assign' => true, 'edit_notes' => true, 'edit_due' => true, 'message' => true])
        ->and($can($w['staff'], $second)['release_to_pool'])->toBeFalse()->and($can($w['manager'], $w['job'])['release_to_pool'])->toBeFalse()
        ->and($can($w['editor'], $w['job'])['release_to_pool'])->toBeFalse();
});

it('the card says "held", then "pool"; the wave\'s progress asks for the release, then for an editor', function (): void {
    $w = F::held();
    $word = static fn (): array => array_column(F::as($w['admin'])->getJson(CreatorFixtures::url($w))->assertOk()->json('data.markets.0.slots.0.handoff.editing') ?? [], 'state');
    $next = static function (string $who) use ($w): array {
        $d = F::as($w[$who])->getJson("/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$w['wave']->ulid}/progress")->assertOk()->json('data');

        return collect([$d['next']['main'], ...$d['next']['also']])->filter()->whereIn('code', ['release_jobs', 'assign_editor', 'editor_makes'])->map(static fn (array $i): array => [$i['code'], $i['n'], $i['allowed']])->values()->all();
    };
    expect($word())->toBe(['held'])->and($next('manager'))->toBe([['release_jobs', 1, true]])->and($next('staff'))->toBe([['release_jobs', 1, false]]);
    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertOk();
    expect($word())->toBe(['pool'])->and($next('manager'))->toBe([['assign_editor', 1, true]]);
});

it('with editing off both release routes are 404 and write nothing', function (): void {
    $w = F::held();
    F::allFlags();
    Feature::deactivate(EditingEnabled::NAME);
    $this->actingAs($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertNotFound();
    $this->actingAs($w['admin'])->postJson(F::url($w, "/waves/{$w['wave']->ulid}/release"), ['jobs' => [$w['job']->ulid]])->assertNotFound();
    expect(EditingJobs::isHeld(F::fresh($w['job'])))->toBeTrue();
    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertOk();
});
