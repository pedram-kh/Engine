<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Creators\Enums\BlockType;
use App\Modules\Creators\Enums\Kind;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Strategy\Handoff\CampaignWorkEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk B8 (2026-12-21): upload by 30 December, the creator's calendar blocked to 31 December. The rows keep their form (00:00:00 to
 * 23:59:59 UTC); the two calendars are served the plain days and the same days placed in the creator's own time zone.
 */

/** @return array<string, mixed> a ready world whose creator lives in `$zone` and holds an entry stored the way every row is */
function b8World(string $zone, string $first, string $last, Kind $kind = Kind::CampaignWork): array
{
    $w = F::ready();
    $w['creator']->user->forceFill(['timezone' => $zone])->save();
    CreatorAvailabilityBlock::query()->create([
        'creator_id' => $w['creator']->id, 'starts_at' => $first.' 00:00:00', 'ends_at' => $last.' 23:59:59', 'is_all_day' => true,
        'kind' => $kind, 'block_type' => BlockType::Soft, 'reason' => null, 'assignment_id' => $kind === Kind::CampaignWork ? $w['assignment']->id : null,
    ]);

    return $w;
}

/** @return array{0: array<string, mixed>, 1: array<string, mixed>} the entry as the creator and as the agency read it */
function b8Read(array $w, string $from, string $to): array
{
    $query = "?from={$from}&to={$to}";
    AgencyCreatorRelation::query()->withoutGlobalScopes()->where('creator_id', $w['creator']->id)->where('agency_id', $w['agency']->id)->exists()
        || AgencyCreatorRelation::factory()->createOne(['agency_id' => $w['agency']->id, 'creator_id' => $w['creator']->id]);
    $own = F::as($w['creator']->user->refresh())->getJson('/api/v1/creators/me/availability'.$query)->assertOk()->json('data');
    $agency = F::as($w['admin'])->getJson("/api/v1/agencies/{$w['agency']->ulid}/creators/{$w['creator']->ulid}/availability".$query)->assertOk()->json('data');
    expect($own)->toHaveCount(1)->and($agency)->toHaveCount(1);

    return [$own[0]['attributes'], $agency[0]['attributes']];
}

it('the last day is the upload-by day in the creator\'s own zone, for both readers', function (string $zone, string $first, string $last, string $startsAt, string $endsAt): void {
    $w = b8World($zone, $first, $last);

    foreach (b8Read($w, $first, CarbonImmutable::parse($last)->addDays(5)->toDateString()) as $entry) {
        expect($entry['first_day'])->toBe($first)->and($entry['last_day'])->toBe($last)
            ->and(CarbonImmutable::parse($entry['starts_at'])->utc()->toDateTimeString())->toBe($startsAt)
            ->and(CarbonImmutable::parse($entry['ends_at'])->utc()->toDateTimeString())->toBe($endsAt)
            ->and(CarbonImmutable::parse($entry['ends_at'])->setTimezone($zone)->toDateString())->toBe($last);
    }
})->with([
    'Madrid, winter (the walk)' => ['Europe/Madrid', '2026-12-20', '2026-12-30', '2026-12-19 23:00:00', '2026-12-30 22:59:59'],
    'Madrid, summer' => ['Europe/Madrid', '2027-07-01', '2027-07-10', '2027-06-30 22:00:00', '2027-07-10 21:59:59'],
    'Madrid, over the clock change' => ['Europe/Madrid', '2027-03-25', '2027-03-30', '2027-03-24 23:00:00', '2027-03-30 21:59:59'],
    'London, winter' => ['Europe/London', '2026-12-20', '2026-12-30', '2026-12-20 00:00:00', '2026-12-30 23:59:59'],
    'New York, west of UTC' => ['America/New_York', '2026-12-20', '2026-12-30', '2026-12-20 05:00:00', '2026-12-31 04:59:59'],
    'no zone stored (UTC)' => ['UTC', '2026-12-20', '2026-12-30', '2026-12-20 00:00:00', '2026-12-30 23:59:59'],
]);

it('a moved upload-by date moves the last day, and the stored row keeps its form', function (): void {
    $w = b8World('Europe/Madrid', '2026-12-20', '2026-12-30');
    CampaignWorkEntry::moveEnd($w['assignment']->id, CarbonImmutable::parse('2027-01-04'));

    [$own, $agency] = b8Read($w, '2026-12-20', '2027-01-10');
    expect($own['last_day'])->toBe('2027-01-04')->and($agency['last_day'])->toBe('2027-01-04')
        ->and(CreatorAvailabilityBlock::query()->firstOrFail()->ends_at->toDateTimeString())->toBe('2027-01-04 23:59:59');
});

it('the creator\'s own entry is served exactly as she wrote it, with no day fields', function (): void {
    $w = b8World('Europe/Madrid', '2026-12-20', '2026-12-30', Kind::Vacation);

    foreach (b8Read($w, '2026-12-20', '2027-01-10') as $entry) {
        expect($entry)->not->toHaveKey('first_day')->and($entry)->not->toHaveKey('last_day')
            ->and(CarbonImmutable::parse($entry['ends_at'])->utc()->toDateTimeString())->toBe('2026-12-30 23:59:59');
    }
});
