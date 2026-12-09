<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Footage\FootagePresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.2 walk fix F4: "the brief was sent" for the cards and rows that name an assignment (the board card, the campaign's Creators tab):
 * the agency's chip then reads "Confirmed". ONE query per request and campaign, kept in a request attribute, and only with the hand-off
 * flag on; with it off nothing is read and no key is served, so a normal campaign (and a flag-off wave) answers exactly as before.
 * A declined brief does not count: that creator reads "Declined".
 */
final class HandoffBriefMarker
{
    private const ATTRIBUTE = 'strategy.handoff.sent_assignments';

    private const WATCHED = 'strategy.handoff.watched_campaigns';

    private const FOOTAGE = 'strategy.handoff.footage_by_assignment';

    /** A caller that knows the campaign is a wave campaign opts in. Nothing else is ever read, so a normal campaign costs no query (and never reads the flag). */
    public static function watch(Request $request, int $campaignId): void
    {
        /** @var array<int, true> $watched */
        $watched = $request->attributes->get(self::WATCHED, []);
        $watched[$campaignId] = true;
        $request->attributes->set(self::WATCHED, $watched);
    }

    /** PL-7.3 walk C5: whether a caller opted this campaign in (a wave board); other markers reuse the opt-in, never widen it. */
    public static function watching(Request $request, int $campaignId): bool
    {
        /** @var array<int, true> $watched */
        $watched = $request->attributes->get(self::WATCHED, []);

        return isset($watched[$campaignId]);
    }

    public static function sent(Request $request, int $campaignId, ?int $assignmentId): bool
    {
        /** @var array<int, true> $watched */
        $watched = $request->attributes->get(self::WATCHED, []);
        if ($assignmentId === null || ! isset($watched[$campaignId]) || ! HandoffEnabled::active()) {
            return false;
        }
        /** @var array<int, array<int, true>> $memo */
        $memo = $request->attributes->get(self::ATTRIBUTE, []);
        if (! isset($memo[$campaignId])) {
            $ids = DB::table('handoff_briefs')
                ->join('waves', 'waves.id', '=', 'handoff_briefs.wave_id')
                ->where('waves.campaign_id', $campaignId)
                ->whereNull('handoff_briefs.declined_at')
                ->pluck('handoff_briefs.assignment_id');
            $memo[$campaignId] = array_fill_keys(array_map('intval', $ids->all()), true);
            $request->attributes->set(self::ATTRIBUTE, $memo);
        }

        return isset($memo[$campaignId][$assignmentId]);
    }

    /**
     * PL-6.3: the footage line of a card or row ({state, slots, filled, approved, refilm}), for an assignment whose creator has begun
     * the footage. Same rules as {@see self::sent()}: watched campaigns only, flag on only, one pair of queries per request and
     * campaign. Null when nothing was started (a card then carries no key at all).
     *
     * @return array{state: string, slots: int, filled: int, approved: int, refilm: int}|null
     */
    public static function footage(Request $request, int $campaignId, ?int $assignmentId): ?array
    {
        /** @var array<int, true> $watched */
        $watched = $request->attributes->get(self::WATCHED, []);
        if ($assignmentId === null || ! isset($watched[$campaignId]) || ! HandoffEnabled::active()) {
            return null;
        }
        /** @var array<int, array<int, array{state: string, slots: int, filled: int, approved: int, refilm: int}>> $memo */
        $memo = $request->attributes->get(self::FOOTAGE, []);
        if (! isset($memo[$campaignId])) {
            $briefs = DB::table('handoff_briefs')
                ->join('waves', 'waves.id', '=', 'handoff_briefs.wave_id')
                ->where('waves.campaign_id', $campaignId)
                ->whereNull('handoff_briefs.declined_at')
                ->pluck('handoff_briefs.assignment_id', 'handoff_briefs.id');
            $summaries = FootagePresenter::summaries($briefs->keys()->map(static fn ($id): int => (int) $id)->all());
            $byAssignment = [];
            foreach ($summaries as $briefId => $summary) {
                $byAssignment[(int) $briefs[$briefId]] = $summary;
            }
            $memo[$campaignId] = $byAssignment;
            $request->attributes->set(self::FOOTAGE, $memo);
        }

        return $memo[$campaignId][$assignmentId] ?? null;
    }
}
