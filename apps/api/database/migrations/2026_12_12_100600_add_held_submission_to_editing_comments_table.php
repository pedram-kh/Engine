<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. `editing_comments` is a PL-7 table that has run on no environment other than local and CI (deploy log: PL-7
 * "pushed, not deployed"); it holds no staging or production row. Schema only, no row read or written: one nullable column with no
 * default (catalog-only), its foreign key and index and, on PostgreSQL, one CHECK (validated against the existing rows, all NULL in the
 * new column). The foreign key and the CHECK lock `editing_comments` and `client_ad_submissions` for the migration transaction.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL.
 *
 * PL-8 walk ruling R.6.2 (F2): while a client submission with changes waits for "Send to editor", the agency writes internal comments
 * for the editor on the sent version. They go to the editor WITH the round, so until then they are HELD: `held_submission_id` names
 * the submission they wait for. "Send to editor" clears it and sets `round_id`. The editor never reads a held comment
 * (`EditingCommentScope`); a client person never reads any internal comment, held or not.
 *
 * down(): drops the CHECK, the index, the foreign key and the column. Held comments (if any) would then read as ordinary internal
 * comments, which the editor sees: run down() only where none exists (local and CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('editing_comments', function (Blueprint $table): void {
            $table->unsignedBigInteger('held_submission_id')->nullable();
            $table->foreign('held_submission_id', 'fk_editing_comments_held')->references('id')->on('client_ad_submissions')->restrictOnDelete();
            $table->index(['held_submission_id'], 'idx_editing_comments_held');
        });
        if (DB::getDriverName() === 'pgsql') {
            // Only an internal comment can be held.
            DB::statement("ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_held CHECK (held_submission_id IS NULL OR audience = 'internal')");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE editing_comments DROP CONSTRAINT IF EXISTS chk_ec_held');
        }
        $sqlite = DB::getDriverName() === 'sqlite';   // SQLite drops a foreign key by column (the table is rebuilt), as the PL-8 one does
        Schema::table('editing_comments', function (Blueprint $table) use ($sqlite): void {
            $table->dropForeign($sqlite ? ['held_submission_id'] : 'fk_editing_comments_held');
            $table->dropIndex('idx_editing_comments_held');
            $table->dropColumn('held_submission_id');
        });
    }
};
