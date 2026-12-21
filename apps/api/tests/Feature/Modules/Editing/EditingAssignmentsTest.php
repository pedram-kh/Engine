<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.1 step B (c): who edits a job. Claim from the pool (an editor only), assign and reassign (admin, manager), give back (the agency,
 * or the job's own editor), the due date (admin, manager), the notes (admin, manager, staff), and the lists. Every "cannot" here has its
 * positive control in the same test.
 */

function pl71Audit(string $action): AuditLog
{
    return AuditLog::query()->where('action', $action)->latest('id')->firstOrFail();
}

it('an editor claims a pool job: theirs, editing, started, revision 1, audited with ids only; a second editor is told it is taken', function (): void {
    $w = F::approved();
    $r = F::claim($w, $w['job'])->assertOk();
    expect($r->json('data.editor.id'))->toBe($w['editor']->ulid)->and($r->json('data.state'))->toBe('editing')->and($r->json('data.in_pool'))->toBeFalse();
    $job = F::fresh($w['job']);
    expect($job->editor_user_id)->toBe($w['editor']->id)->and($job->assignment_source)->toBe('claimed')
        ->and($job->assigned_by_user_id)->toBeNull()->and($job->started_at)->not->toBeNull()->and($job->revision)->toBe(1);
    expect(F::meta(pl71Audit('editing.job_claimed')))->toBe(['job_id' => $job->id, 'wave_id' => $job->wave_id, 'assignment_source' => 'claimed']);

    F::claim($w, $w['job'], $w['editor2'])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.already_taken');
    expect(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id);
});

it('only an editor can claim: admin, manager and staff get 404 (the editor\'s 200 is the control)', function (): void {
    $w = F::approved();
    foreach (['admin', 'manager', 'staff'] as $who) {
        F::claim($w, $w['job'], $w[$who])->assertNotFound();
    }
    expect(F::fresh($w['job'])->editor_user_id)->toBeNull();
    F::claim($w, $w['job'])->assertOk();
});

it('admin and manager assign and reassign with the revision they saw; the audit row names old and new editor by id', function (): void {
    $w = F::approved();
    $url = F::jobUrl($w, $w['job'], '/assign');
    F::as($w['manager'])->postJson($url, ['editor' => $w['editor']->ulid, 'revision' => 0])->assertOk()->assertJsonPath('data.editor.id', $w['editor']->ulid);
    $job = F::fresh($w['job']);
    expect($job->assignment_source)->toBe('assigned')->and($job->assigned_by_user_id)->toBe($w['manager']->id)->and($job->state)->toBe('editing');

    // An old revision is refused (E2 seen from the API), and says the current one.
    F::as($w['admin'])->postJson($url, ['editor' => $w['editor2']->ulid, 'revision' => 0])->assertStatus(409)
        ->assertJsonPath('errors.0.code', 'editing.stale')->assertJsonPath('errors.0.meta.revision', 1);
    F::as($w['admin'])->postJson($url, ['editor' => $w['editor2']->ulid, 'revision' => 1])->assertOk();
    expect(F::fresh($w['job'])->editor_user_id)->toBe($w['editor2']->id)
        ->and(F::meta(pl71Audit('editing.job_assigned')))->toBe(['job_id' => $job->id, 'wave_id' => $job->wave_id, 'assignment_source' => 'assigned', 'editor_user_id' => $w['editor2']->id, 'previous_editor_user_id' => $w['editor']->id, 'was_held' => false]);
});

it('staff and editors cannot assign (404); the target must be an editor of THIS agency (422)', function (): void {
    $w = F::approved();
    $url = F::jobUrl($w, $w['job'], '/assign');
    F::as($w['staff'])->postJson($url, ['editor' => $w['editor']->ulid, 'revision' => 0])->assertNotFound();
    F::as($w['editor'])->postJson($url, ['editor' => $w['editor']->ulid, 'revision' => 0])->assertNotFound();

    $other = F::sent();
    foreach ([$w['staff'], $w['manager'], $other['editor']] as $notAnEditorHere) {
        F::as($w['admin'])->postJson($url, ['editor' => $notAnEditorHere->ulid, 'revision' => 0])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.not_an_editor');
    }
    expect(F::fresh($w['job'])->editor_user_id)->toBeNull();
    F::as($w['admin'])->postJson($url, ['editor' => $w['editor']->ulid, 'revision' => 0])->assertOk();
});

it('a job on hold cannot be assigned or claimed (409 on_hold)', function (): void {
    $w = F::approved();
    $first = Pl63Fixtures::reviewFiles($w)[0];
    F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$first['clip']['id']}/refilm"), ['note' => 'Again.'])->assertOk();
    $job = F::fresh($w['job']);
    expect($job->state)->toBe('on_hold');
    F::as($w['admin'])->postJson(F::jobUrl($w, $job, '/assign'), ['editor' => $w['editor']->ulid, 'revision' => $job->revision])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.on_hold');
    F::claim($w, $job)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.on_hold');
});

