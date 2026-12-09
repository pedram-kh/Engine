<?php

declare(strict_types=1);

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Mail\EditingChangesRequestedMail;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl61Current;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 walk, ruling C1 (2026-12-09): one level of replies under a time-pinned comment, by the job's editor and the reviewers. Text only,
 * the comment's limits and rate limit; the parent's version, round and time. The tick stays on the comment. Replies close for a version
 * once a newer version of the ad is uploaded; the author edits or removes their reply while they are open. Counts count comments, not
 * replies. A bell for the other side, one unread per job and person; no mail. Each refusal has its positive control.
 */

/**
 * @param  array<string, mixed>  $w
 * @return TestResponse<Response>
 */
function pl73Reply(array $w, string $comment, string $body = 'Done, see V2.', mixed $as = null, ?string $requestId = null): TestResponse
{
    return F::as($as ?? $w['editor'])->postJson(F::url($w, "/comments/{$comment}/replies"), ['request_id' => $requestId ?? (string) Str::ulid(), 'body' => $body]);
}

/** @param array<string, mixed> $w */
function pl73Comment(array $w, int $ad = 0, int $atMs = 1500, mixed $as = null): string
{
    return (string) R::comment($w, $w['versions'][$ad], $atMs, 'Shorter here.', $as)->assertCreated()->json('data.id');
}

it('the job\'s editor and every reviewer reply; a reply has text, the parent\'s time and round, no drawing; it is nested under its comment', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    foreach (['editor', 'admin', 'manager', 'staff'] as $who) {
        pl73Reply($w, $c, "From {$who}", $w[$who])->assertCreated()->assertJsonPath('data.body', "From {$who}")->assertJsonPath('data.mine', true)
            ->assertJsonPath('data.author.id', $w[$who]->ulid)->assertJsonPath('data.author.is_editor', $who === 'editor')->assertJsonPath('data.created', true);
    }
    $row = EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->orderBy('id')->firstOrFail();
    $parent = EditingComment::query()->withoutGlobalScopes()->where('ulid', $c)->firstOrFail();
    expect($row->parent_id)->toBe($parent->id)->and($row->at_ms)->toBe(1500)->and($row->ad_version_id)->toBe($parent->ad_version_id)
        ->and($row->round_id)->toBe($parent->round_id)->and($row->drawing)->toBeNull()->and($row->done_at)->toBeNull();
    $list = R::comments($w, $w['versions'][0])->assertOk();
    expect($list->json('data.comments'))->toHaveCount(1)
        ->and(array_column($list->json('data.comments.0.replies'), 'body'))->toBe(['From editor', 'From admin', 'From manager', 'From staff'])
        ->and($list->json('data.comments.0.can.reply'))->toBeTrue();
    $review = R::review($w)->assertOk();
    expect($review->json('data.ads.0.comments'))->toHaveCount(1)->and($review->json('data.ads.0.comments.0.replies'))->toHaveCount(4);
});

it('counts count comments, not replies (the version\'s comment count and the empty-note rule)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    pl73Reply($w, $c)->assertCreated();
    pl73Reply($w, $c, 'And again')->assertCreated();
    expect(R::review($w)->assertOk()->json('data.ads.0.versions.0.comment_count'))->toBe(1);
    // the comment removed, its replies left: the version has no comment, so an empty note is refused
    F::as($w['manager'])->deleteJson(F::url($w, "/comments/{$c}"))->assertOk();
    expect(R::review($w)->json('data.ads.0.versions.0.comment_count'))->toBe(0);
    R::changes($w, $w['ads'][0], $w['versions'][0], null)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.changes_need_comment');
    // control: a live comment is enough
    pl73Comment($w, 0, 2000);
    R::changes($w, $w['ads'][0], $w['versions'][0], null)->assertOk();
});

it('a reply to a reply is refused (editing.reply_not_allowed); a reply to the comment goes in (control)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    $r = (string) pl73Reply($w, $c)->assertCreated()->json('data.id');
    pl73Reply($w, $r, 'Nested', $w['manager'])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.reply_not_allowed');
    pl73Reply($w, $c, 'Not nested', $w['manager'])->assertCreated();
    expect(EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->count())->toBe(2);
});

it('another agency\'s comment is a 404 through the other agency; the owner replies (control)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    $b = F::sent();
    $other = str_replace($w['agency']->ulid, $b['agency']->ulid, F::url($w, "/comments/{$c}/replies"));
    F::as($b['admin'])->postJson($other, ['request_id' => 'req-other-agency-r1', 'body' => 'x'])->assertNotFound()->assertJsonPath('errors.0.code', 'not_found');
    expect(EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->count())->toBe(0);
    pl73Reply($w, $c, 'x', $w['admin'])->assertCreated();
});

