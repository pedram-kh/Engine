<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table (one footage submission per sent brief); no existing table is altered. The foreign keys take short SHARE ROW EXCLUSIVE locks on the referenced tables (agencies, waves, handoff_briefs, campaign_assignments, creators).
 * `SET LOCAL lock_timeout = '5s'`; schema only, no data written. docs/reviews/pl-6-3-migration-rehearsal.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('footage_submissions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();
            $table->unsignedBigInteger('brief_id')->unique();
            $table->foreign('brief_id')->references('id')->on('handoff_briefs')->restrictOnDelete();
            $table->unsignedBigInteger('assignment_id');
            $table->foreign('assignment_id')->references('id')->on('campaign_assignments')->restrictOnDelete();
            $table->unsignedBigInteger('creator_id');
            $table->foreign('creator_id')->references('id')->on('creators')->restrictOnDelete();

            $table->string('state', 16)->default('not_started');
            $table->timestamp('first_upload_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('resubmitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('broll_warning_acknowledged')->default(false);
            $table->unsignedSmallInteger('refilm_round')->default(0);

            $table->timestamps();

            $table->index('wave_id', 'idx_footage_submissions_wave_id');
            $table->index('creator_id', 'idx_footage_submissions_creator_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE footage_submissions ADD CONSTRAINT chk_footage_submissions_state CHECK (state IN ('not_started', 'in_progress', 'submitted', 'refilm_asked', 'approved'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('footage_submissions');
    }
};
