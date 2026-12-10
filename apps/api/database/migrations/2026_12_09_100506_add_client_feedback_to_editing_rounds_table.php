<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. `editing_rounds` is a PL-7 table that has run on no environment other than local and CI; it holds no staging or
 * production row. Schema only, no row read or written: one nullable column with no default (catalog-only on PostgreSQL), its foreign key
 * and index, and, on PostgreSQL, the `reason` CHECK widened (dropped and added again with one more word) and one new CHECK. Locks: SHARE
 * ROW EXCLUSIVE / ACCESS EXCLUSIVE on `editing_rounds` and `client_ad_submissions` for the migration transaction.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL.
 *
 * PL-8 (plan §3.2, §3.5): a round may be opened for the brand's feedback (`reason = 'client_feedback'`, by the AGENCY's "Send to editor",
 * never by a client, R5); such a round names the submission it carries, and no other round names one.
 *
 * down(): drops the new CHECK, the index, the foreign key and the column, and narrows `reason` back. On PostgreSQL the narrowing fails
 * if a `client_feedback` round exists (nothing is deleted to make it pass): run down() only where none exists (local and CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('editing_rounds', function (Blueprint $table): void {
            $table->unsignedBigInteger('client_submission_id')->nullable();
            $table->foreign('client_submission_id', 'fk_editing_rounds_submission')->references('id')->on('client_ad_submissions')->restrictOnDelete();
            $table->index(['client_submission_id'], 'idx_editing_rounds_submission');
        });
        self::keepOneOpenRoundIndexPartial();
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE editing_rounds DROP CONSTRAINT chk_er_reason');
            DB::statement("ALTER TABLE editing_rounds ADD CONSTRAINT chk_er_reason CHECK (reason IN ('changes_requested', 'script_changed', 'client_feedback'))");
            DB::statement("ALTER TABLE editing_rounds ADD CONSTRAINT chk_er_client_submission CHECK ((reason = 'client_feedback') = (client_submission_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE editing_rounds DROP CONSTRAINT IF EXISTS chk_er_client_submission');
            DB::statement('ALTER TABLE editing_rounds DROP CONSTRAINT chk_er_reason');
            DB::statement("ALTER TABLE editing_rounds ADD CONSTRAINT chk_er_reason CHECK (reason IN ('changes_requested', 'script_changed'))");
        }
        // PostgreSQL drops the foreign key by its name; SQLite by column (ruling R.5.8, 2026-12-10: down() only; up() unchanged).
        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('editing_rounds', function (Blueprint $table) use ($sqlite): void {
            $table->dropForeign($sqlite ? ['client_submission_id'] : 'fk_editing_rounds_submission');
            $table->dropIndex('idx_editing_rounds_submission');
            $table->dropColumn('client_submission_id');
        });
        self::keepOneOpenRoundIndexPartial();
    }

    /**
     * SQLite only (local and CI tests): adding or dropping a foreign key REBUILDS the table, and the rebuild re-creates
     * `uq_editing_rounds_one_open` WITHOUT its `WHERE state = 'open'` (a plain unique index on `job_id`, which refuses a job's second
     * round). Put the partial index back exactly as PL-7.3 made it. PostgreSQL alters in place and keeps the index: nothing to do there.
     */
    private static function keepOneOpenRoundIndexPartial(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }
        DB::statement('DROP INDEX IF EXISTS uq_editing_rounds_one_open');
        DB::statement("CREATE UNIQUE INDEX uq_editing_rounds_one_open ON editing_rounds (job_id) WHERE state = 'open'");
    }
};
