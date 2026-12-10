<?php

declare(strict_types=1);

use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingRound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2, ruling R.5.7 (a question, not a decision; 2026-12-10). PL-7 sends an agency-approved ad back to the agency's
| review (`in_review`, `changed_since_upload`) when its hook's words change (a new script version sent under the editor, "Send update").
| These tests PIN WHAT THE CODE DOES TODAY when that ad (i) sits in a live batch not yet submitted, (ii) has a submitted client decision,
| (iii) is client-approved and in the library. No behaviour is changed here; the Part 2 review carries the answer and a recommendation.
*/

/** @param  array<string, mixed>  $w */
function pl8ChangeHooks(array $w): void
{
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
}

/** @param  array<string, mixed>  $w */
function pl8HookStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

/**
 * @param  array<string, mixed>  $w
 * @return list<string>
 */
function pl8HookAdStates(array $w): array
{
    return array_values(EditingAd::query()->withoutGlobalScopes()->where('job_id', R::job($w)->id)->orderBy('id')->pluck('state')->all());
}

it('R.5.7 (i): in a live batch not yet submitted: the agency side goes back to review; the client still sees and decides the SENT video, reads the NEW hook words, and can Submit', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $before = array_map(static fn ($i): array => [$i->id, $i->ad_version_id], P::items($batch));
    $z = P::client($w);
    expect($z->get('ads/items/'.P::items($batch)[0]->ulid)->assertOk()->json('data.script.hook.texts.audio.en'))->toBe('Hello there');   // control
    $agency0 = F::as($w['manager'])->getJson(P::batchUrl($w, $batch))->assertOk();
    expect(P::rows($agency0->json('data.items'))->pluck('hook_changed')->unique()->values()->all())->toBe([false]);   // control: no mark yet

    pl8ChangeHooks($w);

    // The agency side (PL-7, unchanged): every ad whose hook changed is back in the agency's review; the job is in review.
    expect(R::job($w)->state)->toBe('in_review')
        ->and(pl8HookAdStates($w))->toBe(['in_review', 'in_review', 'in_review'])
        ->and(EditingAd::query()->withoutGlobalScopes()->where('job_id', R::job($w)->id)->where('changed_since_upload', true)->count())->toBe(3);
    // The batch is untouched: the same live items on the same SENT versions; the agency's read names no newer version.
    expect(array_map(static fn ($i): array => [$i->id, $i->ad_version_id], P::items($batch)))->toBe($before);
    $agency = F::as($w['manager'])->getJson(P::batchUrl($w, $batch))->assertOk();
    expect(P::rows($agency->json('data.items'))->pluck('newer_version')->unique()->values()->all())->toBe([false]);
    // R.5.13 (2026-12-10): the agency's batch view marks every ad whose hook words changed after it was sent.
    expect(P::rows($agency->json('data.items'))->pluck('hook_changed')->unique()->values()->all())->toBe([true]);
    // R.5.13: the client's Script tab shows the script the SENT video was made from: the OLD words, not the job's current version.
    $item = P::items($batch)[0];
    expect($z->get("ads/items/{$item->ulid}")->assertOk()->json('data.script.hook.texts.audio.en'))->toBe('Hello there');
    $z->post("ads/items/{$item->ulid}/play")->assertOk();
    // The client can still decide every ad and Submit (nothing else about this flow changes).
    P::decideAll($z, $batch, [0]);
    P::submit($z, $batch)->assertOk()->assertJsonPath('data.created', true);
    expect(ClientAdSubmission::query()->withoutGlobalScopes()->sole()->changes_count)->toBe(1);
});

