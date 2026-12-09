<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * Undoes what {@see Pl71WalkSeeder} added, BEFORE the PL-6X.2 clean-up. Throwaway databases only (local and testing; never "catalyst"
 * or "catalyst_demo").
 *
 * Removes: the brand-kit files (from the store first, then their rows), every editing job and job message, the waves' editing spec,
 * the three walk editors (their memberships, notifications, sessions and the board history lines they triggered, then the accounts), the PL-7.1 bell rows and audit rows
 * (`editing.*`, `agency.member_*`), and switches `editing_enabled` and `member_removal_enabled` off.
 *
 * Does NOT undo (said here so nobody expects it): the footage approvals, Nora's submit and re-film, Dana's new script version and its
 * "Send update", and the board cards those moved (to In edits). They are ordinary PL-6.3 states, made by the product's own calls; the
 * whole walk database is thrown away after the walk.
 */
final class Pl71WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl71WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl71WalkCleanupSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $store = app(FootageStorage::class);
        $failed = 0;
        foreach (DB::table('brand_editing_kit_files')->orderBy('id')->get(['object_key', 's3_upload_id']) as $row) {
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
            throw new RuntimeException("Pl71WalkCleanupSeeder: {$failed} kit object(s) could not be removed from the store; nothing was deleted from the database. Is the store running?");
        }

        DB::transaction(function (): void {
            // The editors and Ava (the second admin): every account the PL-7.1 seeder made.
            $editors = DB::table('users')->whereIn('email', Pl71WalkSeeder::PEOPLE)->pluck('id')->all();
            DB::table('brand_editing_kit_files')->delete();
            // PL-7.3: comments, decisions and rounds point at the versions, ads and jobs: they go first (replies before the comments
            // they answer: `parent_id` restricts).
            DB::table('editing_comments')->whereNotNull('parent_id')->delete();
            DB::table('editing_comments')->delete();
            DB::table('editing_ad_decisions')->delete();
            DB::table('editing_rounds')->delete();
            // PL-7.2: the ads point at the jobs (and the ad at its current version): unlink, then versions, then ads.
            DB::table('editing_ads')->update(['current_version_id' => null]);
            DB::table('editing_ad_versions')->delete();
            DB::table('editing_ads')->delete();
            DB::table('editing_job_messages')->delete();
            DB::table('editing_jobs')->delete();
            DB::table('wave_editing_settings')->delete();
            DB::table('notifications')->where('type', 'like', 'editing.%')->delete();
            DB::table('audit_logs')->where(static fn ($q) => $q->where('action', 'like', 'editing.%')->orWhere('action', 'like', 'agency.member_%'))->delete();
            if ($editors !== []) {
                DB::table('notifications')->where(static fn ($q) => $q->whereIn('recipient_user_id', $editors)->orWhereIn('actor_user_id', $editors))->delete();
                DB::table('audit_logs')->whereIn('actor_id', $editors)->delete();
                // The board history line written when an editor started a job points at the editor; it is walk data, removed with them.
                DB::table('board_card_movements')->whereIn('triggered_by_user_id', $editors)->delete();
                DB::table('sessions')->whereIn('user_id', $editors)->delete();
                DB::table('agency_user_invitations')->whereIn('accepted_by_user_id', $editors)->delete();
                DB::table('agency_users')->whereIn('user_id', $editors)->delete();
                DB::table('users')->whereIn('id', $editors)->delete();
            }
        });

        Feature::flushCache();
        Feature::deactivate(EditingEnabled::NAME);
        Feature::deactivate(MemberRemovalEnabled::NAME);
        Feature::flushCache();
    }
}
