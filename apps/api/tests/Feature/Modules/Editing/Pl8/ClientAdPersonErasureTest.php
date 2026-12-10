<?php

declare(strict_types=1);

use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\ClientPeopleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2, plan §11 and RQ14, through the product: Zelda submits (a comment, a change on one ad, approval of the rest),
| writes a draft on a later sending, and is deleted. What she submitted stays (comment text, decisions, the submission) with her person
| columns empty, shown to the agency as nobody's name; her unsubmitted draft and draft decision go; the agency can still send her
| feedback to the editor, who still sees "Client"; the library keeps the ads she approved; her name is in no answer afterwards.
*/

function pl8EraseZelda(array $w): void
{
    $id = $w['zelda']->id;
    ClientPerson::query()->withoutGlobalScopes()->whereKey($id)->update(['status' => ClientPerson::STATUS_REMOVED, 'removed_at' => now()]);
    app(ClientPeopleService::class)->delete($w['agency'], $w['brand'], $w['admin'], ClientPerson::query()->withoutGlobalScopes()->whereKey($id)->firstOrFail());
}

it('her submitted feedback stays without her name; Send to editor still works; the editor still sees "Client"; the library keeps her approvals', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::current($batch);
    $z = P::client($w);
    $z->post("ads/items/{$items[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 700, 'body' => 'Logo too late.'])->assertCreated();
    P::decideAll($z, $batch, [0], 'Show the logo sooner.');
    $sub = (string) P::submit($z, $batch)->assertOk()->json('data.submission.id');
    $feedback = F::as($w['manager'])->getJson(P::batchUrl($w, $batch, '/feedback'))->assertOk();
    expect($feedback->json('data.submissions.0.by.name'))->toBe('Zelda Quill');   // control: named before

    // Controls: before the delete each person column holds her id.
    $subId = (int) ClientAdSubmission::query()->withoutGlobalScopes()->where('ulid', $sub)->value('id');
    expect(ClientAdSubmission::query()->withoutGlobalScopes()->whereKey($subId)->value('client_person_id'))->toBe($w['zelda']->id);
    expect(EditingAdDecision::query()->withoutGlobalScopes()->where('client_submission_id', $subId)->where('decided_by_client_person_id', $w['zelda']->id)->count())->toBe(count($items));
    expect(EditingComment::query()->withoutGlobalScopes()->where('client_submission_id', $subId)->value('author_client_person_id'))->toBe($w['zelda']->id);

    pl8EraseZelda($w);

    expect(ClientPerson::query()->withoutGlobalScopes()->whereKey($w['zelda']->id)->exists())->toBeFalse();
    $s = ClientAdSubmission::query()->withoutGlobalScopes()->where('ulid', $sub)->firstOrFail();
    expect($s->client_person_id)->toBeNull();
    $decisions = EditingAdDecision::query()->withoutGlobalScopes()->where('client_submission_id', $s->id)->get();
    expect($decisions)->toHaveCount(count($items));
    expect($decisions->whereNotNull('decided_by_client_person_id'))->toHaveCount(0);
    expect($decisions->firstWhere('decision', EditingAdDecision::CHANGES_REQUESTED)?->note)->toBe('Show the logo sooner.');
    $comment = EditingComment::query()->withoutGlobalScopes()->where('client_submission_id', $s->id)->sole();
    expect($comment->body)->toBe('Logo too late.')->and($comment->author_client_person_id)->toBeNull();

    $after = F::as($w['manager'])->getJson(P::batchUrl($w, $batch, '/feedback'))->assertOk();
    expect($after->json('data.submissions.0.by.name'))->toBeNull()->and($after->json('data.submissions.0.counts.changes_requested'))->toBe(1);
    $thread = F::as($w['manager'])->getJson(P::batchUrl($w, $batch, "/items/{$items[0]->ulid}/client-comments"))->assertOk();
    expect($thread->json('data.comments.0.body'))->toBe('Logo too late.')->and($thread->json('data.comments.0.author.name'))->toBeNull();
    expect((string) $after->getContent().$thread->getContent())->not->toContain('Zelda');

    P::sendToEditor($w, $sub)->assertOk();
    $ad = P::row(R::revisions($w)->assertOk()->json('data.ads'), 'id', EditingAd::query()->withoutGlobalScopes()->whereKey($items[0]->ad_id)->value('ulid'));
    expect($ad['client_comments'][0]['author'])->toBe(['label' => 'Client'])->and($ad['client_comments'][0]['body'])->toBe('Logo too late.');

    $ben = P::client($w, P::BEN);
    $lib = (string) $ben->get('ads/library')->assertOk()->getContent();
    expect($lib)->toContain($items[1]->ulid);   // the ad she approved stays in the brand's library
    expect($lib)->not->toContain('Zelda');
});

it('RQ14: her unsubmitted draft comment and draft decision on a later sending go; a colleague\'s draft stays (control)', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::current($batch);
    $z = P::client($w);
    P::decideAll($z, $batch, [0]);
    $sub = (string) P::submit($z, $batch)->assertOk()->json('data.submission.id');
    P::sendToEditor($w, $sub)->assertOk();
    R::reupload($w, (string) EditingAd::query()->withoutGlobalScopes()->whereKey($items[0]->ad_id)->value('ulid'));
    R::resubmit($w)->assertOk();
    R::approveAll($w);
    P::sendAgain($w, $batch)->assertOk();
    $new = P::current($batch)[0];
    $z = P::client($w);
    $mine = (string) $z->post("ads/items/{$new->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 100, 'body' => 'Zelda draft.'])->assertCreated()->json('data.id');
    $z->post("ads/items/{$new->ulid}/decision", ['decision' => 'approved', 'revision' => 0])->assertOk();
    $ben = P::client($w, P::BEN);
    $his = (string) $ben->post("ads/items/{$new->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 200, 'body' => 'Ben draft.'])->assertCreated()->json('data.id');
    expect(DB::table('client_ad_drafts')->where('client_person_id', $w['zelda']->id)->count())->toBe(1);   // control: her draft decision exists

    pl8EraseZelda($w);

    expect(EditingComment::query()->withoutGlobalScopes()->where('ulid', $mine)->exists())->toBeFalse();
    expect(EditingComment::query()->withoutGlobalScopes()->where('ulid', $his)->value('body'))->toBe('Ben draft.');
    expect(DB::table('client_ad_drafts')->count())->toBe(0);
    // Ben can still decide and Submit the sending (Zelda's draft decision is gone, so it is his now).
    $ben = P::client($w, P::BEN);
    P::decideAll($ben, $batch);
    P::submit($ben, $batch)->assertOk();
});
