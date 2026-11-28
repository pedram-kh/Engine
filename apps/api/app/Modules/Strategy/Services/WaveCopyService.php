<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ConceptStatus;
use App\Modules\Strategy\Jobs\CopyWaveImages;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveConceptLink;
use App\Modules\Strategy\Models\WaveConceptUsp;
use App\Modules\Strategy\Models\WaveCopy;
use App\Modules\Strategy\Models\WaveCopyImage;
use App\Modules\Strategy\Models\WaveMarketScriptLanguage;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WavePersonaAngle;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use App\Modules\Waves\Services\WaveRuleViolation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * "Copy from a previous wave", option A (PL-3.3, ruling 2). Phase 1, here, runs inside the transaction that creates the wave:
 *
 *   COPIED  USPs, personas with their angles (synced and manual keep their kind), matrix cells (rationale and message lines), the script
 *           languages of markets matched BY CODE and, when `$concepts` is true, concepts with their USP links and links.
 *   NEVER   creators, scripts, versions, client decisions (a concept arrives Awaiting), notes, "marked complete" marks, tracker rows
 *           (the tracker follows the copied data through rule F1), anything that belongs to a campaign.
 *
 * The copy is INDEPENDENT: every id is remapped, nothing in the new wave points at a row of the old one (`waves.created_from_wave_id`
 * is for reference only). Concept images are NOT copied here: one work row each is written with the identity the new image will
 * have, and {@see CopyWaveImages} copies the objects afterwards with progress and retry. Same agency and same brand only: the caller
 * resolves the source inside that scope.
 */
