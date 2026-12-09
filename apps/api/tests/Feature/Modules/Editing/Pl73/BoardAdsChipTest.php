<?php

declare(strict_types=1);

use App\Modules\Editing\Features\EditingEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\Support\Pl73Fixtures as R;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 walk, ruling C5 — the wave board's card carries an `ads` line for the "Ads: …" chip, read in the board's own request (one
 * grouped read per campaign, never a request per card): in review, changes requested, n of m approved, approved. Nothing before a
 * job of the creator is sent for review; nothing and no read with the flag off. The normal campaign's board is pinned, query counts
 * included, by Pl61NormalCampaignUnchangedTest.
 */

/**
 * @param  array<string, mixed>  $w
 * @return array<string, mixed>
 */
function pl73BoardCard(array $w, bool $flagsAsTheyAre = false): array
{
    // F::as() switches every flag on again; the flag-off read goes through the plain client.
    $client = $flagsAsTheyAre ? Pl61Current::test()->actingAs($w['admin']) : F::as($w['admin']);
    $json = $client->getJson('/api/v1/agencies/'.$w['agency']->ulid.'/campaigns/'.$w['campaign']->ulid.'/board')->assertOk()->json();

    return Pl62Fixtures::rowWhere($json['data']['relationships']['cards']['data'] ?? $json['data']['cards'] ?? [], 'relationships.assignment.data.id', $w['assignment']->ulid);
}

it('no ads line while the job is being edited; once sent for review: "in review" (the control)', function (): void {
    $w = A::claimed();
    expect(pl73BoardCard($w)['attributes'])->not->toHaveKey('ads');

    foreach (A::ads($w) as $ad) {
        A::upload($w, (string) $ad['id'], 'mp4', ['reported_duration_ms' => R::LENGTH_MS])->assertOk();
    }
    A::submit($w)->assertOk();
    $ads = pl73BoardCard($w)['attributes']['ads'];
    expect($ads['state'])->toBe('in_review')->and($ads['approved'])->toBe(0)->and($ads['total'])->toBe(count(A::ads($w)));
});

it('one ad approved of several: "partly" with the counts; every ad approved: "approved"', function (): void {
    $w = R::inReview();
    expect(count($w['ads']))->toBeGreaterThan(1);
    R::approve($w, $w['ads'][0], $w['versions'][0])->assertOk();
    expect(pl73BoardCard($w)['attributes']['ads'])->toBe(['state' => 'partly', 'approved' => 1, 'total' => count($w['ads'])]);

    R::approveAll($w);
    expect(pl73BoardCard($w)['attributes']['ads'])->toBe(['state' => 'approved', 'approved' => count($w['ads']), 'total' => count($w['ads'])]);
});

it('changes requested on one ad: "changes requested", whatever else is approved', function (): void {
    $w = R::inReview();
    R::approve($w, $w['ads'][0], $w['versions'][0])->assertOk();
    R::changes($w, $w['ads'][1], $w['versions'][1])->assertOk();
    expect(pl73BoardCard($w)['attributes']['ads']['state'])->toBe('changes_requested');
});

it('flag off: no ads line and no read of the editing tables in the board request; flag on reads them once (the control)', function (): void {
    $w = R::inReview();

    $sql = [];
    DB::listen(static function ($q) use (&$sql): void {
        $sql[] = $q->sql;
    });
    $on = pl73BoardCard($w);
    $readsOn = count(array_filter($sql, static fn (string $s): bool => str_contains($s, 'editing_jobs')));
    expect($on['attributes'])->toHaveKey('ads')->and($readsOn)->toBe(1);

    Feature::deactivate(EditingEnabled::NAME);
    $sql = [];
    $off = pl73BoardCard($w, flagsAsTheyAre: true);
    expect(Feature::active(EditingEnabled::NAME))->toBeFalse();
    expect($off['attributes'])->not->toHaveKey('ads')
        ->and(array_values(array_filter($sql, static fn (string $s): bool => str_contains($s, 'editing_'))))->toBe([]);
});
