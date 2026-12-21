<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Mail\EditingJobAssignedMail;
use App\Modules\Editing\Models\EditingJobMessage;
use App\Modules\Editing\Services\EditingMessages;
use App\Modules\Editing\Services\EditingNotifier;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.1 step B (f) the questions thread of a job: plain text, 1 to 2000 characters, one row per `request_id`, at most 500 per job, the
 * author edits or removes their own; a deleted author shows as "a former team member". Rate-limited. The text is never in an audit row.
 * (h) the bells: every editing type rings the bell of the right people, with a data bag of ulids only; MAIL only for "job assigned",
 * which honours the editor's e-mail preference; nothing is pushed.
 */

function pl71Bells(User $u, NotificationType $type): int
{
    return Notification::query()->where('recipient_user_id', $u->id)->where('type', $type->value)->count();
}

/** @return TestResponse<Response> */
function pl71Post(array $w, User $u, string $body, string $request): TestResponse
{
    return F::as($u)->postJson(F::jobUrl($w, $w['job'], '/messages'), ['body' => $body, 'request_id' => $request]);
}

it('(f) the editor asks, the team answers; a double post is one row; the audit rows hold ids and a length, never the text', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    pl71Post($w, $w['editor'], "CANARY_Q Which end card?\x07", 'req-q-0001')->assertOk()->assertJsonPath('data.created', true)->assertJsonPath('data.body', 'CANARY_Q Which end card?');
    pl71Post($w, $w['editor'], 'CANARY_Q Which end card?', 'req-q-0001')->assertOk()->assertJsonPath('data.created', false);
    pl71Post($w, $w['staff'], 'CANARY_A The blue one.', 'req-a-0001')->assertOk();
    expect(EditingJobMessage::query()->withoutGlobalScopes()->count())->toBe(2);

    $list = F::as($w['editor'])->getJson(F::jobUrl($w, $w['job'], '/messages'))->assertOk()->json('data');
    expect(array_column($list, 'body'))->toBe(['CANARY_Q Which end card?', 'CANARY_A The blue one.'])
        ->and($list[0]['author']['is_editor'])->toBeTrue()->and($list[0]['mine'])->toBeTrue()->and($list[1]['mine'])->toBeFalse();

    $q = AuditLog::query()->where('action', 'editing.question_posted')->sole();
    $a = AuditLog::query()->where('action', 'editing.answer_posted')->sole();
    expect(array_keys(F::meta($q)))->toBe(['job_id', 'message_id', 'body_length'])->and(F::meta($q)['body_length'])->toBe(24)
        ->and(json_encode([$q->getAttributes(), $a->getAttributes()]))->not->toContain('CANARY_');
});

