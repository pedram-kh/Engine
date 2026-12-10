<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Mail\EditingChangesRequestedMail;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Portal\Mail\ClientAdsReadyMail;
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
| PL-8 Stage 1 Part 2 (plan §3.5 steps 2 to 6): the agency reads the brand's feedback, replies in the client conversation, sends the
| changes to the editor (ONE round per job, reason client, the client's comments labelled "Client" for the editor), the editor fixes,
| the agency approves, and SENDS AGAIN: the changed items are superseded by new ones of send 2; the client sees and decides again.
*/

/** @return array{w: array<string, mixed>, batch: string, items: list<ClientAdBatchItem>, sub: string} the brand asked to change item 0 */
function pl8Fb(): array
{
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::current($batch);
    $z = P::client($w);
    $z->post("ads/items/{$items[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 700, 'body' => 'The logo comes too late.'])->assertCreated();
    P::decideAll($z, $batch, [0], 'Show the logo sooner.');
    $sub = (string) P::submit($z, $batch)->assertOk()->json('data.submission.id');

    return ['w' => $w, 'batch' => $batch, 'items' => $items, 'sub' => $sub];
}

/** @param  array<string, mixed>  $w */
function pl8FbStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

it('the agency reads the feedback: the submission, its counts, each item\'s decision with the brand person\'s name and the note', function (): void {
    $s = pl8Fb();
    $r = F::as($s['w']['manager'])->getJson(P::batchUrl($s['w'], $s['batch'], '/feedback'))->assertOk();
    expect($r->json('data.submissions'))->toHaveCount(1);
    $sub = $r->json('data.submissions.0');
    expect($sub['id'])->toBe($s['sub'])->and($sub['counts']['changes_requested'])->toBe(1)->and($sub['can_send_to_editor'])->toBeTrue()
        ->and($sub['by']['name'])->toBe('Zelda Quill');
    $changed = P::row($sub['items'], 'item', $s['items'][0]->ulid);
    expect($changed['decision'])->toBe('changes_requested')->and($changed['note'])->toBe('Show the logo sooner.')->and($changed['comment_count'])->toBe(1);
    // The editor never reads the client's feedback through the agency's route (the editor wall: 404).
    F::as($s['w']['editor'])->getJson(P::batchUrl($s['w'], $s['batch'], '/feedback'))->assertNotFound();
});

it('the agency replies in the client conversation; the brand reads the reply; the editor never sees it', function (): void {
    $s = pl8Fb();
    $comments = F::as($s['w']['manager'])->getJson(P::batchUrl($s['w'], $s['batch'], "/items/{$s['items'][0]->ulid}/client-comments"))->assertOk();
    $cid = (string) $comments->json('data.comments.0.id');
    expect($comments->json('data.comments.0.author.name'))->toBe('Zelda Quill');
    $rid = (string) Str::uuid();
    F::as($s['w']['manager'])->postJson(F::url($s['w'], "/client-comments/{$cid}/replies"), ['request_id' => $rid, 'body' => 'We will fix it.'])->assertCreated();
    F::as($s['w']['manager'])->postJson(F::url($s['w'], "/client-comments/{$cid}/replies"), ['request_id' => $rid, 'body' => 'We will fix it.'])->assertCreated();
    expect(DB::table('editing_comments')->where('parent_id', DB::table('editing_comments')->where('ulid', $cid)->value('id'))->count())->toBe(1);
    $portal = P::client($s['w'])->get("ads/items/{$s['items'][0]->ulid}/comments")->assertOk();
    expect(json_encode($portal->json()))->toContain('We will fix it.');
    P::sendToEditor($s['w'], $s['sub'])->assertOk();
    $rev = R::revisions($s['w'])->assertOk();
    expect(json_encode($rev->json()))->not->toContain('We will fix it.');
});

it('Send to editor: one round per job (reason client, the submission), the ad to changes requested, the card back to In edits', function (): void {
    $s = pl8Fb();
    expect(pl8FbStage($s['w']))->toBe('client_review');
    $r = P::sendToEditor($s['w'], $s['sub'], [$s['items'][0]->ulid => 'Logo in the first two seconds.'])->assertOk();
    expect($r->json('data.jobs'))->toHaveCount(1)->and($r->json('data.submission.forwarded_at'))->not->toBeNull();
    $round = EditingRound::query()->withoutGlobalScopes()->where('job_id', $s['w']['job']->id)->orderByDesc('id')->firstOrFail();
    expect($round->reason)->toBe(EditingRound::REASON_CLIENT)->and($round->client_submission_id)->toBe(ClientAdSubmission::query()->withoutGlobalScopes()->sole()->id)
        ->and(R::job($s['w'])->state)->toBe(EditingJob::CHANGES_REQUESTED);
    expect(EditingAd::query()->withoutGlobalScopes()->whereKey($s['items'][0]->ad_id)->value('state'))->toBe(EditingAd::CHANGES_REQUESTED)
        ->and(EditingAd::query()->withoutGlobalScopes()->whereKey($s['items'][1]->ad_id)->value('state'))->toBe(EditingAd::APPROVED);
    $agencyDecision = EditingAdDecision::query()->withoutGlobalScopes()->where('round_id', $round->id)->sole();
    expect($agencyDecision->decided_by_kind)->toBe(EditingAdDecision::BY_AGENCY)->and($agencyDecision->note)->toBe('Logo in the first two seconds.')
        ->and($agencyDecision->ad_version_id)->toBe($s['items'][0]->ad_version_id);
    expect(pl8FbStage($s['w']))->toBe('in_edits');
    $audit = AuditLog::query()->where('action', 'client_ad_submission.forwarded')->sole();
    expect(array_keys((array) $audit->metadata))->toEqualCanonicalizing(['batch_id', 'submission_id', 'job_ids', 'round_ids']);
    Mail::assertSent(EditingChangesRequestedMail::class, fn (EditingChangesRequestedMail $m): bool => $m->hasTo($s['w']['editor']->email) && $m->withClient);
});

it('the editor\'s round shows the client\'s comment labelled "Client": no name, no person id, no submission id', function (): void {
    $s = pl8Fb();
    P::sendToEditor($s['w'], $s['sub'])->assertOk();
    $rev = R::revisions($s['w'])->assertOk();
    $ad = P::row($rev->json('data.ads'), 'id', EditingAd::query()->withoutGlobalScopes()->whereKey($s['items'][0]->ad_id)->value('ulid'));
    expect($ad['client_comments'])->toHaveCount(1)
        ->and($ad['client_comments'][0]['author'])->toBe(['label' => 'Client'])->and($ad['client_comments'][0]['body'])->toBe('The logo comes too late.');
    $raw = json_encode($rev->json());
    expect($raw)->toContain('The logo comes too late.');   // control: the answer carries the comment
    expect($raw)->not->toContain('Zelda');
    expect($raw)->not->toContain($s['sub']);
    expect($raw)->not->toContain('client_person');
});

it('Send to editor twice is submission.forwarded; one round only', function (): void {
    $s = pl8Fb();
    P::sendToEditor($s['w'], $s['sub'])->assertOk();
    P::sendToEditor($s['w'], $s['sub'])->assertStatus(409)->assertJsonPath('errors.0.code', 'submission.forwarded');
    expect(EditingRound::query()->withoutGlobalScopes()->where('reason', EditingRound::REASON_CLIENT)->count())->toBe(1);
});

it('a submission that asked for no change is submission.nothing_to_send; staff may not send (403); the editor gets 404', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $z = P::client($w);
    P::decideAll($z, $batch);
    $sub = (string) P::submit($z, $batch)->assertOk()->json('data.submission.id');
    P::sendToEditor($w, $sub)->assertStatus(409)->assertJsonPath('errors.0.code', 'submission.nothing_to_send');
    P::sendToEditor($w, $sub, [], $w['editor'])->assertNotFound();
});

it('the full loop: fix, approve, SEND AGAIN: the changed item superseded by one of send 2, the client mailed, decides and submits again', function (): void {
    $s = pl8Fb();
    P::sendToEditor($s['w'], $s['sub'])->assertOk();
    P::sendAgain($s['w'], $s['batch'])->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.job_not_approved');
    $adUlid = (string) EditingAd::query()->withoutGlobalScopes()->whereKey($s['items'][0]->ad_id)->value('ulid');
    R::reupload($s['w'], $adUlid);
    R::resubmit($s['w'])->assertOk();
    R::approveAll($s['w']);
    Mail::fake();
    $r = P::sendAgain($s['w'], $s['batch'])->assertOk();
    $b = P::batch($s['batch']);
    expect($b->send_count)->toBe(2);
    $old = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($s['items'][0]->id)->firstOrFail();
    expect($old->superseded_at)->not->toBeNull();
    $now = P::current($s['batch']);
    expect($now)->toHaveCount(1)->and($now[0]->ad_id)->toBe($s['items'][0]->ad_id)->and($now[0]->send_number)->toBe(2)
        ->and($now[0]->ad_version_id)->not->toBe($s['items'][0]->ad_version_id);
    // The unchanged item stays live in send 1, already approved by the client.
    expect(ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($s['items'][1]->id)->value('superseded_at'))->toBeNull();
    expect(pl8FbStage($s['w']))->toBe('client_review');
    Mail::assertSent(ClientAdsReadyMail::class, fn (ClientAdsReadyMail $m): bool => $m->again);
    expect(AuditLog::query()->where('action', 'client_ad_batch.sent_again')->sole()->metadata)->toEqualCanonicalizing(['batch_id' => $b->id, 'send_number' => 2, 'item_count' => 1]);
    $r->assertJsonPath('data.send_count', 2);

    $z = P::client($s['w']);
    P::submit($z, $s['batch'], 1)->assertStatus(409)->assertJsonPath('errors.0.code', 'submit.stale');
    P::decideAll($z, $s['batch']);
    P::submit($z, $s['batch'], 2)->assertOk();
    // Every live ad now client-approved: the card to Approved; the old submission can no longer be sent (submission.stale).
    expect(pl8FbStage($s['w']))->toBe('approved');
    P::sendToEditor($s['w'], $s['sub'])->assertStatus(409);
});

it('send again with nothing new is batch.nothing_new; while the client has not submitted it is batch.awaiting_client', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    P::sendAgain($w, $batch)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.awaiting_client');
    $z = P::client($w);
    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();
    P::sendAgain($w, $batch)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.nothing_new');
});
