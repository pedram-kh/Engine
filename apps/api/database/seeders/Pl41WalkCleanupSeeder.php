<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes what {@see Pl41WalkSeeder} added (client people with their codes and devices, portal sessions of those people, portal addresses
 * of the walk brands), then runs {@see Pl32WalkCleanupSeeder} for the rest. Touches no feature flag. Local + testing only. Safe to run
 * twice, and safe when the seeder never ran.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl41WalkCleanupSeeder'
 */
final class Pl41WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl41WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (DB::connection()->getDatabaseName() === 'catalyst') {
            throw new RuntimeException('Pl41WalkCleanupSeeder never runs against the database named "catalyst".');
        }

        $agencyIds = DB::table('agencies')->whereIn('slug', [Pl32WalkSeeder::AGENCY_A_SLUG, Pl32WalkSeeder::AGENCY_B_SLUG])->pluck('id')->all();

        DB::transaction(function () use ($agencyIds): void {
            DB::table('client_login_codes')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('client_devices')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('client_people')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('brand_portals')->whereIn('agency_id', $agencyIds)->delete();
            DB::table('audit_logs')->whereIn('agency_id', $agencyIds)->where('actor_type', 'client_person')->delete();
        });

        $this->call(Pl32WalkCleanupSeeder::class);
    }
}
