<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Strategy\Services\ConceptImageStorage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes what {@see Pl33WalkSeeder} added on top of the PL-3.2 walk, then runs {@see Pl32WalkCleanupSeeder} for the rest: the copy
 * records and their work rows, the decisions, the version images and the versions, the notes of scripts, and the stored concept images
 * (objects first; a delete that is not confirmed stops the clean-up before any row goes). Script image objects are removed by the PL-3.2
 * clean-up (versions share them, so they are only deleted once, by it). It does NOT touch any feature flag.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl33WalkCleanupSeeder'
 *
 * Local + testing only. Safe to run twice, and safe when the seeder never ran.
 */
final class Pl33WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl33WalkCleanupSeeder is only allowed in local and testing environments.');
        }

        $agencyIds = DB::table('agencies')->whereIn('slug', [Pl32WalkSeeder::AGENCY_A_SLUG, Pl32WalkSeeder::AGENCY_B_SLUG])->pluck('id')->all();

        $keys = [];
        foreach (DB::table('wave_concept_images')->whereIn('agency_id', $agencyIds)->get(['storage_key', 'thumb_key']) as $image) {
            array_push($keys, ...array_values(array_filter([$image->storage_key, $image->thumb_key])));
        }
        if (! ConceptImageStorage::deleteAll($keys)) {
            throw new RuntimeException('A stored concept image could not be deleted; nothing was removed. Run the clean-up again.');
        }

        DB::transaction(function () use ($agencyIds): void {
            DB::table('wave_copy_images')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wave_copies')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wave_script_decisions')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wave_script_version_images')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wave_script_versions')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wave_strategy_notes')->whereIn('agency_id', $agencyIds)->whereNotNull('script_id')->delete();
        });

        $this->call(Pl32WalkCleanupSeeder::class);
    }
}
