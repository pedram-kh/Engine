<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Boards\Models\Board;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "n of m scripts approved" on a wave board's card (PL-3.3, ruling 11). Read for the whole board in ONE grouped query, kept in a
 * request attribute (the {@see WaveCreatorMarker} pattern), and asked ONLY on a wave board with all flags on whose campaign has
 * creators in a wave: a normal board makes no extra query and its JSON does not change. Archived scripts count for nothing.
 */
final class WaveScriptProgress
{
    public const ATTRIBUTE = 'strategy.script_progress';

    /** PL-5.1 C8: creator id => the client's current answer on that creator (approved, not_this_one, awaiting); only creators put forward. */
    public const CLIENT_ATTRIBUTE = 'strategy.client_creator_answer';

    public static function remember(Request $request, Board $board): void
    {
        if (! CreatorsScriptsEnabled::active()) {
            return;
        }
        $inWave = WaveCreatorMarker::creatorIdsFor($request);
        if ($inWave === null || $inWave === []) {
            return;
        }

        $rows = DB::table('wave_scripts')
            ->join('waves', 'waves.id', '=', 'wave_scripts.wave_id')
            ->where('waves.agency_id', $board->agency_id)->where('waves.campaign_id', $board->campaign_id)->whereNull('waves.deleted_at')
            ->whereNull('wave_scripts.archived_at')->whereNotNull('wave_scripts.wave_creator_id')
            ->groupBy('wave_scripts.creator_id')
            ->selectRaw('wave_scripts.creator_id as creator_id, count(*) as total, sum(case when wave_scripts.status = ? then 1 else 0 end) as approved', [ScriptStatus::Approved->value])
            ->get();

        $by = [];
        foreach ($rows as $row) {
            $by[(int) $row->creator_id] = ['approved' => (int) $row->approved, 'total' => (int) $row->total];
        }
        $out = [];
        foreach ($inWave as $creatorId) {
            $out[$creatorId] = $by[$creatorId] ?? ['approved' => 0, 'total' => 0];
        }
        $request->attributes->set(self::ATTRIBUTE, $out);
        $request->attributes->set(self::CLIENT_ATTRIBUTE, self::clientAnswers($board, $inWave));
    }

    public static function clientAnswerFor(Request $request, ?int $creatorId): ?string
    {
        $all = $request->attributes->get(self::CLIENT_ATTRIBUTE);

        return is_array($all) && $creatorId !== null ? ($all[$creatorId] ?? null) : null;
    }

    /**
     * @return array{approved: int, total: int}|null null when it is not asked (the key is then not emitted) or the creator is not in the wave
     */
    public static function forCreator(Request $request, ?int $creatorId): ?array
    {
        $all = $request->attributes->get(self::ATTRIBUTE);

        return is_array($all) && $creatorId !== null ? ($all[$creatorId] ?? null) : null;
    }

    /**
     * @param  list<int>  $inWave
     * @return array<int, string>
     */
    private static function clientAnswers(Board $board, array $inWave): array
    {
        $rows = DB::table('wave_client_creators')
            ->join('waves', 'waves.id', '=', 'wave_client_creators.wave_id')
            ->where('waves.agency_id', $board->agency_id)->where('waves.campaign_id', $board->campaign_id)->whereNull('waves.deleted_at')
            ->whereIn('wave_client_creators.creator_id', $inWave)
            ->selectRaw("wave_client_creators.creator_id as creator_id, (select a.status from wave_client_answers a where a.subject_kind = 'creator' and a.wave_creator_id = wave_client_creators.wave_creator_id order by a.id desc limit 1) as latest")
            ->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->creator_id] = match ($row->latest) {
                'approved' => 'approved',
                'changes_requested' => 'not_this_one',
                default => 'awaiting',
            };
        }

        return $out;
    }
}
