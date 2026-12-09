<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Strategy\Handoff\HandoffBriefMarker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.3 walk, ruling C5 — the "Ads: …" chip on a wave board's card. ONE grouped read per campaign per request (memoised on the
 * request), only for a campaign a wave board opted in (`HandoffBriefMarker::watch`) and only with the editing flag on, so a normal
 * board and a board with the flag off read nothing and their JSON does not change.
 *
 * Per card (the creator's assignment), across the creator's jobs in the campaign that were sent for review:
 *  - any job with changes requested → `changes_requested`;
 *  - every ad approved → `approved`;
 *  - some ads approved → `partly` with the counts ("Ads: 2 of 3 approved");
 *  - otherwise → `in_review`.
 * A creator with no job, or whose jobs were not yet sent for review, has no line (none of the four labels fits a job being edited).
 */
final class EditingBoardMarker
{
    private const string MEMO = 'editing.board.ads_by_assignment';

    private const array REVIEWED = [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED, EditingJob::APPROVED];

    /**
     * @return array{state: string, approved: int, total: int}|null
     */
    public static function ads(Request $request, int $campaignId, ?int $assignmentId): ?array
    {
        if ($assignmentId === null || ! HandoffBriefMarker::watching($request, $campaignId) || ! EditingEnabled::active()) {
            return null;
        }
        /** @var array<int, array<int, array{state: string, approved: int, total: int}>> $memo */
        $memo = $request->attributes->get(self::MEMO, []);
        if (! isset($memo[$campaignId])) {
            $memo[$campaignId] = self::read($campaignId);
            $request->attributes->set(self::MEMO, $memo);
        }

        return $memo[$campaignId][$assignmentId] ?? null;
    }

    /**
     * @return array<int, array{state: string, approved: int, total: int}>
     */
    private static function read(int $campaignId): array
    {
        $rows = DB::table('editing_jobs')
            ->join('handoff_briefs', 'handoff_briefs.id', '=', 'editing_jobs.brief_id')
            ->join('waves', 'waves.id', '=', 'editing_jobs.wave_id')
            ->leftJoin('editing_ads', static function ($join): void {
                $join->on('editing_ads.job_id', '=', 'editing_jobs.id')->where('editing_ads.state', '<>', EditingAd::RETIRED);
            })
            ->where('waves.campaign_id', $campaignId)
            ->whereIn('editing_jobs.state', self::REVIEWED)
            ->groupBy('handoff_briefs.assignment_id', 'editing_jobs.id', 'editing_jobs.state')
            ->selectRaw('handoff_briefs.assignment_id as assignment_id, editing_jobs.state as job_state, count(editing_ads.id) as total, '
                ."sum(case when editing_ads.state = '".EditingAd::APPROVED."' then 1 else 0 end) as approved")
            ->get();

        /** @var array<int, array{changes: bool, approved: int, total: int}> $by */
        $by = [];
        foreach ($rows as $row) {
            $a = (int) $row->assignment_id;
            $by[$a] ??= ['changes' => false, 'approved' => 0, 'total' => 0];
            $by[$a]['changes'] = $by[$a]['changes'] || $row->job_state === EditingJob::CHANGES_REQUESTED;
            $by[$a]['approved'] += (int) $row->approved;
            $by[$a]['total'] += (int) $row->total;
        }

        $out = [];
        foreach ($by as $assignmentId => $s) {
            $state = match (true) {
                $s['changes'] => 'changes_requested',
                $s['total'] > 0 && $s['approved'] === $s['total'] => 'approved',
                $s['approved'] > 0 => 'partly',
                default => 'in_review',
            };
            $out[$assignmentId] = ['state' => $state, 'approved' => $s['approved'], 'total' => $s['total']];
        }

        return $out;
    }
}
