<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.3 (agency web): the board card carries the one-line footage state once the creator has begun, so the card can read
 * "Uploading n of m", "Submitted", "Re-film asked" and "Footage approved"; the drawer's Detail node carries the same line. A card with
 * no footage started carries no such key.
 */

function pl63Card(array $w): array
{
    $json = F::as($w['admin'])->getJson('/api/v1/agencies/'.$w['agency']->ulid.'/campaigns/'.$w['campaign']->ulid.'/board')->assertOk()->json();

    return Pl62Fixtures::rowWhere($json['data']['relationships']['cards']['data'] ?? $json['data']['cards'] ?? [], 'relationships.assignment.data.id', $w['assignment']->ulid);
}

it('the board card has no footage key until the creator starts; then it follows her: started, submitted, re-film asked, approved', function (): void {
    $w = F::sent();
    expect(pl63Card($w)['attributes'])->not->toHaveKey('footage');

    $slots = F::slots($w);
    F::upload($w, $slots[0]['id']);
    $card = pl63Card($w);
    expect($card['attributes']['footage'])->toMatchArray(['state' => 'in_progress', 'filled' => 1]);

    F::fillAndSubmit($w);
    $submitted = pl63Card($w);
    expect($submitted['attributes']['footage']['state'])->toBe('submitted')
        ->and($submitted['attributes']['footage']['filled'])->toBeGreaterThan(0);

    $review = F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk()->json('data.slots');
    $first = $review[0];
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$first['clip']['id']}/refilm"), ['note' => 'Too dark.'])->assertOk();
    expect(pl63Card($w)['attributes']['footage']['state'])->toBe('refilm_asked');
});

it('every clip approved: the card says approved and stays in the column it was moved to on submit; the drawer node says so too', function (): void {
    $w = F::sent();
    F::fillAndSubmit($w);
    $columnBefore = pl63Card($w)['relationships']['column']['data']['id'];
    foreach (F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk()->json('data.slots') as $slot) {
        if ($slot['clip'] !== null) {
            F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slot['clip']['id']}/approve"))->assertOk();
        }
    }
    $card = pl63Card($w);
    expect($card['attributes']['footage']['state'])->toBe('approved')
        ->and($card['relationships']['column']['data']['id'])->toBe($columnBefore);

    $node = F::as($w['admin'])->getJson('/api/v1/agencies/'.$w['agency']->ulid.'/campaigns/'.$w['campaign']->ulid.'/assignments/'.$w['assignment']->ulid)
        ->assertOk()->json('data.attributes.wave_handoff.handoff.footage');
    expect($node['state'])->toBe('approved');
});