it('R.5.7 (ii): with a submitted client decision: Send to editor is refused while the agency has not approved the changed ads again (batch.job_not_approved); after it does, it goes through', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $z = P::client($w);
    P::decideAll($z, $batch, [0]);
    P::submit($z, $batch)->assertOk();
    $sub = (string) ClientAdSubmission::query()->withoutGlobalScopes()->sole()->ulid;

    pl8ChangeHooks($w);
    expect(R::job($w)->state)->toBe('in_review');

    P::sendToEditor($w, $sub)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.job_not_approved');
    expect(ClientAdSubmission::query()->withoutGlobalScopes()->sole()->forwarded_at)->toBeNull()
        ->and(EditingRound::query()->withoutGlobalScopes()->where('reason', 'client_feedback')->count())->toBe(0);
    // The client's decision rows stay as they were sent; the client's view of the batch is unchanged (submitted).
    expect($z->get("ads/batches/{$batch}")->assertOk()->json('data.submitted'))->toBeTrue();

    // Positive control: the agency approves the ads again (PL-7 review), then the same Send to editor opens the client round.
    R::approveAll($w);
    expect(R::job($w)->state)->toBe('approved');
    P::sendToEditor($w, $sub)->assertOk();
    expect(EditingRound::query()->withoutGlobalScopes()->where('reason', 'client_feedback')->count())->toBe(1);
});

it('R.5.7 (iii): client-approved and in the library: it stays in the library (client and agency), plays and downloads; send again is refused until the agency approves again, then there is nothing new', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $z = P::client($w);
    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();
    $items = P::items($batch);
    expect(pl8HookStage($w))->toBe('approved');
    $ids = static fn ($r): array => P::rows($r->json('data.items'))->pluck('id')->sort()->values()->all();
    $want = collect($items)->pluck('ulid')->sort()->values()->all();
    expect($ids($z->get('ads/library')->assertOk()))->toBe($want);   // control

    pl8ChangeHooks($w);
    expect(R::job($w)->state)->toBe('in_review')->and(pl8HookAdStates($w))->toBe(['in_review', 'in_review', 'in_review']);

    // Still in both libraries, the same items (the sent versions), playable and downloadable; the card stays Approved.
    expect($ids($z->get('ads/library')->assertOk()))->toBe($want);
    expect($ids(F::as($w['staff'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->assertOk()))->toBe($want);
    $z->post("ads/library/{$items[0]->ulid}/play")->assertOk();
    $z->post("ads/library/{$items[0]->ulid}/download")->assertOk();
    expect(pl8HookStage($w))->toBe('approved');

    // Send again: refused while the job is back in the agency's review; once approved again, nothing is new (the same versions).
    P::sendAgain($w, $batch)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.job_not_approved');
    R::approveAll($w);
    P::sendAgain($w, $batch)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.nothing_new');
});

it('R.5.13: after a new cut against the new words is sent again, its item shows the new words and no mark; an unchanged item keeps the old words and the mark', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $z = P::client($w);
    P::decideAll($z, $batch, [0]);
    P::submit($z, $batch)->assertOk();
    P::sendToEditor($w, (string) ClientAdSubmission::query()->withoutGlobalScopes()->sole()->ulid)->assertOk();
    [$a, $b] = [P::items($batch)[0], P::items($batch)[1]];

    pl8ChangeHooks($w);
    $adA = (string) EditingAd::query()->withoutGlobalScopes()->whereKey($a->ad_id)->value('ulid');
    R::reupload($w, $adA);   // cut against the NEW words
    R::resubmit($w)->assertOk();
    R::approveAll($w);
    P::sendAgain($w, $batch)->assertOk();

    $newA = collect(P::current($batch))->firstWhere('ad_id', $a->ad_id);
    expect($newA)->not->toBeNull();
    assert($newA instanceof ClientAdBatchItem);
    expect($z->get("ads/items/{$newA->ulid}")->assertOk()->json('data.script.hook.texts.audio.en'))->toBe('A better hook');
    expect($z->get("ads/items/{$b->ulid}")->assertOk()->json('data.script.hook.texts.audio.en'))->toBe('Hello there');
    $rows = F::as($w['manager'])->getJson(P::batchUrl($w, $batch))->assertOk()->json('data.items');
    expect(P::row($rows, 'id', $newA->ulid)['hook_changed'])->toBeFalse()
        ->and(P::row($rows, 'id', $b->ulid)['hook_changed'])->toBeTrue();
});