it('(f) who may post: the job\'s editor and the team; a pool editor and another agency\'s editor get 404', function (): void {
    $w = F::approved();
    pl71Post($w, $w['editor'], 'hello there', 'req-x-0001')->assertNotFound();   // not on the job yet (pool preview)
    F::claim($w, $w['job'])->assertOk();
    pl71Post($w, $w['editor2'], 'hello there', 'req-x-0002')->assertNotFound();
    $b = F::sent();
    F::as($b['editor'])->postJson(F::url($b, "/jobs/{$w['job']->ulid}/messages"), ['body' => 'x', 'request_id' => 'req-x-0003'])->assertNotFound();
    pl71Post($w, $w['editor'], 'hello there', 'req-x-0004')->assertOk();
    pl71Post($w, $w['manager'], 'hello back', 'req-x-0005')->assertOk();
    expect(EditingJobMessage::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('(f) length: empty and over 2000 are refused, 2000 is kept; the cap of 500 per job holds', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    pl71Post($w, $w['editor'], "  \x07 ", 'req-l-0001')->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.invalid');
    pl71Post($w, $w['editor'], str_repeat('a', 2001), 'req-l-0002')->assertStatus(422);
    pl71Post($w, $w['editor'], str_repeat('a', 2000), 'req-l-0003')->assertOk();

    $rows = [];
    for ($i = 1; $i < EditingMessages::MAX_PER_JOB; $i++) {
        $rows[] = ['ulid' => (string) str()->ulid(), 'agency_id' => $w['agency']->id, 'job_id' => $w['job']->id, 'author_user_id' => $w['admin']->id, 'body' => 'x', 'request_id' => "fill-{$i}-xxxx", 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('editing_job_messages')->insert($rows);
    expect(EditingJobMessage::query()->withoutGlobalScopes()->count())->toBe(500);
    pl71Post($w, $w['editor'], 'one more', 'req-l-0004')->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.limit_reached');
});

it('(f) only the author edits or removes; a removed message keeps its place with no text; a deleted author is a former team member', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    $id = pl71Post($w, $w['editor'], 'first try', 'req-e-0001')->assertOk()->json('data.id');
    $url = F::jobUrl($w, $w['job'], "/messages/{$id}");
    F::as($w['admin'])->patchJson($url, ['body' => 'hijack'])->assertNotFound();
    F::as($w['admin'])->deleteJson($url)->assertNotFound();
    F::as($w['editor'])->patchJson($url, ['body' => 'second try'])->assertOk()->assertJsonPath('data.body', 'second try');
    F::as($w['editor'])->deleteJson($url)->assertOk();
    $row = F::as($w['admin'])->getJson(F::jobUrl($w, $w['job'], '/messages'))->assertOk()->json('data.0');
    expect($row['removed'])->toBeTrue()->and($row['body'])->toBeNull();
    expect(F::meta(AuditLog::query()->where('action', 'editing.job_message_removed')->sole()))->toBe(['job_id' => $w['job']->id, 'message_id' => EditingJobMessage::query()->withoutGlobalScopes()->value('id')]);

    pl71Post($w, $w['manager'], 'from the manager', 'req-e-0002')->assertOk();
    EditingJobMessage::query()->withoutGlobalScopes()->where('author_user_id', $w['manager']->id)->update(['author_user_id' => null]);   // what the foreign key does when the account goes
    $all = F::as($w['editor'])->getJson(F::jobUrl($w, $w['job'], '/messages'))->assertOk()->json('data');
    $last = $all[count($all) - 1];
    expect($last['author'])->toBeNull()->and($last['body'])->toBe('from the manager');
});

it('(f) posting is rate-limited: the 31st message in a minute is 429', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    for ($i = 1; $i <= 30; $i++) {
        pl71Post($w, $w['editor'], "m{$i}", sprintf('req-r-%04d', $i))->assertOk();
    }
    pl71Post($w, $w['editor'], 'm31', 'req-r-0031')->assertStatus(429);
});

it('(h) assign: the editor gets the bell AND the mail (in their language); a reassignment rings the old editor\'s bell, no mail', function (): void {
    $w = F::approved();
    Mail::fake();   // after the world: only what the editing actions send is counted
    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/assign'), ['editor' => $w['editor']->ulid, 'revision' => 0])->assertOk();
    expect(pl71Bells($w['editor'], NotificationType::EditingJobAssigned))->toBe(1);
    Mail::assertQueued(EditingJobAssignedMail::class, static fn (EditingJobAssignedMail $m): bool => $m->hasTo($w['editor']->email) && $m->jobUlid === $w['job']->ulid);
    $bag = Notification::query()->where('type', NotificationType::EditingJobAssigned->value)->sole()->data;
    // PL-7.3 walk C10: the same ulids again under the route keys the bell's destination reads.
    expect($bag)->toBe(['job' => $w['job']->ulid, 'wave' => $w['wave']->ulid, 'brand' => $w['brand']->ulid,
        'job_ulid' => $w['job']->ulid, 'wave_ulid' => $w['wave']->ulid, 'brand_ulid' => $w['brand']->ulid]);

    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/assign'), ['editor' => $w['editor2']->ulid, 'revision' => 1])->assertOk();
    expect(pl71Bells($w['editor'], NotificationType::EditingJobUnassigned))->toBe(1)
        ->and(pl71Bells($w['editor2'], NotificationType::EditingJobAssigned))->toBe(1);
    Mail::assertQueuedCount(2);
});

it('(h) the "job assigned" mail honours the editor\'s e-mail preference; the bell still rings (the guard\'s proof)', function (): void {
    $w = F::approved();
    Mail::fake();   // after the world: only what the editing actions send is counted
    NotificationPreference::factory()->ofType(NotificationType::EditingJobAssigned)->channel(NotificationChannel::Email)->disabled()->createOne(['user_id' => $w['editor']->id]);
    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/assign'), ['editor' => $w['editor']->ulid, 'revision' => 0])->assertOk();
    Mail::assertNothingQueued();
    expect(pl71Bells($w['editor'], NotificationType::EditingJobAssigned))->toBe(1);
});

it('(h) a claim rings the admins and managers (not staff, not the editor); no mail for anything but "assigned"', function (): void {
    $w = F::approved();
    Mail::fake();   // after the world: only what the editing actions send is counted
    F::claim($w, $w['job'])->assertOk();
    expect(pl71Bells($w['admin'], NotificationType::EditingJobClaimed))->toBe(1)
        ->and(pl71Bells($w['manager'], NotificationType::EditingJobClaimed))->toBe(1)
        ->and(pl71Bells($w['staff'], NotificationType::EditingJobClaimed))->toBe(0)
        ->and(pl71Bells($w['editor'], NotificationType::EditingJobClaimed))->toBe(0);
    pl71Post($w, $w['editor'], 'a question', 'req-h-0001')->assertOk();
    pl71Post($w, $w['admin'], 'an answer', 'req-h-0002')->assertOk();
    expect(pl71Bells($w['manager'], NotificationType::EditingQuestionPosted))->toBe(1)
        ->and(pl71Bells($w['admin'], NotificationType::EditingQuestionPosted))->toBe(1)
        ->and(pl71Bells($w['editor'], NotificationType::EditingAnswerPosted))->toBe(1)
        ->and(pl71Bells($w['staff'], NotificationType::EditingQuestionPosted))->toBe(0);
    Mail::assertNothingQueued();
});

it('(h) a question also rings the staff member who assigned the job (staff cannot assign today, so only when one is recorded)', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    DB::table('editing_jobs')->where('id', $w['job']->id)->update(['assigned_by_user_id' => $w['staff']->id]);
    pl71Post($w, $w['editor'], 'a question', 'req-h-0003')->assertOk();
    expect(pl71Bells($w['staff'], NotificationType::EditingQuestionPosted))->toBe(1);
});

it('(h) released jobs ring every editor of the agency, once per wave per day; nobody else; a held job rings nobody', function (): void {
    $w = F::held();
    app(EditingNotifier::class)->poolGrew($w['wave']->id);
    expect(pl71Bells($w['editor'], NotificationType::EditingPoolGrew))->toBe(0);
    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/release'), ['revision' => 0])->assertOk();
    expect(pl71Bells($w['editor'], NotificationType::EditingPoolGrew))->toBe(1)
        ->and(pl71Bells($w['editor2'], NotificationType::EditingPoolGrew))->toBe(1)
        ->and(pl71Bells($w['admin'], NotificationType::EditingPoolGrew))->toBe(0);
    app(EditingNotifier::class)->poolGrew($w['wave']->id);
    expect(pl71Bells($w['editor'], NotificationType::EditingPoolGrew))->toBe(1);
    $this->travel(1)->days();
    app(EditingNotifier::class)->poolGrew($w['wave']->id);
    expect(pl71Bells($w['editor'], NotificationType::EditingPoolGrew))->toBe(2);
});
