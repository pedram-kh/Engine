<?php

declare(strict_types=1);

use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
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
| PL-8 ruling R.5.14 (2026-12-10, tech-debt 178; replaces the R.5.10 pins of Part 2): an item whose ad was RETIRED (its hook left the
| script) leaves the client's view of the batch and no longer counts for Submit, for the counts or for the batch being finished. The one
| exception: an ad the client already approved stays in both libraries. The agency's batch view shows the item, marked "Retired".
*/

/** @param  array<string, mixed>  $w  Hook C (the last) leaves the script; A's and B's words stay "Hello there"; "Send update". */
function pl8RetireHookC(array $w): void
{
    $hooks = ScriptFixtures::hooksOf($w['script']);
    $last = $hooks[count($hooks) - 1];
    WaveScriptHookText::query()->where('hook_id', $last->id)->delete();
    WaveScriptHook::query()->whereKey($last->id)->delete();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'Hello there');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
}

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

    pl8RetireHookC($w);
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

/**
 * The client's ids in the overview's folders and its counts.
 *
 * @return array{ids: list<string>, counts: array<string, int>, total: int}
 */
function pl8ClientView(PortalClient $z, string $batch): array
{
    $ov = $z->get("ads/batches/{$batch}")->assertOk();
    $ids = [];
    $total = 0;
    foreach ((array) $ov->json('data.creators') as $c) {
        $total += (int) $c['item_count'];
        foreach ((array) $z->get("ads/batches/{$batch}/creators/{$c['id']}")->assertOk()->json('data.items') as $card) {
            $ids[] = (string) $card['id'];
        }
    }
    sort($ids);

    return ['ids' => $ids, 'counts' => (array) $ov->json('data.counts'), 'total' => $total];
}

