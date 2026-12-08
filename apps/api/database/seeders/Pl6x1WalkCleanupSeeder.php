<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes what {@see Pl6x1WalkSeeder} wrote, and what the walk itself wrote through the product, from the PL-6X.1 tables: every
 * creator extra file (and its object), every questionnaire with its answers, comments, marks, files (and their objects in the store,
 * and the Client file rows they made) and uploads, the brand client settings, and the questionnaire notifications and audit rows.
 * Everything else of the walk stays. Local + testing only. Run it BEFORE {@see Pl63WalkCleanupSeeder} (and so before the PL-6.2 one).
 * Safe to run twice, and safe when the seeder never ran. Objects the store no longer has are not an error.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl6x1WalkCleanupSeeder'
 */
final class Pl6x1WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl6x1WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl6x1WalkCleanupSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $store = app(FootageStorage::class);
        $failed = 0;
        $objects = [
            ...DB::table('footage_extras')->orderBy('id')->get(['object_key', 's3_upload_id'])->all(),
            ...DB::table('brand_questionnaire_uploads')->orderBy('id')->get(['object_key', 's3_upload_id'])->all(),
            ...DB::table('brand_questionnaire_files')->join('brand_files', 'brand_files.id', '=', 'brand_questionnaire_files.brand_file_id')->orderBy('brand_files.id')->get(['brand_files.storage_key as object_key', DB::raw('NULL as s3_upload_id')])->all(),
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
            throw new RuntimeException("Pl6x1WalkCleanupSeeder: {$failed} object(s) could not be removed from the store; nothing was deleted from the database. Is the store running?");
        }

        DB::transaction(function (): void {
            // Hana's card went to "In edits" in the walk (extras closed): back to "Submitted", where the PL-6.3 walk left it.
            $hana = (int) DB::table('creators')->where('user_id', DB::table('users')->where('email', 'like', 'hana@%')->value('id'))->value('id');
            foreach (DB::table('board_cards')->join('board_columns', 'board_columns.id', '=', 'board_cards.column_id')->join('campaign_assignments', 'campaign_assignments.id', '=', 'board_cards.assignment_id')
                ->where('campaign_assignments.creator_id', $hana)->where('board_columns.stage_key', 'in_edits')->get(['board_cards.id as card', 'board_cards.board_id']) as $row) {
                DB::table('board_cards')->where('id', $row->card)->update(['column_id' => DB::table('board_columns')->where('board_id', $row->board_id)->where('stage_key', 'submitted')->value('id')]);
                // PL-7.2 walk fix B2: the seeder moves the card by the product's "editing started" move, which records the move and an
                // audit entry (ids only); both go with it.
                DB::table('board_card_movements')->where('card_id', $row->card)->where('triggered_event_key', 'wave_creator.editing_started')->delete();
                DB::table('audit_logs')->where('action', 'wave_creator.card_moved')->where('subject_id', $row->card)->where('metadata->trigger', 'editing_started')->delete();
            }
            $fileIds = DB::table('brand_questionnaire_files')->pluck('brand_file_id')->all();
            DB::table('footage_extras')->delete();
            DB::table('brand_questionnaire_comments')->whereNotNull('parent_id')->delete();
            DB::table('brand_questionnaire_comments')->delete();
            DB::table('brand_questionnaire_marks')->delete();
            DB::table('brand_questionnaire_files')->delete();
            DB::table('brand_questionnaire_uploads')->delete();
            DB::table('brand_questionnaire_answers')->delete();
            DB::table('brand_questionnaires')->delete();
            DB::table('brand_client_settings')->delete();
            foreach (array_chunk($fileIds, 500) as $chunk) {
                DB::table('brand_files')->whereIn('id', $chunk)->delete();
            }
            DB::table('notifications')->whereIn('type', ['questionnaire.submitted', 'questionnaire.changed_after_submit', 'questionnaire_comment.posted'])->delete();
            DB::table('audit_logs')->where(static fn ($q) => $q->where('action', 'like', 'questionnaire.%')->orWhere('action', 'like', 'questionnaire_comment.%')->orWhere('action', 'like', 'footage_extra.%'))->delete();
        });
    }
}
