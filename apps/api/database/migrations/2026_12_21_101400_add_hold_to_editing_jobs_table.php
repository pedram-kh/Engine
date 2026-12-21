<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: three new, empty, nullable columns on `editing_jobs` (catalog-only, no table rewrite). No row is read, written or
 * backfilled: a job made before this has no `held_at`, which means "not held", so it stays in the pool or with its editor. Production has
 * no row in this table (deploy log: the Production Line is not on `main`); staging has live jobs.
 *
 * Locks, for the migration transaction: ACCESS EXCLUSIVE on `editing_jobs` (reads of jobs wait too) and SHARE ROW EXCLUSIVE on `users`
 * (only writes wait). `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL. Measured:
 * docs/reviews/staging-walk-part-4-migration.md.
 *
 * Staging walk, part 4 (Pedram's ruling 2026-12-21): a job made when the footage is approved is HELD: no editor sees it until the agency
 * releases it to the pool or puts an editor on it. Held = `held_at` set and `released_at` empty; once released, a job is never held again.
 *
 * down(): which jobs were held is lost, so every held job is in the pool at once, for every editor to see.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->patient();
        Schema::table('editing_jobs', function (Blueprint $table): void {
            $table->timestamp('held_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('released_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        $this->patient();
        Schema::table('editing_jobs', function (Blueprint $table): void {
            $table->dropForeign(['released_by_user_id']);
            $table->dropColumn(['held_at', 'released_at', 'released_by_user_id']);
        });
    }

    private function patient(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
    }
};
