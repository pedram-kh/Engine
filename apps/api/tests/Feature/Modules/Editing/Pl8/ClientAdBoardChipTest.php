<?php

declare(strict_types=1);

use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\EditingAd;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2, plan §10: the wave board's "Ads: …" chip gains client words, under `ads.client`: `with_client` (count = ads with
| the brand), `changes` (count = ads the brand asked to change), `approved` (count = ads the brand approved). Only with client ad review
| on; with it off the chip is PL-7's (no `client` key). A withdrawn batch is no longer "with the client".
*/

/**
 * @param  array<string, mixed>  $w
 * @return array<string, mixed> the card's `ads` line (the test fails when the card has none)
 */
function pl8ChipAds(array $w, bool $flagsAsTheyAre = false): array
{
    // F::as() switches every flag on again; the flag-off read goes through the plain client.
    $client = $flagsAsTheyAre ? Pl61Current::test()->actingAs($w['admin']) : F::as($w['admin']);
    $json = $client->getJson('/api/v1/agencies/'.$w['agency']->ulid.'/campaigns/'.$w['campaign']->ulid.'/board')->assertOk()->json();
    $card = Pl62Fixtures::rowWhere($json['data']['relationships']['cards']['data'] ?? $json['data']['cards'] ?? [], 'relationships.assignment.data.id', $w['assignment']->ulid);
    $ads = $card['attributes']['ads'] ?? null;
    if (! is_array($ads)) {
        throw new RuntimeException('The card has no ads line.');
    }

    return $ads;
}

it('no client words before a send (control: the PL-7 line is there); sent: "with client" with the count', function (): void {
    Mail::fake();
    $w = P::approved();
    $before = pl8ChipAds($w);
    expect($before)->not->toBeNull()->and($before['state'])->toBe('approved');
    expect($before)->not->toHaveKey('client');
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    expect(pl8ChipAds($w)['client'])->toBe(['state' => 'with_client', 'count' => count(P::current($batch))]);
});

it('the brand asks for a change on one ad: "changes" 1, also after Send to editor; after the fix, send again and approval: "approved" with every ad', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::current($batch);
    $z = P::client($w);
    P::decideAll($z, $batch, [0]);
    $sub = (string) P::submit($z, $batch)->assertOk()->json('data.submission.id');
    expect(pl8ChipAds($w)['client'])->toBe(['state' => 'changes', 'count' => 1]);
    P::sendToEditor($w, $sub)->assertOk();
    $ads = pl8ChipAds($w);
    expect($ads['state'])->toBe('changes_requested')->and($ads['client'])->toBe(['state' => 'changes', 'count' => 1]);

    R::reupload($w, (string) EditingAd::query()->withoutGlobalScopes()->whereKey($items[0]->ad_id)->value('ulid'));
    R::resubmit($w)->assertOk();
    R::approveAll($w);
    P::sendAgain($w, $batch)->assertOk();
    // Send 2: the new item has no decision yet, the others are approved: with the client.
    expect(pl8ChipAds($w)['client'])->toBe(['state' => 'with_client', 'count' => count($items)]);
    $z = P::client($w);
    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();
    expect(pl8ChipAds($w)['client'])->toBe(['state' => 'approved', 'count' => count($items)]);
});

it('with client ad review off the chip is PL-7\'s: no client key (control: on, it has one)', function (): void {
    Mail::fake();
    $w = P::approved();
    P::send($w)->assertCreated();
    expect(pl8ChipAds($w))->toHaveKey('client');   // control
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    expect(ClientAdReviewEnabled::active())->toBeFalse();
    $off = pl8ChipAds($w, true);
    expect($off)->not->toBeNull()->and($off['state'])->toBe('approved');
    expect($off)->not->toHaveKey('client');
});

it('a withdrawn batch is no longer with the client: no client key (control before the withdraw)', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    expect(pl8ChipAds($w))->toHaveKey('client');   // control
    F::as($w['manager'])->postJson(P::batchUrl($w, $batch, '/withdraw'))->assertOk();
    expect(pl8ChipAds($w))->not->toHaveKey('client');
});
