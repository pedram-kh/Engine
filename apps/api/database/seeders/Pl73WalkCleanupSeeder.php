<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Undoes {@see Pl73WalkSeeder} (run it BEFORE {@see Pl72WalkCleanupSeeder}, or instead of it: the PL-7.2 clean-up's work is done here
 * too). Throwaway databases only, like the seeder.
 *
 * Removes: every final-ad file and thumbnail from the store first (the V2 files of this walk included), then the comments, the
 * decisions, the rounds, the ad versions and the ads, and the `editing.*` bell and audit rows (all by {@see Pl72WalkCleanupSeeder},
 * which this calls). Run twice, it finds nothing left and changes nothing.
 *
 * Does NOT undo (said here so nobody expects it): the submits, claims and resubmit of the jobs (the PL-7.1 clean-up removes the jobs
 * themselves), Dana's new script version and its "Send update", and "Review Wave 2" with its campaign, Wanda's account, her script,
 * hand-off and footage (the PL-6.3 clean-up removes every footage file and row; the wave, the campaign and the account stay). They are
 * ordinary states made by the product's own calls, and the whole walk database is thrown away after the walk.
 */
final class Pl73WalkCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl73WalkCleanupSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl73WalkCleanupSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $this->call(Pl72WalkCleanupSeeder::class);
    }
}
