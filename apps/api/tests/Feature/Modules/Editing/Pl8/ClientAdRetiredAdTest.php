<?php

declare(strict_types=1);

use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptHookText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\Support\PortalClient;
use Tests\Support\ScriptFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2, ruling R.5.10 (2026-12-10): retired ads in a batch. NO behaviour change: these tests PIN what the client sees and
| can do with the item of an ad that was RETIRED (its hook left the script) while the batch was out, after a "send again". The
| retired ad gets no new item (send again carries only live, agency-approved ads), so its item stays live with sending 1 and the
| decision the brand sent then. Two cases: that decision was "approved", or "changes requested".
*/

/**
 * Sending 1 (ads A, B, C), the brand Submits with changes on `$changes`, Send to editor; then hook C leaves the script (ad C retired);
 * the editor uploads a new A; the agency approves A; send again (sending 2: only A).
 *
 * @param  list<int>  $changes
 * @return array{w: array<string, mixed>, batch: string, items: list<ClientAdBatchItem>, z: PortalClient}
 */
function pl8Retired(array $changes): array
{
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::items($batch);
    $z = P::client($w);
    P::decideAll($z, $batch, $changes);
    P::submit($z, $batch)->assertOk();
    P::sendToEditor($w, (string) ClientAdSubmission::query()->withoutGlobalScopes()->sole()->ulid)->assertOk();

    // Hook C leaves the script; the words of A and B stay the same ("Hello there"), so only C changes.
    $hooks = ScriptFixtures::hooksOf($w['script']);
    $last = $hooks[count($hooks) - 1];
    WaveScriptHookText::query()->where('hook_id', $last->id)->delete();
    WaveScriptHook::query()->whereKey($last->id)->delete();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'Hello there');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
    expect(EditingAd::query()->withoutGlobalScopes()->whereKey($items[2]->ad_id)->value('state'))->toBe('retired');

    $adA = (string) EditingAd::query()->withoutGlobalScopes()->whereKey($items[0]->ad_id)->value('ulid');
    $v = R::reupload($w, $adA);
    R::resubmit($w)->assertOk();
    R::approve($w, $adA, $v)->assertOk();
    expect(R::job($w)->state)->toBe('approved');
    P::sendAgain($w, $batch)->assertOk();

    return ['w' => $w, 'batch' => $batch, 'items' => $items, 'z' => $z];
}

/** @param  array<string, mixed>  $w */
function pl8RetiredStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

it('R.5.10 (approved before): the retired ad\'s item stays visible as decided and approved; not decidable, no comment; does not block Submit; the batch closes; it stays in the library', function (): void {
    $s = pl8Retired([0]);
    [$w, $batch, $z] = [$s['w'], $s['batch'], $s['z']];
    $c = $s['items'][2];   // ad C: retired, client-approved in sending 1

    // Its item is still live, from sending 1, on the version the client approved.
    $fresh = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($c->id)->firstOrFail();
    expect($fresh->superseded_at)->toBeNull()->and($fresh->send_number)->toBe(1)->and($fresh->ad_version_id)->toBe($c->ad_version_id);
    expect(P::current($batch))->toHaveCount(1);

    // VISIBLE: in the overview's counts as an earlier item, in its folder, and on its own page with the decision sent; it plays.
    $ov = $z->get("ads/batches/{$batch}")->assertOk();
    expect($ov->json('data.counts.items'))->toBe(1)->and($ov->json('data.counts.earlier'))->toBe(2)
        ->and($ov->json('data.creators.0.item_count'))->toBe(3);
    $card = P::row($z->get("ads/batches/{$batch}/creators/".$ov->json('data.creators.0.id'))->assertOk()->json('data.items'), 'id', $c->ulid);
    expect($card['in_sending'])->toBeFalse()->and($card['decision'])->toBe('approved')->and($card['downloadable'])->toBeTrue();
    expect($z->get("ads/items/{$c->ulid}")->assertOk()->json('data.decision'))->toBe('approved');
    $z->post("ads/items/{$c->ulid}/play")->assertOk();

    // NOT DECIDABLE, no new comment (it is not part of the current sending).
    $z->post("ads/items/{$c->ulid}/decision", ['decision' => 'changes_requested', 'note' => 'Again', 'revision' => 0])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'item.not_in_sending');
    $z->post("ads/items/{$c->ulid}/comments", ['at_ms' => 1000, 'body' => 'One more thing', 'request_id' => 'r-retired-1'])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'item.not_in_sending');

    // DOES NOT BLOCK SUBMIT: deciding the one current item is enough.
    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();

    // THE BATCH CLOSES (every live item client-approved, C included); the card goes to Approved; C stays in both libraries.
    expect(F::as($w['manager'])->getJson(P::batchUrl($w, $batch))->assertOk()->json('data.client_approved'))->toBeTrue();
    expect(pl8RetiredStage($w))->toBe('approved');
    expect(P::rows($z->get('ads/library')->assertOk()->json('data.items'))->pluck('id')->all())->toContain($c->ulid);
    expect(P::rows(F::as($w['staff'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->assertOk()->json('data.items'))->pluck('id')->all())->toContain($c->ulid);
});

it('R.5.10 (changes asked before): the retired ad\'s item stays visible as "changes requested" for good; not decidable; does not block Submit; the batch never reads as closed; the card still reaches Approved; not in the library', function (): void {
    $s = pl8Retired([0, 2]);
    [$w, $batch, $z] = [$s['w'], $s['batch'], $s['z']];
    $c = $s['items'][2];   // ad C: retired after the brand asked for changes on it

    $fresh = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($c->id)->firstOrFail();
    expect($fresh->superseded_at)->toBeNull()->and($fresh->send_number)->toBe(1);
    // The editor never got a new version of C to make: the ad is retired with the version the client asked to change.
    expect(EditingAdVersion::query()->withoutGlobalScopes()->where('ad_id', $c->ad_id)->where('status', 'uploaded')->count())->toBe(1);

    $ov = $z->get("ads/batches/{$batch}")->assertOk();
    expect($ov->json('data.counts.items'))->toBe(1)->and($ov->json('data.counts.earlier'))->toBe(2);
    $card = P::row($z->get("ads/batches/{$batch}/creators/".$ov->json('data.creators.0.id'))->assertOk()->json('data.items'), 'id', $c->ulid);
    expect($card['in_sending'])->toBeFalse()->and($card['decision'])->toBe('changes_requested')->and($card['downloadable'])->toBeFalse();
    $z->post("ads/items/{$c->ulid}/decision", ['decision' => 'approved', 'revision' => 0])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'item.not_in_sending');

    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();

    // The agency's batch never reads as client-approved (C stays "changes requested"); the board rule leaves retired ads out, so the
    // card still moves to Approved; C is not in the library.
    expect(F::as($w['manager'])->getJson(P::batchUrl($w, $batch))->assertOk()->json('data.client_approved'))->toBeFalse();
    expect(pl8RetiredStage($w))->toBe('approved');
    $lib = P::rows($z->get('ads/library')->assertOk()->json('data.items'))->pluck('id')->all();
    expect($lib)->not->toContain($c->ulid);
    expect($lib)->toContain(P::current($batch)[0]->ulid);   // positive control: A, approved in sending 2, is there
    // Send again has nothing new to carry for C (it is retired): with no other change it is refused.
    P::sendAgain($w, $batch)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.nothing_new');
});
