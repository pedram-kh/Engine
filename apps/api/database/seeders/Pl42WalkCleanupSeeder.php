<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes what {@see Pl42WalkSeeder} added (sharing, ticks, the seen record, notifications, the walk concepts' stored images are removed by the
 * PL-3.3 clean-up), the client people of PL-4.1 (the same rows its own clean-up removes), then runs {@see Pl33WalkCleanupSeeder}. Touches no feature flag. Local + testing only. Safe to run twice, and safe when the
 * seeder never ran.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl42WalkCleanupSeeder'
 */
final class Pl42WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl42WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (DB::connection()->getDatabaseName() === 'catalyst') {
            throw new RuntimeException('Pl42WalkCleanupSeeder never runs against the database named "catalyst".');
        }

        $agencyIds = DB::table('agencies')->whereIn('slug', [Pl32WalkSeeder::AGENCY_A_SLUG, Pl32WalkSeeder::AGENCY_B_SLUG])->pluck('id')->all();

        DB::transaction(function () use ($agencyIds): void {
            DB::table('client_notifications')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('client_section_views')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wave_client_concepts')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wave_client_creators')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('wave_client_shares')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('client_login_codes')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('client_devices')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('client_people')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('brand_portals')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('audit_logs')->whereIn('agency_id', $agencyIds)->where('actor_type', 'client_person')->delete();
        });

        $this->call(Pl33WalkCleanupSeeder::class);
    }
}
