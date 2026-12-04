<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes what {@see Pl63WalkSeeder} wrote, and what the walk itself wrote through the product, from the footage tables: every
 * submission with its slots and clips, the footage objects in the store (an unfinished upload is aborted first), the footage
 * notifications and audit rows. The walk creators, the briefs and everything of the PL-6.2 walk stay (run {@see Pl62WalkCleanupSeeder} for
 * those). The brief rows' `film_passed`-style reminder claims are removed too, so the sweeper can say them again. Local + testing only.
 * Run it BEFORE the PL-6.2 clean-up (the footage rows point at the hand-off briefs). Safe to run twice, and safe when the seeder never ran. Objects the store no longer has are not an error.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl63WalkCleanupSeeder'
 */
final class Pl63WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl63WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl63WalkCleanupSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $store = app(FootageStorage::class);
        $failed = 0;
        foreach (DB::table('footage_clips')->orderBy('id')->get(['object_key', 's3_upload_id']) as $clip) {
            try {
                if ($clip->s3_upload_id !== null) {
                    $store->abort($clip->object_key, $clip->s3_upload_id);
                }
                $store->delete($clip->object_key);
            } catch (FootageStorageFailed) {
                $failed++;
            }
        }
        if ($failed > 0) {
            throw new RuntimeException("Pl63WalkCleanupSeeder: {$failed} object(s) could not be removed from the store; nothing was deleted from the database. Is the store running?");
        }

        DB::transaction(function (): void {
            DB::table('footage_slots')->update(['current_clip_id' => null]);
            DB::table('footage_clips')->delete();
            DB::table('footage_slots')->delete();
            DB::table('footage_submissions')->delete();
            DB::table('handoff_brief_reminders')->whereIn('kind', ['film_passed', 'upload_passed', 'agency_upload_passed'])->delete();
            DB::table('notifications')->where('type', 'handoff.footage_creator')->delete();
            DB::table('audit_logs')->where('action', 'like', 'handoff.footage_%')->delete();
        });
    }
}