final class WaveCopyService
{
    public function copy(Wave $new, Agency $agency, Brand $brand, Wave $source, bool $concepts, ?User $actor): void
    {
        if ($source->id === $new->id || $source->agency_id !== $new->agency_id || $source->brand_id !== $new->brand_id) {
            throw WaveRuleViolation::copySourceUnavailable();
        }

        $copy = null;
        $counts = StrategyTrackerSync::transaction($new, $actor, StrategyStepState::live(), function () use ($new, $agency, $brand, $source, $concepts, &$copy): array {
            $locked = StrategyGuard::lockWave($new);

            $marketMap = $this->marketMap($source, $locked);
            $uspMap = [];
            $personaMap = [];
            $counts = ['usps' => 0, 'personas' => 0, 'cells' => 0, 'concepts' => 0, 'images_planned' => 0];

            foreach (WaveUsp::query()->where('wave_id', $source->id)->orderBy('position')->orderBy('id')->get() as $usp) {
                $uspMap[$usp->id] = $this->clone($usp, ['wave_id' => $locked->id])->id;
                $counts['usps']++;
            }

            foreach (WavePersona::query()->where('wave_id', $source->id)->whereIn('market_id', array_keys($marketMap))->orderBy('id')->get() as $persona) {
                $personaMap[$persona->id] = $this->clone($persona, ['wave_id' => $locked->id, 'market_id' => $marketMap[$persona->market_id]])->id;
                $counts['personas']++;
            }

            foreach (WavePersonaAngle::query()->where('wave_id', $source->id)->whereIn('persona_id', array_keys($personaMap))->orderBy('id')->get() as $angle) {
                if (! isset($uspMap[$angle->usp_id])) {
                    continue;
                }
                $this->clone($angle, ['wave_id' => $locked->id, 'persona_id' => $personaMap[$angle->persona_id], 'usp_id' => $uspMap[$angle->usp_id]]);
            }

            foreach (WaveMatrixCell::query()->where('wave_id', $source->id)->whereIn('persona_id', array_keys($personaMap))->orderBy('id')->get() as $cell) {
                if (! isset($uspMap[$cell->usp_id])) {
                    continue;
                }
                $this->clone($cell, ['wave_id' => $locked->id, 'market_id' => $marketMap[$cell->market_id], 'persona_id' => $personaMap[$cell->persona_id], 'usp_id' => $uspMap[$cell->usp_id]]);
                $counts['cells']++;
            }

            foreach ($marketMap as $oldMarket => $newMarket) {
                WaveMarketScriptLanguage::query()->where('wave_id', $locked->id)->where('market_id', $newMarket)->delete();
                foreach (WaveMarketScriptLanguage::query()->where('wave_id', $source->id)->where('market_id', $oldMarket)->orderBy('position')->orderBy('id')->get() as $language) {
                    $this->clone($language, ['wave_id' => $locked->id, 'market_id' => $newMarket]);
                }
            }

            if ($concepts) {
                $copy = WaveCopy::query()->create(['agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'state' => WaveCopy::QUEUED]);
                $counts = $this->copyConcepts($locked, $agency, $brand, $source, $copy, $marketMap, $personaMap, $uspMap, $counts);
                $copy->forceFill(['images_total' => $counts['images_planned']])->save();
            }

            return $counts;
        });

        Audit::log(
            action: AuditAction::WaveCopied,
            actor: $actor,
            subject: $new,
            // Literal keys on purpose (AuditPayloadKeysGuardTest reads them statically). Counts and the source's ulid only.
            metadata: [
                'wave' => $new->ulid, 'source_wave' => $source->ulid, 'usps' => $counts['usps'], 'personas' => $counts['personas'],
                'cells' => $counts['cells'], 'concepts' => $counts['concepts'], 'images_planned' => $counts['images_planned'],
            ],
            agencyId: $new->agency_id,
        );

        if ($copy !== null && $counts['images_planned'] > 0) {
            // After the wave is committed (a rolled-back create leaves no job). The default queue, the same worker as the thumbnails.
            CopyWaveImages::dispatch($copy->id)->afterCommit();
        } elseif ($copy !== null) {
            $copy->forceFill(['state' => WaveCopy::DONE, 'started_at' => now(), 'finished_at' => now()])->save();
        }
    }

    /**
     * @param  array<int, int>  $marketMap
     * @param  array<int, int>  $personaMap
     * @param  array<int, int>  $uspMap
     * @param  array{usps: int, personas: int, cells: int, concepts: int, images_planned: int}  $counts
     * @return array{usps: int, personas: int, cells: int, concepts: int, images_planned: int}
     */
    private function copyConcepts(Wave $locked, Agency $agency, Brand $brand, Wave $source, WaveCopy $copy, array $marketMap, array $personaMap, array $uspMap, array $counts): array
    {
        $conceptMap = [];
        foreach (WaveConcept::query()->where('wave_id', $source->id)->whereIn('persona_id', array_keys($personaMap))->orderBy('market_id')->orderBy('position')->orderBy('id')->get() as $concept) {
            $new = $this->clone($concept, [
                'wave_id' => $locked->id, 'market_id' => $marketMap[$concept->market_id], 'persona_id' => $personaMap[$concept->persona_id],
                // Decisions never travel: a concept arrives undecided.
                'status' => ConceptStatus::Awaiting,
            ]);
            $conceptMap[$concept->id] = $new;
            $counts['concepts']++;
        }
        if ($conceptMap === []) {
            return $counts;
        }

        foreach (WaveConceptUsp::query()->where('wave_id', $source->id)->whereIn('concept_id', array_keys($conceptMap))->orderBy('id')->get() as $link) {
            if (isset($uspMap[$link->usp_id])) {
                $this->clone($link, ['wave_id' => $locked->id, 'market_id' => $conceptMap[$link->concept_id]->market_id, 'concept_id' => $conceptMap[$link->concept_id]->id, 'usp_id' => $uspMap[$link->usp_id]]);
            }
        }
        foreach (WaveConceptLink::query()->where('wave_id', $source->id)->whereIn('concept_id', array_keys($conceptMap))->orderBy('id')->get() as $link) {
            $this->clone($link, ['wave_id' => $locked->id, 'market_id' => $conceptMap[$link->concept_id]->market_id, 'concept_id' => $conceptMap[$link->concept_id]->id]);
        }

        // The images: a work row each, with the identity of the image the job will create. Only READY images (a pending upload is not work).
        foreach (WaveConceptImage::query()->where('wave_id', $source->id)->where('status', WaveConceptImage::READY)->whereIn('concept_id', array_keys($conceptMap))->orderBy('concept_id')->orderBy('position')->orderBy('id')->get() as $image) {
            $target = $conceptMap[$image->concept_id];
            $prefix = ConceptImageStorage::conceptPrefix($agency, $brand, $locked, $target);
            $ulid = (string) Str::ulid();
            WaveCopyImage::query()->create([
                'agency_id' => $locked->agency_id, 'copy_id' => $copy->id, 'wave_id' => $locked->id, 'market_id' => $target->market_id, 'concept_id' => $target->id,
                'target_ulid' => $ulid,
                'target_storage_key' => ConceptImageStorage::imageKey($prefix, $ulid, pathinfo($image->storage_key, PATHINFO_EXTENSION) ?: 'jpg'),
                'target_thumb_key' => $image->thumb_key === null ? null : ConceptImageStorage::thumbKey($prefix, $ulid),
                'source_storage_key' => $image->storage_key, 'source_thumb_key' => $image->thumb_key,
                'original_filename' => $image->original_filename, 'mime_type' => $image->mime_type, 'size_bytes' => $image->size_bytes,
                'position' => $image->position, 'state' => WaveCopyImage::TODO, 'attempts' => 0,
            ]);
            $counts['images_planned']++;
        }

        return $counts;
    }

    /**
     * Source market id => new market id, matched BY CODE. A market with no match is simply absent (nothing is copied for it).
     *
     * @return array<int, int>
     */
    private function marketMap(Wave $source, Wave $new): array
    {
        $newByCode = WaveMarket::query()->where('wave_id', $new->id)->whereNotNull('code')->pluck('id', 'code')->all();
        $map = [];
        foreach (WaveMarket::query()->where('wave_id', $source->id)->whereNotNull('code')->get(['id', 'code']) as $m) {
            if (isset($newByCode[$m->code])) {
                $map[(int) $m->id] = (int) $newByCode[$m->code];
            }
        }

        return $map;
    }

    /**
     * A new row from an old one: every column but the keys, a new ulid, the given overrides. Nothing points back at the source.
     *
     * @template TModel of Model
     *
     * @param  TModel  $row
     * @param  array<string, mixed>  $overrides
     * @return TModel
     */
    private function clone(Model $row, array $overrides): Model
    {
        $copy = $row->replicate(['ulid']);
        $copy->forceFill($overrides);
        $copy->save();

        return $copy;
    }
}
