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
 * "pushed, not deployed"; staging runs `d710c0cf`); it holds no staging or production row. Schema only, no row read or written: one
 * NOT NULL column WITH a constant default (catalog-only on PostgreSQL 11 and later: no table rewrite), two nullable columns with no
 * default, their foreign keys and indexes, and, on PostgreSQL, three CHECKs (each validated against the existing rows, all of which are
 * `internal` with both new columns NULL). The foreign keys and CHECKs take SHARE ROW EXCLUSIVE / ACCESS EXCLUSIVE locks on
 * `editing_comments`, `client_ad_submissions` and `client_ad_batch_items` for the migration transaction. `SET LOCAL lock_timeout = '5s'`
 * is the first statement on PostgreSQL.
 *
 * PL-8 (plan §3.2, §3.3): the AUDIENCE of a comment, held in one column. `internal` (the agency and the editor, PL-7) or `client` (the
 * conversation with the brand). A client-audience comment names its sent item (`batch_item_id`); `client_submission_id` is set when the
 * brand's Submit takes a client draft comment (NULL: a draft, or any internal comment). Who reads what is enforced in ONE class,
 * `EditingCommentScope`.
 *
 * down(): drops the CHECKs, the indexes, the foreign keys and the columns. Client-audience rows (if any) would then read as internal
 * comments: run down() only where no client comment exists (local and CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('editing_comments', function (Blueprint $table): void {
            $table->string('audience', 8)->default('internal');
            $table->unsignedBigInteger('client_submission_id')->nullable();
            $table->foreign('client_submission_id', 'fk_editing_comments_submission')->references('id')->on('client_ad_submissions')->restrictOnDelete();
            $table->unsignedBigInteger('batch_item_id')->nullable();
            $table->foreign('batch_item_id', 'fk_editing_comments_batch_item')->references('id')->on('client_ad_batch_items')->restrictOnDelete();
            $table->index(['batch_item_id', 'id'], 'idx_editing_comments_batch_item');
            $table->index(['client_submission_id'], 'idx_editing_comments_submission');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_audience CHECK (audience IN ('internal', 'client'))");
            // A client person writes only in the client conversation.
            DB::statement("ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_client_author CHECK (author_kind <> 'client' OR audience = 'client')");
            // A client-audience comment names its sent item; an internal one names neither an item nor a submission.
            DB::statement("ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_audience_refs CHECK ((audience = 'client' AND batch_item_id IS NOT NULL) OR (audience = 'internal' AND batch_item_id IS NULL AND client_submission_id IS NULL))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE editing_comments DROP CONSTRAINT IF EXISTS chk_ec_audience_refs');
            DB::statement('ALTER TABLE editing_comments DROP CONSTRAINT IF EXISTS chk_ec_client_author');
            DB::statement('ALTER TABLE editing_comments DROP CONSTRAINT IF EXISTS chk_ec_audience');
        }
        // PostgreSQL drops the foreign keys by their names; SQLite has no names for them and drops them by column (the table is rebuilt),
        // the way PL-7.2's `editing_ad_versions` down() does (ruling R.5.8, 2026-12-10: down() only; up() unchanged).
        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('editing_comments', function (Blueprint $table) use ($sqlite): void {
            $table->dropForeign($sqlite ? ['client_submission_id'] : 'fk_editing_comments_submission');
            $table->dropForeign($sqlite ? ['batch_item_id'] : 'fk_editing_comments_batch_item');
            $table->dropIndex('idx_editing_comments_batch_item');
            $table->dropIndex('idx_editing_comments_submission');
            $table->dropColumn(['audience', 'client_submission_id', 'batch_item_id']);
        });
    }
};
