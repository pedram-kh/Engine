<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. `editing_ad_decisions` is a PL-7 table that has run on no environment other than local and CI; it holds no
 * staging or production row. Schema only, no row read or written: one nullable column with no default (catalog-only on PostgreSQL), its
 * foreign key and index, and, on PostgreSQL, one CHECK (validated against the existing rows, all `agency` with the column NULL). Locks:
 * SHARE ROW EXCLUSIVE / ACCESS EXCLUSIVE on `editing_ad_decisions` and `client_ad_submissions` for the migration transaction.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL.
 *
 * PL-8 (plan §3.2): a CLIENT decision is written only by the brand's Submit and names that submission; an agency decision names none.
 *
 * down(): drops the CHECK, the index, the foreign key and the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('editing_ad_decisions', function (Blueprint $table): void {
            $table->unsignedBigInteger('client_submission_id')->nullable();
            $table->foreign('client_submission_id', 'fk_editing_ad_decisions_submission')->references('id')->on('client_ad_submissions')->restrictOnDelete();
            $table->index(['client_submission_id'], 'idx_editing_ad_decisions_submission');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE editing_ad_decisions ADD CONSTRAINT chk_ead_client_submission CHECK ((decided_by_kind = 'client') = (client_submission_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE editing_ad_decisions DROP CONSTRAINT IF EXISTS chk_ead_client_submission');
        }
        // PostgreSQL drops the foreign key by its name; SQLite by column (ruling R.5.8, 2026-12-10: down() only; up() unchanged).
        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('editing_ad_decisions', function (Blueprint $table) use ($sqlite): void {
            $table->dropForeign($sqlite ? ['client_submission_id'] : 'fk_editing_ad_decisions_submission');
            $table->dropIndex('idx_editing_ad_decisions_submission');
            $table->dropColumn('client_submission_id');
        });
    }
};
