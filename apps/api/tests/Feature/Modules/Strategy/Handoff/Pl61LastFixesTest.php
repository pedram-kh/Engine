<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Http\Resources\CampaignAssignmentResource;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 last fixes. A1: the wave picker does not make a slot for a creator whose assignment ended declined or not selected.
 */

function lf61World(): array
{
    Mail::fake();
    $w = F::world();
    Pl61Fixtures::allFlags();

    return $w;
}

function lf61As($user)
{
    Pl61Fixtures::allFlags();

    return Pl61Current::test()->actingAs($user);
}

/** @return array{open: Creator, declined: Creator, notSelected: Creator} */
function lf61Creators(array $w): array
{
    $open = F::applicant($w['campaign']);
    $declined = F::invitee($w['campaign'], AssignmentStatus::Declined);
    $notSelected = F::invitee($w['campaign'], AssignmentStatus::Cancelled);
    CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $notSelected->id)->update(['cancelled_reason' => 'not_selected']);

    return ['open' => $open, 'declined' => $declined, 'notSelected' => $notSelected];
}

it('A1: the picker marks a declined and a not-selected creator "invite again first", and nobody else', function (): void {
    $w = lf61World();
    $c = lf61Creators($w);

    $rows = array_column(lf61As($w['admin'])->getJson(F::url($w, 'candidates')."?market={$w['mk']['SK']}")->assertOk()->json('data'), null, 'id');

    expect($rows[$c['declined']->ulid]['invite_again_first'] ?? null)->toBeTrue()
        ->and($rows[$c['notSelected']->ulid]['invite_again_first'] ?? null)->toBeTrue()
        ->and($rows[$c['open']->ulid])->not->toHaveKey('invite_again_first');
});

it('A1: the server refuses to add or to swap in such a creator, with a plain code, and writes nothing', function (): void {
    $w = lf61World();
    $c = lf61Creators($w);
    $before = DB::table('wave_creators')->count();

    foreach (['declined', 'notSelected'] as $which) {
        lf61As($w['admin'])->postJson(F::url($w), ['market' => $w['mk']['SK'], 'creators' => [$c[$which]->ulid]])
            ->assertUnprocessable()->assertJsonPath('errors.0.code', 'wave_creator.invite_again_first');
    }
    $slot = F::slot($w, F::applicant($w['campaign']));
    lf61As($w['admin'])->postJson(F::url($w, "{$slot->ulid}/replace"), ['creator' => $c['declined']->ulid])
        ->assertUnprocessable()->assertJsonPath('errors.0.code', 'wave_creator.invite_again_first');

    expect(DB::table('wave_creators')->count())->toBe($before + 1);
    // An ordinary creator is still added.
    lf61As($w['admin'])->postJson(F::url($w), ['market' => $w['mk']['SK'], 'creators' => [$c['open']->ulid]])->assertCreated();
});

it('A1: with the hand-off flag off the picker is as it was (no key, the add goes through)', function (): void {
    $w = lf61World();
    $c = lf61Creators($w);

    Pl61Fixtures::allFlags();
    Feature::deactivate(HandoffEnabled::NAME);
    $rows = Pl61Current::test()->actingAs($w['admin'])->getJson(F::url($w, 'candidates')."?market={$w['mk']['SK']}")->assertOk()->json('data');
    expect(json_encode($rows))->not->toContain('invite_again_first');

    Pl61Fixtures::allFlags();
    Feature::deactivate(HandoffEnabled::NAME);
    Pl61Current::test()->actingAs($w['admin'])->postJson(F::url($w), ['market' => $w['mk']['SK'], 'creators' => [$c['declined']->ulid]])->assertCreated();
});

it('A2: the agency assignment payload says "not_selected" for a not-selected creator only', function (): void {
    $w = lf61World();
    $c = lf61Creators($w);

    $of = fn ($creator) => (new CampaignAssignmentResource(
        CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $creator->id)->firstOrFail(),
    ))->resolve(request())['attributes'];

    expect($of($c['notSelected'])['not_selected'] ?? null)->toBeTrue()
        ->and($of($c['declined']))->not->toHaveKey('not_selected');
});
