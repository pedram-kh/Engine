<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Editing\Services\EditingComments;
use App\Modules\Editing\Services\EditingCommentScope;
use App\Modules\Editing\Services\Viewer;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\ClientPeopleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\Support\PortalClient;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 1 (plan §3.3, §3.4): the two conversations. The agency and the editor keep the INTERNAL one (every PL-7 page reads
| only it); the brand's people write in the CLIENT one, on the sent item. One reader decides who sees what (EditingCommentScope). The
| names: the client sees "First · Agency" for the agency and never the editor's name; the editor sees "Client" and never a client's name.
*/

const PL8_CLIENT_CANARY = 'CLIENT-DRAFT-CANARY';
const PL8_INTERNAL_CANARY = 'INTERNAL-ONLY-CANARY';

/** @return array{w: array<string, mixed>, batch: string, item: ClientAdBatchItem, zelda: PortalClient} */
function pl8Conversation(): array
{
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');

    return ['w' => $w, 'batch' => $batch, 'item' => P::items($batch)[0], 'zelda' => P::client($w)];
}

/** @return TestResponse<Response> */
function pl8Post(PortalClient $c, string $item, string $body = 'Please brighten the start.'): TestResponse
{
    return $c->post("ads/items/{$item}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 1200, 'body' => $body]);
}

it('a brand person posts, replies, edits and removes their own draft; the answer marks it a draft of theirs', function (): void {
    $s = pl8Conversation();
    $z = $s['zelda'];
    $c = pl8Post($z, $s['item']->ulid)->assertCreated();
    expect($c->json('data.draft'))->toBeTrue()->and($c->json('data.mine'))->toBeTrue()->and($c->json('data.author'))->toBe(['kind' => 'client', 'name' => 'Zelda Quill']);
    expect($c->json('data.can'))->toBe(['edit' => true, 'delete' => true, 'reply' => true]);
    $id = (string) $c->json('data.id');
    $z->post("client-comments/{$id}/replies", ['request_id' => (string) Str::uuid(), 'body' => 'And the end.'])->assertCreated();
    $z->post("client-comments/{$id}/edit", ['body' => 'Please brighten the opening.'])->assertOk()->assertJsonPath('data.body', 'Please brighten the opening.');
    $list = $z->get("ads/items/{$s['item']->ulid}/comments")->assertOk();
    expect($list->json('data.comments'))->toHaveCount(1)->and($list->json('data.comments.0.replies'))->toHaveCount(1);
    $z->post("client-comments/{$id}/delete")->assertOk();
    $row = EditingComment::query()->withoutGlobalScopes()->where('ulid', $id)->firstOrFail();
    expect($row->body)->toBeNull()->and($row->deleted_at)->not->toBeNull();
    expect($row->audience)->toBe('client')->and($row->batch_item_id)->toBe($s['item']->id)->and($row->ad_version_id)->toBe($s['item']->ad_version_id);
});

it('a colleague reads the draft but cannot edit or remove it (the same 404 as a missing comment)', function (): void {
    $s = pl8Conversation();
    $id = (string) pl8Post($s['zelda'], $s['item']->ulid)->assertCreated()->json('data.id');
    $ben = P::client($s['w'], P::BEN);
    $list = $ben->get("ads/items/{$s['item']->ulid}/comments")->assertOk();
    expect($list->json('data.comments.0.id'))->toBe($id)->and($list->json('data.comments.0.mine'))->toBeFalse()->and($list->json('data.comments.0.can.edit'))->toBeFalse();
    $missing = $ben->post('client-comments/01ARZ3NDEKTSV4RRFFQ69G5FAV/edit', ['body' => 'x'])->assertNotFound()->getContent();
    expect($ben->post("client-comments/{$id}/edit", ['body' => 'Not mine.'])->assertNotFound()->getContent())->toBe($missing);
    expect($ben->post("client-comments/{$id}/delete")->assertNotFound()->getContent())->toBe($missing);
    $ben->post("client-comments/{$id}/replies", ['request_id' => (string) Str::uuid(), 'body' => 'Agreed.'])->assertCreated();   // control: may reply
    expect(EditingComment::query()->withoutGlobalScopes()->where('ulid', $id)->value('body'))->toBe('Please brighten the start.');
});

it('the agency and the editor never see a client draft on any PL-7 page; the client never sees the internal conversation', function (): void {
    $s = pl8Conversation();
    $w = $s['w'];
    $version = $w['versions'][0];
    // The job is approved, so PL-7 takes no new comment: the internal row is written as PL-7 wrote it during review.
    P::testOnlyComment($s['item'], ['audience' => 'internal', 'batch_item_id' => null, 'author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'body' => PL8_INTERNAL_CANARY]);
    pl8Post($s['zelda'], $s['item']->ulid, PL8_CLIENT_CANARY)->assertCreated();

    foreach (['manager' => $w['manager'], 'editor' => $w['editor']] as $who => $user) {
        $pages = [R::comments($w, $version, $user)->assertOk(), R::review($w, $user)->assertOk(), R::revisions($w, $user)->assertOk()];
        $all = implode("\n", array_map(static fn ($r): string => (string) $r->getContent(), $pages));
        expect([str_contains($all, PL8_INTERNAL_CANARY), str_contains($all, PL8_CLIENT_CANARY), str_contains($all, 'Zelda')])->toBe([true, false, false], $who);
    }
    $portal = (string) $s['zelda']->get("ads/items/{$s['item']->ulid}/comments")->getContent().$s['zelda']->get("ads/items/{$s['item']->ulid}")->getContent();
    expect([str_contains($portal, PL8_CLIENT_CANARY), str_contains($portal, PL8_INTERNAL_CANARY), str_contains($portal, 'Yorick')])->toBe([true, false, false]);
});

it('EditingCommentScope: who sees which row, per viewer (agency, editor, the brand, another brand)', function (): void {
    $s = pl8Conversation();
    $w = $s['w'];
    $item = $s['item'];
    $x = P::strangers($w);
    $internal = P::testOnlyComment($item, ['audience' => 'internal', 'batch_item_id' => null, 'author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'body' => 'internal']);
    $draft = P::testOnlyComment($item, ['author_kind' => 'client', 'author_client_person_id' => $w['zelda']->id, 'body' => 'draft']);
    $sub = P::testOnlySubmission($s['batch'], $w['zelda']);
    $submitted = P::testOnlyComment($item, ['author_kind' => 'client', 'author_client_person_id' => $w['ben']->id, 'body' => 'sent', 'client_submission_id' => $sub->id]);
    $round = EditingRound::query()->create(['agency_id' => $item->agency_id, 'job_id' => $item->job_id, 'number' => 99, 'state' => EditingRound::RESUBMITTED,
        'reason' => EditingRound::REASON_CLIENT, 'opened_by_kind' => 'agency', 'opened_by_user_id' => $w['manager']->id, 'opened_at' => now(), 'client_submission_id' => $sub->id,
        'resubmitted_at' => now()]);
    $forwarded = P::testOnlyComment($item, ['author_kind' => 'client', 'author_client_person_id' => $w['ben']->id, 'body' => 'fwd', 'client_submission_id' => $sub->id, 'round_id' => $round->id]);
    $agencyReply = P::testOnlyComment($item, ['author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'body' => 'reply', 'parent_id' => $forwarded->id]);

    $seen = static fn (Viewer $v): array => EditingCommentScope::visibleTo($v)->orderBy('id')->pluck('id')->all();
    $agencyId = $w['agency']->id;
    expect($seen(Viewer::agency($agencyId, $w['manager']->id)))->toBe([$internal->id, $submitted->id, $forwarded->id, $agencyReply->id]);
    expect($seen(Viewer::editor($agencyId, $w['editor']->id)))->toBe([$internal->id, $forwarded->id]);
    expect($seen(Viewer::client($w['zelda'])))->toBe([$draft->id, $submitted->id, $forwarded->id, $agencyReply->id]);
    expect($seen(Viewer::client($x['otto'])))->toBe([]);
    expect($seen(Viewer::client($x['olga'])))->toBe([]);
    expect(EditingCommentScope::internal(Viewer::agency($agencyId, $w['manager']->id))->pluck('id')->all())->toBe([$internal->id]);
    expect(EditingCommentScope::internal(Viewer::client($w['zelda']))->pluck('id')->all())->toBe([]);

    // Withdrawn: the brand reads nothing of it any more; the agency still does.
    F::as($w['manager'])->postJson(P::batchUrl($w, $s['batch'], '/withdraw'));   // refused (submitted): the state is unchanged
    ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $s['batch'])->update(['state' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $w['manager']->id]);
    expect($seen(Viewer::client($w['zelda'])))->toBe([]);
    expect($seen(Viewer::agency($agencyId, $w['manager']->id)))->toContain($submitted->id);
});

it('names: the client sees the agency person as "First · Agency" and never the editor; the editor sees "Client" without a name', function (): void {
    $s = pl8Conversation();
    $w = $s['w'];
    $w['manager']->forceFill(['name' => 'Jess Marlow'])->save();
    $top = P::testOnlyComment($s['item'], ['author_kind' => 'client', 'author_client_person_id' => $w['zelda']->id, 'body' => 'Top']);
    P::testOnlyComment($s['item'], ['author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'body' => 'We will fix it.', 'parent_id' => $top->id]);
    $list = $s['zelda']->get("ads/items/{$s['item']->ulid}/comments")->assertOk();
    $agencyName = (string) $w['agency']->name;
    expect($list->json('data.comments.0.replies.0.author'))->toBe(['kind' => 'agency', 'name' => 'Jess · '.$agencyName]);
    $body = (string) $list->getContent();
    expect([str_contains($body, 'Marlow'), str_contains($body, 'Yorick'), preg_match('/\bVane\b/', $body) === 1])->toBe([false, false, false]);

    // As inside a request of the agency (the role is read for the request's agency).
    $names = [$w['zelda']->id => 'Zelda Quill'];
    app(TenancyContext::class)->runAs($w['agency']->id, function () use ($top, $w, $names): void {
        expect(EditingComments::clientAuthor($top, $w['editor'], $names))->toBe(['label' => 'Client']);
        expect(EditingComments::clientAuthor($top, $w['manager'], $names))->toBe(['label' => 'Client', 'name' => 'Zelda Quill']);
    });
});

it('refuses a comment on a superseded item (item.superseded) and after a Submit (comment.batch_submitted); a submitted comment cannot be edited', function (): void {
    $s = pl8Conversation();
    $id = (string) pl8Post($s['zelda'], $s['item']->ulid)->assertCreated()->json('data.id');
    $sub = P::testOnlySubmission($s['batch'], $s['w']['zelda']);
    pl8Post($s['zelda'], $s['item']->ulid)->assertStatus(409)->assertJsonPath('errors.0.code', 'comment.batch_submitted');
    EditingComment::query()->withoutGlobalScopes()->where('ulid', $id)->update(['client_submission_id' => $sub->id]);
    $s['zelda']->post("client-comments/{$id}/edit", ['body' => 'Late edit.'])->assertStatus(409)->assertJsonPath('errors.0.code', 'comment.submitted');
    EditingComment::query()->withoutGlobalScopes()->where('ulid', $id)->update(['client_submission_id' => null]);
    $sub->delete();
    pl8Post($s['zelda'], $s['item']->ulid)->assertCreated();   // control: open again
    ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($s['item']->id)->update(['superseded_at' => now()]);
    pl8Post($s['zelda'], $s['item']->ulid)->assertStatus(409)->assertJsonPath('errors.0.code', 'item.superseded');
});

it('audits a client comment with ids and codes only: the person as actor, the item, the audience; never the text', function (): void {
    $s = pl8Conversation();
    $id = (string) pl8Post($s['zelda'], $s['item']->ulid, PL8_CLIENT_CANARY)->assertCreated()->json('data.id');
    $row = AuditLog::query()->where('action', AuditAction::EditingCommentAdded->value)->latest('id')->firstOrFail();
    expect($row->actor_type)->toBe('client_person')->and((int) $row->actor_id)->toBe($s['w']['zelda']->id);
    expect(F::meta($row))->toMatchArray(['item_id' => $s['item']->id, 'audience' => 'client']);
    $audit = (string) json_encode($row->toArray());
    expect([str_contains($audit, PL8_CLIENT_CANARY), str_contains($audit, 'Zelda'), str_contains($audit, P::ZELDA)])->toBe([false, false, false]);
    expect(EditingComment::query()->withoutGlobalScopes()->where('ulid', $id)->value('audience'))->toBe('client');
});

it('RQ14: deleting a client person deletes their drafts; a colleague\'s reply keeps its place under an emptied parent; submitted rows stay', function (): void {
    $s = pl8Conversation();
    $w = $s['w'];
    $z = $s['zelda'];
    $item = $s['item'];
    $own = (string) pl8Post($z, $item->ulid, 'Mine alone.')->assertCreated()->json('data.id');
    $parent = (string) pl8Post($z, $item->ulid, 'Has a reply.')->assertCreated()->json('data.id');
    $z->post("ads/items/{$item->ulid}/decision", ['decision' => 'approved', 'revision' => 0])->assertOk();
    P::client($w, P::BEN)->post("client-comments/{$parent}/replies", ['request_id' => (string) Str::uuid(), 'body' => 'Ben agrees.'])->assertCreated();
    $other = P::items($s['batch'])[1];
    $sub = P::testOnlySubmission($s['batch']);
    $sent = P::testOnlyComment($other, ['author_kind' => 'client', 'author_client_person_id' => $w['zelda']->id, 'body' => 'Already sent.', 'client_submission_id' => $sub->id]);
    $sub->forceFill(['client_person_id' => $w['zelda']->id])->save();

    ClientPerson::query()->withoutGlobalScopes()->whereKey($w['zelda']->id)->update(['status' => ClientPerson::STATUS_REMOVED, 'removed_at' => now()]);
    app(ClientPeopleService::class)->delete($w['agency'], $w['brand'], $w['admin'], ClientPerson::query()->withoutGlobalScopes()->whereKey($w['zelda']->id)->firstOrFail());

    expect(EditingComment::query()->withoutGlobalScopes()->where('ulid', $own)->exists())->toBeFalse();
    $p = EditingComment::query()->withoutGlobalScopes()->where('ulid', $parent)->firstOrFail();
    expect($p->body)->toBeNull()->and($p->deleted_at)->not->toBeNull()->and($p->author_client_person_id)->toBeNull();
    expect(EditingComment::query()->withoutGlobalScopes()->where('parent_id', $p->id)->value('body'))->toBe('Ben agrees.');
    expect(DB::table('client_ad_drafts')->count())->toBe(0);
    $kept = EditingComment::query()->withoutGlobalScopes()->whereKey($sent->id)->firstOrFail();
    expect($kept->body)->toBe('Already sent.')->and($kept->author_client_person_id)->toBeNull();
    expect($sub->fresh()?->client_person_id)->toBeNull();
});
