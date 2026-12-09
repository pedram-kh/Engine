<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `editing_jobs`, `editing_ads`, `editing_ad_versions`, `editing_rounds`, `users`, `client_people`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-7.3 (plan §1.5): append-only decisions on an ad: `approved` or `changes_requested` with an optional note (frame 06 "Note from Jess"), naming the VERSION the reviewer saw. The decider is an agency user or, from PL-8, a client person (`decided_by_kind`); PL-7 writes `agency` only, so PL-8 needs no change here. `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('editing_ad_decisions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('job_id');
            $table->foreign('job_id')->references('id')->on('editing_jobs')->restrictOnDelete();
            $table->unsignedBigInteger('ad_id');
            $table->foreign('ad_id')->references('id')->on('editing_ads')->restrictOnDelete();
            $table->unsignedBigInteger('ad_version_id');
            $table->foreign('ad_version_id')->references('id')->on('editing_ad_versions')->restrictOnDelete();
            $table->unsignedBigInteger('round_id')->nullable();
            $table->foreign('round_id')->references('id')->on('editing_rounds')->restrictOnDelete();
            $table->string('decision', 20);
            $table->text('note')->nullable();
            $table->string('decided_by_kind', 8);
            $table->unsignedBigInteger('decided_by_user_id')->nullable();
            $table->foreign('decided_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('decided_by_client_person_id')->nullable();
            $table->foreign('decided_by_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->timestamps();

            $table->index(['ad_id', 'id'], 'idx_editing_ad_decisions_ad');
            $table->index(['job_id'], 'idx_editing_ad_decisions_job');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE editing_ad_decisions ADD CONSTRAINT chk_ead_decision CHECK (decision IN ('approved', 'changes_requested'))");
            DB::statement('ALTER TABLE editing_ad_decisions ADD CONSTRAINT chk_ead_note CHECK (note IS NULL OR char_length(note) BETWEEN 1 AND 2000)');
            DB::statement("ALTER TABLE editing_ad_decisions ADD CONSTRAINT chk_ead_note_kind CHECK (note IS NULL OR decision = 'changes_requested')");
            // Exactly the column of the kind may be set; both may be NULL once the person is deleted ("a former team member").
            DB::statement("ALTER TABLE editing_ad_decisions ADD CONSTRAINT chk_ead_decided_by CHECK ((decided_by_kind = 'agency' AND decided_by_client_person_id IS NULL) OR (decided_by_kind = 'client' AND decided_by_user_id IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('editing_ad_decisions');
    }
};
