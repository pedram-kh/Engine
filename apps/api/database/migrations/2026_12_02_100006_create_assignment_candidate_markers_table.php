<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table; no existing table is altered. Foreign keys take short
 * SHARE ROW EXCLUSIVE locks on `agencies`, `campaign_assignments` and `creators`; `SET LOCAL lock_timeout = '5s'`.
 * docs/reviews/pl-6-1-migration-rehearsal.md.
 *
 * PL-6.1 R-A/R-B/R-E: one row per WAVE CANDIDATE (an invited creator who accepted, or an applicant the agency accepted).
 *  - `hidden`: the candidate is not revealed to the creator (an applicant: they were told nothing). Hidden while `hidden` is
 *    true and `revealed_at IS NULL`; lifted by PL-6.2 at brief send (`brief_sent`) and by "not selected" (`not_selected`,
 *    which reveals only the not-selected outcome). Every creator-facing read excludes a hidden assignment.
 *  - `confirmed_at`: set by PL-6.2 when the brief is sent. Blocked dates and brand exclusivity start only then, so
 *    "holds anything" is a question of data (no flag read) that a normal campaign, which has no row, always answers as today.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('assignment_candidate_markers', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('assignment_id')->unique();
            $table->foreign('assignment_id')->references('id')->on('campaign_assignments')->restrictOnDelete();

            $table->unsignedBigInteger('creator_id');
            $table->foreign('creator_id')->references('id')->on('creators')->restrictOnDelete();

            $table->boolean('hidden')->default(false);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('revealed_at')->nullable();
            $table->string('reveal_reason', 24)->nullable();

            $table->index(['creator_id', 'revealed_at'], 'idx_candidate_markers_creator_revealed');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE assignment_candidate_markers ADD CONSTRAINT chk_candidate_markers_reason CHECK (reveal_reason IS NULL OR reveal_reason IN ('brief_sent', 'not_selected'))");
            DB::statement('ALTER TABLE assignment_candidate_markers ADD CONSTRAINT chk_candidate_markers_pair CHECK ((revealed_at IS NULL) = (reveal_reason IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_candidate_markers');
    }
};
