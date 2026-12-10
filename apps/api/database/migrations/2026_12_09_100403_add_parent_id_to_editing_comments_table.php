<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. `editing_comments` was created in PL-7.3 Stage 1 and has run on no environment other than local and CI (staging
 * runs `eb58f889` by the deploy log, before PL-7.3); it holds no live row anywhere. Schema only, no row read or written: one nullable column with no default
 * (catalog-only on PostgreSQL), its self-referencing foreign key, one index and, on PostgreSQL, one CHECK. The foreign key and the CHECK
 * take a SHARE ROW EXCLUSIVE / ACCESS EXCLUSIVE lock on `editing_comments` only, for the migration transaction.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL.
 *
 * PL-7.3 walk, ruling C1 (2026-12-09): ONE level of replies under a time-pinned comment. A reply is a row of the same table with
 * `parent_id` set: text only (no drawing, no tick; the CHECK), the parent's version, round and time. The author columns are the same as a
 * comment's, so PL-8 adds client authors with no change to this table. `parent_id` RESTRICT: a comment is never deleted, only emptied.
 *
 * down(): drops the CHECK, the index, the foreign key and the column; replies lose their parent link (nothing else is lost).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('editing_comments', function (Blueprint $table): void {
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->foreign('parent_id', 'fk_editing_comments_parent')->references('id')->on('editing_comments')->restrictOnDelete();
            $table->index(['parent_id', 'id'], 'idx_editing_comments_parent');
        });
        if (DB::getDriverName() === 'pgsql') {
            // A reply has text only: no drawing of its own and no editor's tick.
            DB::statement('ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_reply CHECK (parent_id IS NULL OR (drawing IS NULL AND done_at IS NULL))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE editing_comments DROP CONSTRAINT IF EXISTS chk_ec_reply');
        }
        // PostgreSQL drops the foreign key by its name; SQLite has no name for it and drops it by column (the table is rebuilt), the
        // way the PL-8 Part 1 migrations do (ruling R.5.12, 2026-12-10: down() only; up() unchanged).
        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('editing_comments', function (Blueprint $table) use ($sqlite): void {
            $table->dropForeign($sqlite ? ['parent_id'] : 'fk_editing_comments_parent');
            $table->dropIndex('idx_editing_comments_parent');
            $table->dropColumn('parent_id');
        });
    }
};