it('give back: the editor gives their own job back (released); another editor and staff cannot (404); nobody on it is 409', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    $url = F::jobUrl($w, $w['job'], '/unassign');
    F::as($w['editor2'])->postJson($url, ['revision' => 1])->assertNotFound();
    F::as($w['staff'])->postJson($url, ['revision' => 1])->assertNotFound();
    expect(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id);

    F::as($w['editor'])->postJson($url, ['revision' => 1])->assertOk()->assertJsonPath('data.in_pool', true);
    $job = F::fresh($w['job']);
    expect($job->editor_user_id)->toBeNull()->and($job->state)->toBe('ready')->and($job->assignment_source)->toBeNull()
        ->and(F::meta(pl71Audit('editing.job_released')))->toBe(['job_id' => $job->id, 'wave_id' => $job->wave_id, 'previous_editor_user_id' => $w['editor']->id]);

    F::as($w['admin'])->postJson($url, ['revision' => $job->revision])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.not_assigned');
});

it('the manager takes a job off its editor (unassigned); the job is back in the pool and another editor can claim it', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/unassign'), ['revision' => 1])->assertOk();
    expect(F::meta(pl71Audit('editing.job_unassigned'))['previous_editor_user_id'])->toBe($w['editor']->id);
    F::claim($w, $w['job'], $w['editor2'])->assertOk();
});

it('the due date: admin and manager set and clear it with the revision; staff and editors cannot', function (): void {
    $w = F::approved();
    $url = F::jobUrl($w, $w['job'], '/due');
    F::as($w['staff'])->putJson($url, ['due_on' => '2027-01-15', 'revision' => 0])->assertNotFound();
    F::as($w['editor'])->putJson($url, ['due_on' => '2027-01-15', 'revision' => 0])->assertNotFound();
    F::as($w['manager'])->putJson($url, ['due_on' => '2027-01-15', 'revision' => 0])->assertOk()->assertJsonPath('data.due_on', '2027-01-15');
    expect(F::meta(pl71Audit('editing.job_due_changed')))->toMatchArray(['due_set' => true]);
    F::as($w['admin'])->putJson($url, ['due_on' => null, 'revision' => 0])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.stale');
    F::as($w['admin'])->putJson($url, ['due_on' => null, 'revision' => 1])->assertOk()->assertJsonPath('data.due_on', null);
});

it('the notes: the team writes them (plain text, up to 4000); an editor cannot; the audit row holds the length, never the text', function (): void {
    $w = F::approved();
    $url = F::jobUrl($w, $w['job'], '/notes');
    F::as($w['editor'])->putJson($url, ['notes' => 'x', 'revision' => 0])->assertNotFound();
    F::as($w['staff'])->putJson($url, ['notes' => str_repeat('a', 4001), 'revision' => 0])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.invalid');

    $text = "CANARY_NOTE keep the logo\x07 in the corner\r\nsecond line";
    F::as($w['staff'])->putJson($url, ['notes' => $text, 'revision' => 0])->assertOk()->assertJsonPath('data.notes', "CANARY_NOTE keep the logo  in the corner\nsecond line");
    $audit = pl71Audit('editing.job_notes_saved');
    expect(F::meta($audit))->toBe(['job_id' => $w['job']->id, 'wave_id' => $w['job']->wave_id, 'notes_length' => 52])
        ->and(json_encode($audit->getAttributes()))->not->toContain('CANARY_NOTE');
});

it('the lists: an editor sees "mine" and "pool" only; the team sees all; counts are for editors', function (): void {
    $w = F::approved();
    $list = fn (User $u, string $scope = ''): array => F::as($u)->getJson(F::url($w, '/jobs'.($scope === '' ? '' : "?scope={$scope}")))->assertOk()->json('data');

    expect(array_column($list($w['editor'], 'pool'), 'id'))->toBe([$w['job']->ulid])
        ->and($list($w['editor'], 'mine'))->toBe([])
        ->and($list($w['editor']))->toBe([]);   // an editor's default is "mine"
    F::as($w['editor'])->getJson(F::url($w, '/jobs?scope=all'))->assertStatus(422);
    F::as($w['editor'])->getJson(F::url($w, '/jobs/counts'))->assertOk()->assertJsonPath('data.ready_to_edit', 1)->assertJsonPath('data.assigned_to_me', 0);

    F::claim($w, $w['job'])->assertOk();
    expect(array_column($list($w['editor'], 'mine'), 'id'))->toBe([$w['job']->ulid])
        ->and($list($w['editor2'], 'pool'))->toBe([])
        ->and($list($w['editor2'], 'mine'))->toBe([]);
    foreach (['admin', 'manager', 'staff'] as $who) {
        expect(array_column($list($w[$who]), 'id'))->toBe([$w['job']->ulid]);
        F::as($w[$who])->getJson(F::url($w, '/jobs/counts'))->assertNotFound();
    }
});

it('a job of another agency is 404 for its editor and its admin, by its real ulid; its own admin sees it (control)', function (): void {
    $a = F::approved();
    $b = F::sent();   // agency B: its own admin and editor (a second store-backed upload in one test is not needed here)
    foreach (['editor', 'admin'] as $who) {
        F::as($b[$who])->getJson(F::url($b, "/jobs/{$a['job']->ulid}"))->assertNotFound();
        F::as($b[$who])->postJson(F::url($b, "/jobs/{$a['job']->ulid}/claim"))->assertNotFound();
    }
    F::as($a['admin'])->getJson(F::jobUrl($a, $a['job']))->assertOk();
    expect(F::fresh($a['job'])->editor_user_id)->toBeNull();
    expect(EditingJob::query()->withoutGlobalScopes()->count())->toBe(1);
});