it('R.5.14 (approved before): the retired ad leaves the client\'s batch (folders, counts, its own page 404, no play); the batch closes; it stays in both libraries', function (): void {
    $s = pl8Retired([0]);
    [$w, $batch, $z] = [$s['w'], $s['batch'], $s['z']];
    $c = $s['items'][2];   // ad C: retired, client-approved in sending 1
    $b = $s['items'][1];   // ad B: live, unchanged, client-approved in sending 1 (the positive control)

    $view = pl8ClientView($z, $batch);
    expect($view['ids'])->not->toContain($c->ulid)
        ->and($view['ids'])->toContain($b->ulid)
        ->and($view['total'])->toBe(2)
        // R.5.21: the shown counts are of the whole live batch; B, approved in sending 1, counts as approved.
        ->and($view['counts']['items'])->toBe(2)
        ->and($view['counts']['approved'])->toBe(1)
        ->and($view['counts']['not_reviewed'])->toBe(1)
        ->and($view['counts']['earlier'])->toBe(1);
    $z->get("ads/items/{$c->ulid}")->assertNotFound();
    $z->post("ads/items/{$c->ulid}/play")->assertNotFound();
    $z->get("ads/items/{$b->ulid}")->assertOk();   // control: the unchanged live item opens
    expect(collect((array) $z->get('ads/batches')->assertOk()->json('data.batches'))->firstWhere('id', $batch)['item_count'])->toBe(2);

    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();

    // The agency's view keeps C, marked "Retired"; the batch is finished; the card goes to Approved.
    $agency = F::as($w['manager'])->getJson(P::batchUrl($w, $batch))->assertOk();
    expect($agency->json('data.client_approved'))->toBeTrue()
        ->and(P::row($agency->json('data.items'), 'id', $c->ulid)['retired'])->toBeTrue()
        ->and(P::row($agency->json('data.items'), 'id', $b->ulid)['retired'])->toBeFalse()
        ->and($agency->json('data.item_count'))->toBe(2);
    expect(pl8RetiredStage($w))->toBe('approved');
    // The exception: C, approved by the client, stays in both libraries and plays there.
    expect(P::rows($z->get('ads/library')->assertOk()->json('data.items'))->pluck('id')->all())->toContain($c->ulid);
    expect(P::rows(F::as($w['staff'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->assertOk()->json('data.items'))->pluck('id')->all())->toContain($c->ulid);
    $z->post("ads/library/{$c->ulid}/play")->assertOk();
});

it('R.5.14 (changes asked before, the case that never finished): the retired ad leaves the client\'s view; the batch now closes; not in the library', function (): void {
    $s = pl8Retired([0, 2]);
    [$w, $batch, $z] = [$s['w'], $s['batch'], $s['z']];
    $c = $s['items'][2];   // ad C: retired after the brand asked for changes on it

    expect(EditingAdVersion::query()->withoutGlobalScopes()->where('ad_id', $c->ad_id)->where('status', 'uploaded')->count())->toBe(1);
    $view = pl8ClientView($z, $batch);
    expect($view['ids'])->not->toContain($c->ulid)->and($view['total'])->toBe(2)
        ->and($view['counts']['items'])->toBe(2)->and($view['counts']['approved'])->toBe(1)->and($view['counts']['earlier'])->toBe(1);   // R.5.21
    $z->get("ads/items/{$c->ulid}")->assertNotFound();
    $z->post("ads/items/{$c->ulid}/decision", ['decision' => 'approved', 'revision' => 0])->assertNotFound();

    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();

    // Before R.5.14 this batch never read as finished (C stayed "changes requested" for good). Now it does; C is marked "Retired".
    $agency = F::as($w['manager'])->getJson(P::batchUrl($w, $batch))->assertOk();
    expect($agency->json('data.client_approved'))->toBeTrue()
        ->and(P::row($agency->json('data.items'), 'id', $c->ulid)['retired'])->toBeTrue()
        ->and(P::row($agency->json('data.items'), 'id', $c->ulid)['client_decision'])->toBe('changes_requested');
    expect(pl8RetiredStage($w))->toBe('approved');
    // The board chip counts it no more: "approved" with the two ads that count, not "changes" for good.
    $board = F::as($w['admin'])->getJson('/api/v1/agencies/'.$w['agency']->ulid.'/campaigns/'.$w['campaign']->ulid.'/board')->assertOk()->json();
    $card = Pl62Fixtures::rowWhere($board['data']['relationships']['cards']['data'] ?? $board['data']['cards'] ?? [], 'relationships.assignment.data.id', $w['assignment']->ulid);
    expect($card['attributes']['ads']['client'] ?? null)->toBe(['state' => 'approved', 'count' => 2]);
    $lib = P::rows($z->get('ads/library')->assertOk()->json('data.items'))->pluck('id')->all();
    expect($lib)->not->toContain($c->ulid);
    expect($lib)->toContain(P::current($batch)[0]->ulid);   // positive control: A, approved in sending 2, is there
});

it('R.5.14 (retired before the brand decided): the item leaves the current sending; Submit needs only the others', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::items($batch);
    $z = P::client($w);
    expect(pl8ClientView($z, $batch)['counts']['items'])->toBe(3);   // control: all three before the change

    pl8RetireHookC($w);
    expect(EditingAd::query()->withoutGlobalScopes()->whereKey($items[2]->ad_id)->value('state'))->toBe('retired');

    $view = pl8ClientView($z, $batch);
    expect($view['ids'])->not->toContain($items[2]->ulid)->and($view['counts']['items'])->toBe(2)->and($view['counts']['not_reviewed'])->toBe(2);
    foreach ([0, 1] as $n) {
        $z->post("ads/items/{$items[$n]->ulid}/decision", ['decision' => 'approved', 'revision' => 0])->assertOk();
    }
    $ov = $z->get("ads/batches/{$batch}")->assertOk();
    expect($ov->json('data.can_submit'))->toBeTrue();
    $r = P::submit($z, $batch)->assertOk();
    expect($r->json('data.submission.counts.approved'))->toBe(2);
    expect(EditingAdDecision::query()->withoutGlobalScopes()->where('ad_id', $items[2]->ad_id)->where('decided_by_kind', 'client')->count())->toBe(0);
});

it('R.5.14 (retired after a Submit asked changes on it): Send to editor forwards the other changes and leaves the retired ad out', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::items($batch);
    $z = P::client($w);
    P::decideAll($z, $batch, [0, 2]);
    P::submit($z, $batch)->assertOk();
    pl8RetireHookC($w);
    expect(EditingAd::query()->withoutGlobalScopes()->whereKey($items[2]->ad_id)->value('state'))->toBe('retired');
    $sub = (string) ClientAdSubmission::query()->withoutGlobalScopes()->sole()->ulid;

    P::sendToEditor($w, $sub)->assertOk();
    $agencyRows = EditingAdDecision::query()->withoutGlobalScopes()->where('decided_by_kind', 'agency')->whereNotNull('round_id')->pluck('ad_id')->all();
    expect($agencyRows)->toBe([$items[0]->ad_id])   // A forwarded (the positive control); C left out
        ->and(EditingAd::query()->withoutGlobalScopes()->whereKey($items[0]->ad_id)->value('state'))->toBe('changes_requested')
        ->and(EditingAd::query()->withoutGlobalScopes()->whereKey($items[2]->ad_id)->value('state'))->toBe('retired');
});
