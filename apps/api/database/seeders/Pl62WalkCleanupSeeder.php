<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Creators\Enums\Kind;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes what {@see Pl62WalkSeeder} wrote, and what the walk itself wrote through the product, from the hand-off tables: every brief with
 * its versions, picked scripts and reminders, the wave's hand-off settings, the "working on a campaign" calendar entries, the hand-off
 * notifications and the hand-off audit rows. The `confirmed` mark of the markers the send wrote is cleared too. The walk creators,
 * their invitations, the assignments' end states (Peter's decline), the cards' columns and the scripts stay, like those of the PL-6.1
 * walk (which has no clean-up): a fresh walk database is the way back to the first state. Touches no feature flag. Local + testing only. Safe to run twice, and safe when the seeder never ran.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl62WalkCleanupSeeder'
 */
final class Pl62WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl62WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl62WalkCleanupSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        DB::transaction(function (): void {
            $briefIds = DB::table('handoff_briefs')->pluck('id')->all();
            $versionIds = $briefIds === [] ? [] : DB::table('handoff_brief_versions')->whereIn('brief_id', $briefIds)->pluck('id')->all();
            if ($versionIds !== []) {
                DB::table('handoff_brief_version_scripts')->whereIn('version_id', $versionIds)->delete();
            }
            DB::table('handoff_brief_reminders')->delete();
            // The briefs reference their versions, so the briefs' current version goes first.
            DB::table('handoff_brief_versions')->delete();
            DB::table('handoff_briefs')->delete();
            DB::table('wave_handoff_settings')->delete();
            DB::table('creator_availability_blocks')->where('kind', Kind::CampaignWork->value)->delete();
            DB::table('notifications')->where('type', 'like', 'handoff.%')->delete();
            DB::table('audit_logs')->where('action', 'like', 'handoff.%')->delete();
            DB::table('assignment_candidate_markers')->where('reveal_reason', 'brief_sent')->update(['confirmed_at' => null, 'revealed_at' => null, 'reveal_reason' => null]);
        });
    }
}
