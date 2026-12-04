<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\HandoffBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 walk fixes F3 and F4. F3: a wave campaign's assignment detail (the board drawer's Detail tab) carries the wave status and the
 * brief's node; the decline reason only for an admin or manager; a normal campaign and the flag off carry no such key. F4: once the
 * brief is sent the board card and the campaign's Creators tab say "brief_sent"; a creator who declined after it reads "Declined"
 * (a `declined_by_creator` marker and an invite state of `declined`), never "Cancelled".
 */

function wfBase(array $w): string
{
    return '/api/v1/agencies/'.$w['agency']->ulid.'/campaigns/'.$w['campaign']->ulid;
}

it('F3: before the send the detail carries the wave status and why the brief is not ready; the dates only after the send', function (): void {
    $w = F::ready();
    $before = F::as($w['admin'])->getJson(wfBase($w).'/assignments/'.$w['assignment']->ulid)->assertOk()->json('data.attributes.wave_handoff');
    expect($before['wave_status'])->toBe('confirmed')->and($before['handoff']['state'])->toBe('not_sent')
        ->and($before['handoff']['ready'])->toBeTrue()->and($before['handoff'])->not->toHaveKey('dates');

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $after = F::as($w['admin'])->getJson(wfBase($w).'/assignments/'.$w['assignment']->ulid)->assertOk()->json('data.attributes.wave_handoff');
    expect($after['handoff']['state'])->toBe('sent')->and(array_keys($after['handoff']['dates']))->toBe(['acknowledge_by', 'film_by', 'upload_by']);
});

it('F3: the decline reason is read by an admin and a manager and never by staff', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    F::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'Family trip that week.'])->assertOk();

    foreach (['admin', 'manager'] as $role) {
        $node = F::as($w[$role])->getJson(wfBase($w).'/assignments/'.$w['assignment']->ulid)->assertOk()->json('data.attributes.wave_handoff');
        expect($node['handoff']['state'])->toBe('declined')->and($node['handoff']['decline_reason'])->toBe('Family trip that week.');
    }
    $staff = F::as($w['staff'])->getJson(wfBase($w).'/assignments/'.$w['assignment']->ulid);
    if ($staff->getStatusCode() === 200) {
        expect($staff->json('data.attributes.wave_handoff.handoff'))->not->toHaveKey('decline_reason')
            ->and(json_encode($staff->json()))->not->toContain('Family trip');
    }
});

it('F3: a normal campaign and the flag off carry no wave_handoff key', function (): void {
    $w = F::ready();
    $normal = Campaign::factory()->createOne(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    $creator = Creator::factory()->approved()->create();
    $a = CampaignAssignment::factory()->createOne(['campaign_id' => $normal->id, 'creator_id' => $creator->id, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'status' => AssignmentStatus::Accepted]);
    $json = F::as($w['admin'])->getJson('/api/v1/agencies/'.$w['agency']->ulid.'/campaigns/'.$normal->ulid.'/assignments/'.$a->ulid)->assertOk()->json('data.attributes');
    expect($json)->not->toHaveKey('wave_handoff');

    Feature::deactivate(HandoffEnabled::NAME);
    $off = Pl61Current::test()->actingAs($w['admin'])->getJson(wfBase($w).'/assignments/'.$w['assignment']->ulid)->assertOk()->json('data.attributes');
    expect($off)->not->toHaveKey('wave_handoff');
});

it('F4: the board card and the Creators tab say the brief is sent; after a decline both say Declined and the brief is no longer "sent"', function (): void {
    $w = F::ready();
    $board = static fn () => collect(F::as($w['admin'])->getJson(wfBase($w).'/board')->assertOk()->json('data.relationships.cards.data') ?? F::as($w['admin'])->getJson(wfBase($w).'/board')->json('data.cards'))
        ->first(fn (array $c) => ($c['relationships']['assignment']['data']['id'] ?? null) === $w['assignment']->ulid);
    $tab = static fn () => collect(F::as($w['admin'])->getJson(wfBase($w).'/assignments')->assertOk()->json('data'))->firstWhere('id', $w['assignment']->ulid);

    expect($board()['attributes'])->not->toHaveKey('brief_sent')->and($tab()['attributes'])->not->toHaveKey('brief_sent');

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    expect($board()['attributes']['brief_sent'])->toBeTrue()->and($tab()['attributes']['brief_sent'])->toBeTrue();

    F::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'No time.'])->assertOk();
    $card = $board();
    expect($card['attributes'])->not->toHaveKey('brief_sent')
        ->and($card['invite_state'])->toBe('declined')
        ->and($tab()['attributes']['declined_by_creator'])->toBeTrue()
        ->and($tab()['attributes'])->not->toHaveKey('brief_sent');

    // The wave card's own detail line: no "Cancelled" under "Declined".
    $list = '/api/v1/agencies/'.$w['agency']->ulid.'/brands/'.$w['brand']->ulid.'/waves/'.$w['wave']->ulid.'/strategy/creators';
    $row = collect(F::as($w['admin'])->getJson($list)->assertOk()->json('data.markets'))->flatMap(fn ($m) => $m['slots'])->firstWhere('id', $w['slot']->ulid);
    expect($row['status'])->toBe('declined')->and($row['detail'])->not->toBe('cancelled');
    expect(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(1);
});
