<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table; no row is read, written or backfilled; no existing table is
 * altered (no column on `campaign_assignments`). Its foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `waves`,
 * `campaign_assignments`, `creators` and `users`: short metadata locks that wait for in-flight writers, so
 * `SET LOCAL lock_timeout = '5s'` makes the migration fail fast instead of queueing behind them.
 * docs/reviews/pl-6-1-migration-rehearsal.md.
 *
 * PL-6.1 (ruling 9): the optional personal note an agency person writes when a creator is "not selected". It is the only
 * free text in the chunk: plain text, at most 500 characters, shown to that creator in the app only (never in mail, push,
 * audit or the notification row), erased with the creator (Erasure registry). One row per creator per act.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('assignment_not_selected_notices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();

            $table->unsignedBigInteger('assignment_id');
            $table->foreign('assignment_id')->references('id')->on('campaign_assignments')->restrictOnDelete();

            $table->unsignedBigInteger('creator_id');
            $table->foreign('creator_id')->references('id')->on('creators')->restrictOnDelete();

            $table->text('note')->nullable();
            $table->char('batch_ulid', 26)->nullable();

            $table->unsignedBigInteger('created_by_user_id');
            $table->foreign('created_by_user_id')->references('id')->on('users')->restrictOnDelete();

            $table->timestamp('created_at')->useCurrent();

            $table->index('assignment_id', 'idx_not_selected_notices_assignment_id');
            $table->index('creator_id', 'idx_not_selected_notices_creator_id');
            $table->index('agency_id', 'idx_not_selected_notices_agency_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assignment_not_selected_notices ADD CONSTRAINT chk_not_selected_notices_note_length CHECK (note IS NULL OR char_length(note) <= 500)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_not_selected_notices');
    }
};
