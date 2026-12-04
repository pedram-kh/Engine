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
