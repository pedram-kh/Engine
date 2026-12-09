<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Undoes {@see Pl72WalkSeeder} (run it BEFORE {@see Pl71WalkCleanupSeeder}). Throwaway databases only, like the seeder.
 *
 * Removes: every final-ad file and thumbnail from the store first (an open upload is aborted), then the ad versions and the ads, the
 * PL-7.2 bell rows (`editing.*`, also removed by the PL-7.1 clean-up) and audit rows (`editing.*`).
 *
 * Does NOT undo (said here so nobody expects it): the claims of Filip's and Emil's jobs, the submit of Emil's job, Emil's footage
 * submit and its approvals, and Dana's new script version and its "Send update". They are ordinary states made by the product's own
 * calls; the PL-7.1 clean-up removes the jobs themselves, and the whole walk database is thrown away after the walk.
 */
final class Pl72WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl72WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl72WalkCleanupSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $store = app(FootageStorage::class);
        $failed = 0;
        foreach (DB::table('editing_ad_versions')->orderBy('id')->get(['object_key', 's3_upload_id', 'thumb_object_key', 'thumb_s3_upload_id']) as $row) {
            try {
                if ($row->s3_upload_id !== null) {
                    $store->abort($row->object_key, $row->s3_upload_id);
                }
                $store->delete($row->object_key);
                if ($row->thumb_object_key !== null) {
                    if ($row->thumb_s3_upload_id !== null) {
                        $store->abort($row->thumb_object_key, $row->thumb_s3_upload_id);
                    }
                    $store->delete($row->thumb_object_key);
                }
            } catch (FootageStorageFailed) {
                $failed++;
            }
        }
        if ($failed > 0) {
            throw new RuntimeException("Pl72WalkCleanupSeeder: {$failed} ad object(s) could not be removed from the store; nothing was deleted from the database. Is the store running?");
        }

        DB::transaction(function (): void {
            // PL-7.3: comments and decisions point at the versions and the rounds; they go first (replies before the comments they
            // answer: `parent_id` restricts).
            DB::table('editing_comments')->whereNotNull('parent_id')->delete();
            DB::table('editing_comments')->delete();
            DB::table('editing_ad_decisions')->delete();
            DB::table('editing_rounds')->delete();
            DB::table('editing_ads')->update(['current_version_id' => null]);
            DB::table('editing_ad_versions')->delete();
            DB::table('editing_ads')->delete();
            DB::table('notifications')->where('type', 'like', 'editing.%')->delete();
            DB::table('audit_logs')->where('action', 'like', 'editing.%')->delete();
        });
    }
}
