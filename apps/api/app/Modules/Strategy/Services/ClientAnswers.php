<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Strategy\Models\WaveConceptDecision;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Strategy\Models\WaveScriptDecision;
use Illuminate\Database\Eloquent\Collection;

/**
 * PL-5.1 (S2, ruling 17): the ONE reader of what the client decided. Every file that read a decision table before now calls here
 * (an architecture test pins that nothing else names the three decision models). The three decision tables are read in place;
 * from S3 the answers table is read through the same methods, and a row of it comes back shaped like a legacy decision row
 * (status, client name, note, comment, recorded at, recorded by, source) so no caller changes.
 *
 * The methods return the newest decision of a subject, or the history (newest first unless the caller asked for oldest first).
 */
final class ClientAnswers
{
    // ---- concepts ----

    /**
     * The newest decision of each concept, keyed by concept id.
     *
     * @param  list<int>  $conceptIds
     * @return array<int, WaveConceptDecision>
     */
    public static function conceptLatest(array $conceptIds): array
    {
        if ($conceptIds === []) {
            return [];
        }

        return WaveConceptDecision::query()
            ->whereIn('id', static fn ($q) => $q->from('wave_concept_decisions')->selectRaw('max(id)')->whereIn('concept_id', $conceptIds)->groupBy('concept_id'))
            ->with('recordedBy:id,ulid,name')
            ->get()
            ->keyBy('concept_id')
            ->all();
    }

    public static function conceptNewest(int $conceptId): ?WaveConceptDecision
    {
        return WaveConceptDecision::query()->where('concept_id', $conceptId)->with('recordedBy:id,ulid,name')->orderByDesc('id')->first();
    }

    /** @return Collection<int, WaveConceptDecision> newest first */
    public static function conceptHistory(int $conceptId): Collection
    {
        return WaveConceptDecision::query()->where('concept_id', $conceptId)->with('recordedBy:id,ulid,name')->orderByDesc('id')->get();
    }

    /** Hard-delete every decision of a concept (the concept itself is being deleted). */
    public static function conceptPurge(int $conceptId): int
    {
        return WaveConceptDecision::query()->where('concept_id', $conceptId)->delete();
    }

    // ---- creators ----

    public static function creatorNewest(int $slotId): ?WaveCreatorDecision
    {
        return WaveCreatorDecision::query()->where('wave_creator_id', $slotId)->orderByDesc('id')->first();
    }

    /** @return Collection<int, WaveCreatorDecision> newest first */
    public static function creatorHistory(int $slotId): Collection
    {
        return WaveCreatorDecision::query()->where('wave_creator_id', $slotId)->with('recordedBy:id,name')->orderByDesc('id')->get();
    }

    /**
     * Every decision of the wave, newest first, grouped by slot id.
     *
     * @return Collection<int, Collection<int, WaveCreatorDecision>>
     */
    public static function creatorHistoryByWave(int $waveId): Collection
    {
        return WaveCreatorDecision::query()->where('wave_id', $waveId)->with('recordedBy:id,name')->orderByDesc('id')->get()->groupBy('wave_creator_id');
    }

    /**
     * Whether the newest decision of each slot of the wave is "approved", keyed by slot id.
     *
     * @return array<int, bool>
     */
    public static function creatorApprovedByWave(int $waveId): array
    {
        $approved = [];
        foreach (WaveCreatorDecision::query()->where('wave_id', $waveId)->orderBy('id')->get(['wave_creator_id', 'status']) as $d) {
            $approved[(int) $d->wave_creator_id] = $d->status->value === 'approved';
        }

        return $approved;
    }

    public static function creatorPurge(int $slotId): int
    {
        return WaveCreatorDecision::query()->where('wave_creator_id', $slotId)->delete();
    }

    // ---- scripts ----

    public static function scriptNewestOfVersion(int $versionId): ?WaveScriptDecision
    {
        return WaveScriptDecision::query()->where('version_id', $versionId)->orderByDesc('id')->first();
    }

    /** @return Collection<int, WaveScriptDecision> oldest first */
    public static function scriptDecisionsOfVersion(int $versionId): Collection
    {
        return WaveScriptDecision::query()->where('version_id', $versionId)->orderBy('id')->get();
    }

    /** @return Collection<int, WaveScriptDecision> oldest first */
    public static function scriptDecisionsOfScript(int $scriptId): Collection
    {
        return WaveScriptDecision::query()->where('script_id', $scriptId)->orderBy('id')->get();
    }

    /**
     * The version id of the newest approved decision of each script given.
     *
     * @param  list<int>  $scriptIds
     * @return array<int, int> script id => version id
     */
    public static function scriptApprovedVersionIds(array $scriptIds): array
    {
        if ($scriptIds === []) {
            return [];
        }
        $out = [];
        foreach (WaveScriptDecision::query()->whereIn('script_id', $scriptIds)->where('status', 'approved')->orderBy('id')->get(['script_id', 'version_id']) as $d) {
            $out[(int) $d->script_id] = (int) $d->version_id;
        }

        return $out;
    }

    public static function scriptPurge(int $scriptId): int
    {
        return WaveScriptDecision::query()->where('script_id', $scriptId)->delete();
    }
}
