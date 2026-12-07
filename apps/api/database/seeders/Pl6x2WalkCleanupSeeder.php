<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes what {@see Pl6x2WalkSeeder} wrote, and what the walk itself wrote through the product, from the PL-6X.2 tables: every client file (and its
 * object in the store), every Files-page upload, every file request, who invited whom and the colleagues clients added, the brand it made, the
 * bell news and the audit rows of this chunk. Everything else stays. Local + testing only. Run it BEFORE {@see Pl6x1WalkCleanupSeeder}. Safe to
 * run twice and when the seeder never ran. An object the store no longer has is not an error.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl6x2WalkCleanupSeeder'
 */
final class Pl6x2WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl6x2WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl6x2WalkCleanupSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $store = app(FootageStorage::class);
        $failed = 0;
        $objects = [
            ...DB::table('client_file_uploads')->orderBy('id')->get(['object_key', 's3_upload_id'])->all(),
            ...DB::table('brand_client_files')->join('brand_files', 'brand_files.id', '=', 'brand_client_files.brand_file_id')->orderBy('brand_files.id')->get(['brand_files.storage_key as object_key', DB::raw('NULL as s3_upload_id')])->all(),
        ];
        foreach ($objects as $row) {
            try {
                if ($row->s3_upload_id !== null) {
                    $store->abort($row->object_key, $row->s3_upload_id);
                }
                $store->delete($row->object_key);
            } catch (FootageStorageFailed) {
                $failed++;
            }
        }
        if ($failed > 0) {
            throw new RuntimeException("Pl6x2WalkCleanupSeeder: {$failed} object(s) could not be removed from the store; nothing was deleted from the database. Is the store running?");
        }

        DB::transaction(function (): void {
            $fileIds = DB::table('brand_client_files')->pluck('brand_file_id')->all();
            $addedBy = DB::table('client_person_inviters')->pluck('client_person_id')->all();
            DB::table('client_file_uploads')->delete();
            DB::table('brand_client_files')->delete();
            DB::table('file_requests')->delete();
            DB::table('brand_client_activity_marks')->delete();
            foreach (array_chunk($fileIds, 500) as $chunk) {
                DB::table('brand_files')->whereIn('id', $chunk)->delete();
            }
            DB::table('client_person_inviters')->delete();
            foreach (array_chunk($addedBy, 500) as $chunk) {
                DB::table('client_people')->whereIn('id', $chunk)->delete();
            }
            $quiet = DB::table('brands')->where('slug', 'pl6x2-quiet-brand')->value('id');
            if ($quiet !== null) {
                DB::table('brand_portals')->where('brand_id', $quiet)->delete();
                DB::table('brands')->where('id', $quiet)->delete();
            }
            DB::table('notifications')->whereIn('type', ['client_team.person_added', 'client_file.uploaded', 'file_request.fulfilled'])->delete();
            DB::table('audit_logs')->where(static fn ($q) => $q->where('action', 'like', 'client_team.%')->orWhere('action', 'like', 'client_file.%')->orWhere('action', 'like', 'file_request.%'))->delete();
        });
    }
}
