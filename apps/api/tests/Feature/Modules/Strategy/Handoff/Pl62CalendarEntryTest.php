<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Creators\Enums\BlockType;
use App\Modules\Creators\Enums\Kind;
use App\Modules\Creators\Models\Creator;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 Q2: the calendar entry of a sent brief INFORMS and never PREVENTS. What today's blocked dates enforce (read, not assumed):
 * the roster availability filter, the invite warning and the accept-application warning, each looking at HARD blocks only. The entry
 * is a SOFT block of its own kind, so it changes none of them. One test for each of: discovery, apply, invite, accept, send. Each runs
 * the same call with and without the entry and says the result is the same, and each has a CONTROL with a hard block that does
 * change it (so the test can fail). Plant in the break-reverts: make the entry hard, and these go red.
 */

function workEntry(Creator $creator, BlockType $type = BlockType::Soft, Kind $kind = Kind::CampaignWork): CreatorAvailabilityBlock
{
    return CreatorAvailabilityBlock::query()->create([
        'creator_id' => $creator->id, 'starts_at' => CarbonImmutable::today()->subDays(30)->startOfDay(), 'ends_at' => CarbonImmutable::today()->addDays(400)->endOfDay(),
        'is_all_day' => true, 'kind' => $kind, 'block_type' => $type, 'reason' => null,
    ]);
}

it('discovery and the roster filter: a creator with the entry is listed exactly as before; the same window with a HARD block excludes her (control)', function (): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $one = Pl61Fixtures::creatorOnly($w, 'Maria');
    $base = "/api/v1/agencies/{$w['agency']->ulid}/creators";
    $window = '?available_from='.CarbonImmutable::today()->addDays(10)->toDateString().'&available_to='.CarbonImmutable::today()->addDays(20)->toDateString();
    $ids = fn (string $url): array => array_map(
        static fn (array $row): string => (string) ($row['attributes']['creator_id'] ?? $row['id']),
        Pl61Current::test()->actingAs($w['admin'])->getJson($url)->assertOk()->json('data'),
    );

    $before = ['roster' => $ids($base.$window), 'discover' => $ids($base.'/discover')];
    $entry = workEntry($one['creator']);
    Pl61Fixtures::allFlags();
    $after = ['roster' => $ids($base.$window), 'discover' => $ids($base.'/discover')];

    expect($after)->toBe($before)->and($after['roster'])->toContain($one['creator']->ulid);

    $entry->update(['block_type' => BlockType::Hard]);
    Pl61Fixtures::allFlags();
    expect($ids($base.$window))->not->toContain($one['creator']->ulid);
});

it('apply: a creator with the entry applies to a listed job exactly as before', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $one = Pl61Fixtures::creatorOnly($w, 'Maria');
    workEntry($one['creator']);
    Pl61Fixtures::allFlags();

    $jobs = Pl61Current::test()->actingAs($one['user'])->getJson('/api/v1/creators/me/jobs')->assertOk()->json('data');
    expect(array_column($jobs, 'id'))->toContain($w['campaign']->ulid);

    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($one['user'])->postJson("/api/v1/creators/me/jobs/{$w['campaign']->ulid}/apply", [])->assertSuccessful();
});

it('invite: with the entry the invitation is created without an availability warning; with a HARD block over the same dates it warns (control)', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world(false);
    $one = Pl61Fixtures::creatorOnly($w, 'Maria');
    $hard = Pl61Fixtures::creatorOnly($w, 'Petra');
    $window = ['starts_at' => CarbonImmutable::today()->addDays(10), 'ends_at' => CarbonImmutable::today()->addDays(20)];
    $w['campaign']->forceFill(['posting_window_starts_at' => $window['starts_at'], 'posting_window_ends_at' => $window['ends_at']])->save();
    workEntry($one['creator']);
    workEntry($hard['creator'], BlockType::Hard, Kind::Vacation);
    $invite = function (Creator $creator) use ($w) {
        Pl61Fixtures::allFlags();

        return Pl61Current::test()->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", [
            'creator_id' => $creator->ulid, 'agreed_fee_minor_units' => 100_00, 'agreed_fee_currency' => 'EUR', 'fee_per' => 'video',
        ]);
    };

    $invite($hard['creator'])->assertStatus(409)->assertJsonPath('meta.code', 'assignment.availability_conflict');
    $invite($one['creator'])->assertCreated();
});

it('accept an application: with the entry it is accepted without an availability warning; with a HARD block it warns (control)', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world(false);
    $a = Pl61Fixtures::applicant($w, 'Maria');
    $b = Pl61Fixtures::applicant($w, 'Petra');
    $window = ['starts_at' => CarbonImmutable::today()->addDays(10), 'ends_at' => CarbonImmutable::today()->addDays(20)];
    $w['campaign']->forceFill(['posting_window_starts_at' => $window['starts_at'], 'posting_window_ends_at' => $window['ends_at']])->save();
    workEntry($a['creator']);
    workEntry($b['creator'], BlockType::Hard, Kind::Vacation);
    $accept = function (array $x) use ($w) {
        Pl61Fixtures::allFlags();

        return Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $x['application']), ['agreed_fee_minor_units' => 100_00, 'agreed_fee_currency' => 'EUR', 'fee_per' => 'video']);
    };

    $accept($b)->assertStatus(409)->assertJsonPath('meta.code', 'assignment.availability_conflict');
    $accept($a)->assertCreated();
});

it('send: another brief goes out to a creator who already has the entry (no warning, no refusal); a HARD block over the filming days warns (control)', function (): void {
    $w = F::ready();
    $entry = workEntry($w['creator']);

    $preview = F::as($w['admin'])->getJson(F::url($w, $w['slot'], '/preview'))->json('data');
    expect($preview['warnings'])->toBe([])->and($preview['blocked'])->toBeNull();

    $entry->update(['block_type' => BlockType::Hard, 'kind' => Kind::Vacation]);
    expect(array_column(F::as($w['admin'])->getJson(F::url($w, $w['slot'], '/preview'))->json('data.warnings'), 'code'))->toBe(['blocked_dates']);

    $entry->update(['block_type' => BlockType::Soft, 'kind' => Kind::CampaignWork]);
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
});

it('another agency reads dates and kind only: never the brand, the campaign, the assignment, or a reason', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $otherAgency = Agency::factory()->createOne(['name' => 'Rival Studio']);
    $rival = User::factory()->agencyAdmin($otherAgency)->createOne();
    AgencyCreatorRelation::factory()->createOne(['agency_id' => $otherAgency->id, 'creator_id' => $w['creator']->id]);

    F::allFlags();
    $json = Pl61Current::test()->actingAs($rival)->getJson("/api/v1/agencies/{$otherAgency->ulid}/creators/{$w['creator']->ulid}/availability?from=".CarbonImmutable::today()->toDateString().'&to='.CarbonImmutable::today()->addDays(60)->toDateString())->assertOk()->json('data');

    expect($json)->toHaveCount(1)
        ->and($json[0]['attributes']['kind'])->toBe('campaign_work')
        ->and($json[0]['attributes']['block_type'])->toBe('soft')
        ->and(json_encode($json))->not->toContain($w['campaign']->name)->and(json_encode($json))->not->toContain($w['brand']->name)->and(json_encode($json))->not->toContain('reason');
});
