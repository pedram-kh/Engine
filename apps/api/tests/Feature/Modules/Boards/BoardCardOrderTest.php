<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Boards\Models\Board;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Services\BoardService;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Pl61Current;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Tech-debt 122 (ruling of 2026-12-20): a column's cards come in ONE fixed order: by the time the card entered the column, then by id.
 * The "equal first keys" test is the one that needs PostgreSQL: SQLite answers in row order whatever the query says.
 */

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00'));
});

/** @return array{0: Agency, 1: User, 2: Campaign} */
function orderWorld(bool $wave = false): array
{
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $factory = Campaign::factory();

    return [$agency, $admin, ($wave ? $factory->forWave() : $factory)->createOne(['agency_id' => $agency->id])];
}

/** @return list<int> the ids of the cards just made, in the order they were made */
function orderBoard(Campaign $campaign, int $cards): array
{
    CampaignAssignment::factory()->count($cards)->create(['campaign_id' => $campaign->id]);
    app(BoardService::class)->forCampaign($campaign);

    return array_values(array_map(intval(...), BoardCard::query()->withoutGlobalScopes()->orderBy('id')->pluck('id')->all()));
}

/** @return array<string, list<int>> the answered cards' ids under their column's name */
function answeredOrder(User $admin, Agency $agency, Campaign $campaign): array
{
    $data = Pl61Current::test()->actingAs($admin)->getJson("/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/board")->assertOk()->json('data');
    $names = array_column(array_map(static fn (array $c): array => ['id' => $c['id'], 'name' => $c['attributes']['name']], $data['columns']), 'name', 'id');
    $ids = DB::table('board_cards')->pluck('id', 'ulid');
    $out = [];
    foreach ($data['cards'] as $card) {
        $out[$names[$card['relationships']['column']['data']['id']]][] = (int) $ids[$card['id']];
    }

    return $out;
}

function dragTo(User $admin, Agency $agency, Campaign $campaign, int $card, string $column): void
{
    $ulid = BoardCard::query()->withoutGlobalScopes()->findOrFail($card)->ulid;
    $target = Board::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->firstOrFail()->columns()->where('name', $column)->firstOrFail();
    Pl61Current::test()->actingAs($admin)->postJson(
        "/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/board/cards/{$ulid}/move",
        ['target_column_id' => $target->ulid],
    )->assertOk();
}

it('a dragged card stands last in its new column, also after a reload, and comes back last too', function (): void {
    [$agency, $admin, $campaign] = orderWorld();
    [$a, $b, $c] = orderBoard($campaign, 3);
    expect(answeredOrder($admin, $agency, $campaign))->toBe(['Invited' => [$a, $b, $c]]);

    $this->travel(10)->seconds();
    dragTo($admin, $agency, $campaign, $c, 'Paid');
    $this->travel(10)->seconds();
    dragTo($admin, $agency, $campaign, $a, 'Paid');

    // By the time they entered, against their ids.
    expect(answeredOrder($admin, $agency, $campaign))->toEqual(['Invited' => [$b], 'Paid' => [$c, $a]]);

    // Out and in again: the LAST time it entered counts, not the first (the first would put it before the other).
    $this->travel(10)->seconds();
    dragTo($admin, $agency, $campaign, $c, 'Invited');
    expect(answeredOrder($admin, $agency, $campaign))->toEqual(['Invited' => [$b, $c], 'Paid' => [$a]]);
    $this->travel(10)->seconds();
    dragTo($admin, $agency, $campaign, $c, 'Paid');
    expect(answeredOrder($admin, $agency, $campaign))->toEqual(['Invited' => [$b], 'Paid' => [$a, $c]]);
});

it('cards dropped within one second stand in the order they were dropped', function (): void {
    [$agency, $admin, $campaign] = orderWorld();
    [$a, $b, $c] = orderBoard($campaign, 3);
    $this->travel(10)->seconds();

    dragTo($admin, $agency, $campaign, $c, 'Paid');
    dragTo($admin, $agency, $campaign, $a, 'Paid');
    dragTo($admin, $agency, $campaign, $b, 'Paid');

    expect(DB::table('board_card_movements')->distinct()->pluck('created_at'))->toHaveCount(1)
        ->and(answeredOrder($admin, $agency, $campaign))->toBe(['Paid' => [$c, $a, $b]]);
});

it('a card made in the column later stands after one that moved there earlier', function (): void {
    [$agency, $admin, $campaign] = orderWorld();
    [$a, $b] = orderBoard($campaign, 2);
    $this->travel(10)->seconds();
    dragTo($admin, $agency, $campaign, $a, 'Paid');
    $this->travel(10)->seconds();
    dragTo($admin, $agency, $campaign, $a, 'Invited');
    $this->travel(10)->seconds();
    $late = orderBoard($campaign, 1)[2];

    expect(answeredOrder($admin, $agency, $campaign))->toBe(['Invited' => [$b, $a, $late]]);
});

it('cards that entered at the same time keep one order, the same twice, whatever the table looks like', function (bool $wave): void {
    [$agency, $admin, $campaign] = orderWorld($wave);
    $ids = orderBoard($campaign, 6);
    expect(BoardCard::query()->withoutGlobalScopes()->distinct()->count('created_at'))->toBe(1);

    // What a move does to the table: a changed column_id writes the row AND its index entry anew, at the end. So PostgreSQL's own
    // order now starts with another card, while every card stands where it stood and entered when it entered.
    $column = (int) BoardCard::query()->withoutGlobalScopes()->findOrFail($ids[0])->column_id;
    $other = (int) DB::table('board_columns')->where('id', '!=', $column)->min('id');
    foreach ([$ids[0], $ids[3], $ids[1]] as $id) {
        DB::table('board_cards')->where('id', $id)->update(['column_id' => $other]);
        DB::table('board_cards')->where('id', $id)->update(['column_id' => $column]);
    }

    $first = answeredOrder($admin, $agency, $campaign);
    expect($first)->toHaveCount(1)
        ->and(array_values($first)[0])->toBe($ids)
        ->and(answeredOrder($admin, $agency, $campaign))->toBe($first);
})->with(['a normal campaign' => false, 'a campaign for a wave' => true]);

it('after a board reset (no movement rows) the cards stand in the order they were made', function (): void {
    [$agency, $admin, $campaign] = orderWorld();
    [$a, $b, $c] = orderBoard($campaign, 3);
    $this->travel(10)->seconds();
    dragTo($admin, $agency, $campaign, $a, 'Paid');

    $answer = $this->actingAs($admin)->postJson("/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}/board/reset-to-defaults")->assertOk();
    $ulids = BoardCard::query()->withoutGlobalScopes()->orderBy('id')->pluck('ulid')->all();

    expect(array_column($answer->json('data.cards'), 'id'))->toBe($ulids)
        ->and(answeredOrder($admin, $agency, $campaign))->toBe(['Invited' => [$a, $b, $c]]);
});
