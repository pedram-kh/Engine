<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures as H;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk C4, C6, C8, C10, C12 (Pedram, 2026-12-21): the Scripts step carries the same brief state as the creator's card; both say where
 * the editing of each script is; the board card says whether the brief was acknowledged, with its three dates.
 */

/** Every flag on (a sync job flushes the array flag store in a test), except `$off`. */
function briefFlags(?string $off): void
{
    H::allFlags();
    Feature::activate(EditingEnabled::NAME);
    if ($off !== null) {
        Feature::deactivate($off);
    }
}

/** @param  array<string, mixed>  $w @return array<string, mixed> the creator's row on the Scripts step */
function railRow(array $w, string $as = 'admin', ?string $off = null): array
{
    briefFlags($off);
    $market = $w['slot']->market()->firstOrFail()->ulid;

    return H::rowWhere(S::call($w[$as], 'GET', S::u($w, 'scripts')."?market={$market}")->assertOk()->json('data.rail.creators'), 'id', $w['slot']->ulid);
}

/** @param  array<string, mixed>  $w @return array<string, mixed> the same creator on the Creators step */
function cardRow(array $w, ?string $off = null): array
{
    briefFlags($off);

    return H::slotRow(S::call($w['admin'], 'GET', S::u($w, 'creators'))->assertOk()->json('data.markets'), $w['slot']->ulid);
}

/** @param  array<string, mixed>  $w @return array<string, mixed> */
function boardCard(array $w, ?string $off = null): array
{
    briefFlags($off);
    app(TenancyContext::class)->forget();
    $json = Pl61Current::test()->actingAs($w['admin'])->getJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/board")->assertOk()->json();

    return H::rowWhere($json['data']['relationships']['cards']['data'] ?? $json['data']['cards'] ?? [], 'relationships.assignment.data.id', $w['assignment']->ulid)['attributes'];
}

it('the Scripts step says ready, then sent, then acknowledged, exactly as the creator\'s card; staff read it too', function (): void {
    $w = H::ready();
    expect(railRow($w)['handoff']['ready'])->toBeTrue()->and(railRow($w)['handoff'])->toBe(cardRow($w)['handoff'])->and(railRow($w, 'staff')['handoff']['state'])->toBe('not_sent');

    H::as($w['admin'])->postJson(H::url($w, $w['slot']), [])->assertCreated();
    expect(railRow($w)['handoff']['state'])->toBe('sent')->and(railRow($w)['handoff'])->toBe(cardRow($w)['handoff']);
    H::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/acknowledge")->assertSuccessful();
    expect(railRow($w)['handoff']['state'])->toBe('acknowledged');

    expect(railRow($w, off: HandoffEnabled::NAME))->not->toHaveKey('handoff')->and(railRow($w, off: HandoffEnabled::NAME))->not->toHaveKey('not_told_yet');
});

it('the Scripts step says that an applicant was not told yet, until they are told', function (): void {
    $w = H::ready();
    expect(railRow($w))->not->toHaveKey('not_told_yet');
    $marker = AssignmentCandidateMarker::query()->firstOrNew(['assignment_id' => $w['assignment']->id]);
    $marker->forceFill(['agency_id' => $w['agency']->id, 'creator_id' => $w['assignment']->creator_id, 'hidden' => true, 'revealed_at' => null])->save();
    expect(railRow($w)['not_told_yet'])->toBeTrue()->and(cardRow($w)['not_told_yet'])->toBeTrue();
    $marker->forceFill(['revealed_at' => now(), 'reveal_reason' => 'brief_sent'])->save();
    expect(railRow($w))->not->toHaveKey('not_told_yet');
});

it('the Scripts step never carries why a creator declined, not even for an admin', function (): void {
    $w = H::ready();
    H::as($w['admin'])->postJson(H::url($w, $w['slot']), [])->assertCreated();
    H::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'Family trip that week.'])->assertOk();
    expect(railRow($w)['handoff']['state'])->toBe('declined')->and((string) json_encode(railRow($w)))->not->toContain('Family trip')
        ->and((string) json_encode(cardRow($w)))->toContain('Family trip');   // control: the card shows it to an admin
});

it('the board card says sent, then acknowledged, with the three dates of the brief', function (): void {
    $w = H::ready();
    expect(boardCard($w))->not->toHaveKey('brief');
    H::as($w['admin'])->postJson(H::url($w, $w['slot']), [])->assertCreated();
    $dates = cardRow($w)['handoff']['dates'];
    expect(boardCard($w)['brief'])->toBe(['state' => 'sent'] + $dates);
    H::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/acknowledge")->assertSuccessful();
    expect(boardCard($w)['brief'])->toBe(['state' => 'acknowledged'] + $dates);

    expect(boardCard($w, HandoffEnabled::NAME))->not->toHaveKey('brief');
});

it('after the footage is approved the card and the script say where the editing is: waiting for release, the pool, then the editor by name', function (): void {
    $w = F::held();
    $w['editor']->forceFill(['name' => 'Yorick Vane'])->save();
    $job = F::job($w);
    $one = static fn (string $state, ?string $editor): array => [['job' => $job->ulid, 'script' => $w['script']->ulid, 'script_number' => $w['script']->number, 'state' => $state, 'editor' => $editor]];
    expect(cardRow($w)['handoff']['editing'])->toBe($one('held', null))->and(railRow($w)['handoff']['editing'])->toBe($one('held', null));

    F::as($w['admin'])->postJson(F::jobUrl($w, $job, '/release'), ['revision' => 0])->assertOk();
    expect(cardRow($w)['handoff']['editing'])->toBe($one('pool', null))->and(railRow($w)['handoff']['editing'])->toBe($one('pool', null));

    F::claim($w, $job)->assertOk();
    expect(cardRow($w)['handoff']['editing'])->toBe($one('with_editor', 'Yorick Vane'))->and(railRow($w)['handoff']['editing'])->toBe($one('with_editor', 'Yorick Vane'));

    expect(cardRow($w, EditingEnabled::NAME)['handoff'])->not->toHaveKey('editing')->and(railRow($w, off: EditingEnabled::NAME)['handoff'])->not->toHaveKey('editing');
});