it('an editor of another job is refused (404); the job\'s editor replies (control)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    pl73Reply($w, $c, 'x', $w['editor2'])->assertNotFound();
    expect(EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->count())->toBe(0);
    pl73Reply($w, $c, 'x', $w['editor'])->assertCreated();
});

it('replies close once a newer version is uploaded (editing.replies_closed), also for edit and remove; the new version\'s comments take replies (control)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    $mine = (string) pl73Reply($w, $c)->assertCreated()->json('data.id');
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    pl73Reply($w, $c, 'Still open while V1 is current')->assertCreated();   // control: sent back, no V2 yet: still open
    $v2 = R::reupload($w, $w['ads'][0]);
    pl73Reply($w, $c)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.replies_closed');
    F::as($w['editor'])->patchJson(F::url($w, "/comments/{$mine}"), ['body' => 'Changed'])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.replies_closed');
    F::as($w['editor'])->deleteJson(F::url($w, "/comments/{$mine}"))->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.replies_closed');
    expect(R::comments($w, $w['versions'][0], $w['editor'])->json('data.comments.0.can.reply'))->toBeFalse()
        ->and(R::comments($w, $w['versions'][0], $w['editor'])->json('data.comments.0.replies.0.can.edit'))->toBeFalse();
    $c2 = (string) R::comment($w, $v2, 900, 'On V2', $w['editor'])->assertCreated()->json('data.id');
    pl73Reply($w, $c2, 'Seen', $w['manager'])->assertCreated();
});

it('a reply on an approved ad is refused like a comment (editing.ad_locked); another ad takes one (control)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    $c1 = pl73Comment($w, 1);
    R::approve($w, $w['ads'][0], $w['versions'][0])->assertOk();
    pl73Reply($w, $c)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ad_locked');
    pl73Reply($w, $c1)->assertCreated();
});

it('with editing off every reply call is 404 not_found and nothing is written; with it on the same call goes in (control)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    Feature::deactivate(EditingEnabled::NAME);
    // F::as() arms the flags again, so the call is made here directly.
    Pl61Current::test()->actingAs($w['editor'])->postJson(F::url($w, "/comments/{$c}/replies"), ['request_id' => 'req-flag-off-r01', 'body' => 'x'])
        ->assertNotFound()->assertJsonPath('errors.0.code', 'not_found');
    expect(EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->count())->toBe(0);
    Feature::activate(EditingEnabled::NAME);
    pl73Reply($w, $c)->assertCreated();
});

it('a reply cannot be ticked or given a drawing (editing.reply_not_allowed); the comment is ticked (control)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    $r = (string) pl73Reply($w, $c, 'Mine', $w['manager'])->json('data.id');
    $re = (string) pl73Reply($w, $c)->json('data.id');
    F::as($w['editor'])->postJson(F::url($w, "/comments/{$re}/done"))->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.reply_not_allowed');
    $drawing = ['v' => 1, 'shapes' => [['type' => 'arrow', 'color' => 'red', 'width' => 2, 'points' => [[0.1, 0.2], [0.5, 0.5]]]]];
    F::as($w['manager'])->patchJson(F::url($w, "/comments/{$r}"), ['body' => 'Mine', 'drawing' => $drawing])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.reply_not_allowed');
    F::as($w['editor'])->postJson(F::url($w, "/comments/{$c}/done"))->assertOk()->assertJsonPath('data.done', true);
});

it('the author edits and removes their reply while open; anyone else is refused (404); a removed reply keeps its place with no text', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    $r = (string) pl73Reply($w, $c, 'First words', $w['staff'])->json('data.id');
    F::as($w['manager'])->patchJson(F::url($w, "/comments/{$r}"), ['body' => 'Not mine'])->assertNotFound();
    F::as($w['editor'])->deleteJson(F::url($w, "/comments/{$r}"))->assertNotFound();
    F::as($w['staff'])->patchJson(F::url($w, "/comments/{$r}"), ['body' => 'Second words'])->assertOk()->assertJsonPath('data.body', 'Second words');
    F::as($w['staff'])->deleteJson(F::url($w, "/comments/{$r}"))->assertOk();
    $reply = R::comments($w, $w['versions'][0])->json('data.comments.0.replies.0');
    expect($reply['removed'])->toBeTrue()->and($reply['body'])->toBeNull();
});

