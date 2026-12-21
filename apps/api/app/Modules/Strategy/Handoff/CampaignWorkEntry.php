<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Creators\Enums\BlockType;
use App\Modules\Creators\Enums\Kind;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.2 Q2: the calendar entry a SENT brief puts on the creator's calendar: from the send day to the upload-by date, all day, marked as
 * work on this campaign. It INFORMS and never PREVENTS: kind `campaign_work`, always a SOFT block. What today's blocked dates enforce
 * (read before this was built): the agency roster availability filter, the invite warning and the accept warning, and every one of them
 * looks at HARD blocks only (`BlockType::Hard`). Discovery's own filter, the job board and the creator's apply do not read availability at
 * all. So a soft entry changes none of them; `Pl62CalendarEntryTest` proves it for discovery, apply, invite, accept and send.
 *
 * WHICH DAYS IT COVERS (staging walk B8, 2026-12-21). The row holds the first and the last day as UTC instants (00:00:00 to 23:59:59), so
 * east of London the last instant falls on the next local day. The rows are not rewritten: {@see self::span()} reads the two plain days
 * back and places them in the creator's own time zone, for every entry, new, moved or old. A calendar shows the span, never the raw instants.
 *
 * Another agency reads it through the agency availability view, which serves the dates, `kind` and `block_type` and never the
 * assignment, the campaign or the brand. It is deleted EXPLICITLY on decline and on "not selected" (nothing else deletes it).
 */
final class CampaignWorkEntry
{
    public static function place(int $creatorId, int $assignmentId, CarbonInterface $sendDay, CarbonInterface $uploadBy): CreatorAvailabilityBlock
    {
        return CreatorAvailabilityBlock::query()->create([
            'creator_id' => $creatorId,
            'starts_at' => $sendDay->copy()->startOfDay(),
            'ends_at' => $uploadBy->copy()->endOfDay(),
            'is_all_day' => true,
            'kind' => Kind::CampaignWork,
            'block_type' => BlockType::Soft,
            'reason' => null,
            'assignment_id' => $assignmentId,
        ]);
    }

    public static function moveEnd(int $assignmentId, CarbonInterface $uploadBy): void
    {
        CreatorAvailabilityBlock::query()->where('assignment_id', $assignmentId)->where('kind', Kind::CampaignWork->value)
            ->update(['ends_at' => $uploadBy->copy()->endOfDay()]);
    }

    /**
     * The days of an entry, as the two calendars show them: the plain first and last day, and the same days as instants in the creator's zone.
     *
     * @return array{first_day: string, last_day: string, starts_at: string, ends_at: string}
     */
    public static function span(CreatorAvailabilityBlock $block): array
    {
        $first = CarbonImmutable::instance($block->starts_at)->utc()->toDateString();
        $last = CarbonImmutable::instance($block->ends_at)->utc()->toDateString();
        $zone = $block->creator === null ? 'UTC' : HandoffClock::zoneOf($block->creator);

        return [
            'first_day' => $first,
            'last_day' => $last,
            'starts_at' => CarbonImmutable::parse($first, $zone)->startOfDay()->utc()->toIso8601String(),
            'ends_at' => CarbonImmutable::parse($last, $zone)->endOfDay()->utc()->toIso8601String(),
        ];
    }

    public static function remove(int $assignmentId): int
    {
        return CreatorAvailabilityBlock::query()->where('assignment_id', $assignmentId)->where('kind', Kind::CampaignWork->value)->delete();
    }

    /**
     * PL-6.2 F2: what the AGENCY is told, as information: the dates a creator is already working on ANOTHER campaign (an entry of any
     * other campaign than this one), from today on. Dates only, no name: the agency view never reads the campaign. It never blocks and
     * the caller filters it by the dates of the brief. One query for any number of creators.
     *
     * @param  list<int>  $creatorIds
     * @return array<int, list<array{from: string, to: string}>> keyed by creator id; a creator with none has no key
     */
    public static function othersByCreator(array $creatorIds, int $campaignId, ?CarbonInterface $today = null): array
    {
        if ($creatorIds === []) {
            return [];
        }
        $from = ($today ?? CarbonImmutable::today())->copy()->startOfDay();
        $out = [];
        $rows = DB::table('creator_availability_blocks as b')
            ->join('campaign_assignments as a', 'a.id', '=', 'b.assignment_id')
            ->where('b.kind', Kind::CampaignWork->value)
            ->whereIn('b.creator_id', $creatorIds)
            ->where('a.campaign_id', '!=', $campaignId)
            ->where('b.ends_at', '>=', $from)
            ->orderBy('b.starts_at')
            ->get(['b.creator_id', 'b.starts_at', 'b.ends_at']);
        foreach ($rows as $row) {
            $out[(int) $row->creator_id][] = [
                'from' => CarbonImmutable::parse($row->starts_at)->toDateString(),
                'to' => CarbonImmutable::parse($row->ends_at)->toDateString(),
            ];
        }

        return $out;
    }
}