it('the same request id twice makes one reply; text limits as a comment; the rate limit is the comments\' (30 a minute)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    pl73Reply($w, $c, 'Once', null, 'req-reply-twice-01')->assertCreated()->assertJsonPath('data.created', true);
    pl73Reply($w, $c, 'Once', null, 'req-reply-twice-01')->assertCreated()->assertJsonPath('data.created', false);
    expect(EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->count())->toBe(1);
    pl73Reply($w, $c, str_repeat('a', 2001))->assertStatus(422);
    pl73Reply($w, $c, "  \u{0007} ")->assertStatus(422);
    pl73Reply($w, $c, str_repeat('a', 2000))->assertCreated();   // control: at the limit
    RateLimiter::clear('editing-comments:'.$w['staff']->id);
    for ($i = 0; $i < 30; $i++) {
        pl73Reply($w, $c, "n{$i}", $w['staff'])->assertCreated();
    }
    pl73Reply($w, $c, 'one too many', $w['staff'])->assertStatus(429);
    pl73Reply($w, $c, 'another person', $w['admin'])->assertCreated();
});

it('the audit row holds ids and a length, never the text', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    pl73Reply($w, $c, 'A secret reply text')->assertCreated();
    $row = AuditLog::query()->where('action', AuditAction::EditingCommentReplied->value)->sole();
    $meta = F::meta($row);
    // PL-8: + `audience` (`internal` for every reply of this page).
    expect(array_keys($meta))->toEqualCanonicalizing(['job_id', 'ad_id', 'ad_version_id', 'comment_id', 'parent_comment_id', 'round', 'body_length', 'audience'])
        ->and($meta['audience'])->toBe('internal')
        ->and($meta['body_length'])->toBe(19)
        ->and($meta['parent_comment_id'])->toBe(EditingComment::query()->withoutGlobalScopes()->where('ulid', $c)->value('id'));
    expect(json_encode($row->toArray()))->not->toContain('A secret reply text');
});

it('the bell: a reviewer\'s reply rings the editor, one unread per job; an editor\'s reply rings the agency side and the comment\'s author; no mail', function (): void {
    $w = R::inReview();
    Mail::fake();   // after the world: its own sends (the brief) are not this test's
    $c = pl73Comment($w, 0, 1500, $w['staff']);
    Notification::query()->delete();
    pl73Reply($w, $c, 'One', $w['manager'])->assertCreated();
    pl73Reply($w, $c, 'Two', $w['admin'])->assertCreated();
    $editorBells = Notification::query()->where('recipient_user_id', $w['editor']->id)->where('type', 'editing.comment_replied');
    expect($editorBells->count())->toBe(1);
    // once read, the next reply rings again
    Notification::query()->where('recipient_user_id', $w['editor']->id)->update(['read_at' => Carbon::now()]);
    pl73Reply($w, $c, 'Three', $w['manager'])->assertCreated();
    expect(Notification::query()->where('recipient_user_id', $w['editor']->id)->where('type', 'editing.comment_replied')->count())->toBe(2);
    // the editor replies: the admins, the managers and the comment's author (staff) get one; the editor does not
    pl73Reply($w, $c, 'Fixed')->assertCreated();
    foreach (['admin', 'manager', 'staff'] as $who) {
        expect(Notification::query()->where('recipient_user_id', $w[$who]->id)->where('type', 'editing.comment_replied')->count())->toBe(1, $who);
    }
    expect(Notification::query()->where('recipient_user_id', $w['editor']->id)->where('type', 'editing.comment_replied')->count())->toBe(2);
    $data = Notification::query()->where('recipient_user_id', $w['staff']->id)->where('type', 'editing.comment_replied')->sole()->data;
    expect($data)->toBeArray();
    expect(array_keys((array) $data))->toEqualCanonicalizing(['job', 'wave', 'brand', 'job_ulid', 'wave_ulid', 'brand_ulid'])
        ->and(json_encode($data))->not->toContain('Fixed');
    Mail::assertNothingQueued();
    Mail::assertNotQueued(EditingChangesRequestedMail::class);
});

it('a reply by a person whose account is gone stays, shown as a former team member; a live author is named (control)', function (): void {
    $w = R::inReview();
    $c = pl73Comment($w);
    pl73Reply($w, $c, 'From the staff', $w['staff'])->assertCreated();
    pl73Reply($w, $c, 'From the editor')->assertCreated();
    // what nullOnDelete does when the account goes (as the comment erasure test does)
    DB::table('editing_comments')->where('author_user_id', $w['staff']->id)->update(['author_user_id' => null]);
    $replies = R::comments($w, $w['versions'][0])->assertOk()->json('data.comments.0.replies');
    expect($replies[0]['author'])->toBeNull()->and($replies[0]['body'])->toBe('From the staff')
        ->and($replies[1]['author']['id'])->toBe($w['editor']->ulid);
});
