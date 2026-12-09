<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `editing_jobs`, `users`, `client_people`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-7.3 (plan §1.5): one revision round of one editing job. Round 0 (the first review) is not a row. A round opens when changes are asked on an ad of the job (`reason` = `changes_requested`) or when a script change gives a job in review an ad the editor must make (`script_changed`, tech-debt 150); it is `resubmitted` when the editor sends the job back. At most one round per job is `open` (a partial unique index). Who opened it is an agency user or, from PL-8, a client person (`opened_by_kind`); PL-7 writes `agency` only. `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('editing_rounds', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('job_id');
            $table->foreign('job_id')->references('id')->on('editing_jobs')->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('state', 12)->default('open');
            $table->string('reason', 20);
            $table->string('opened_by_kind', 8);
            $table->unsignedBigInteger('opened_by_user_id')->nullable();
            $table->foreign('opened_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('opened_by_client_person_id')->nullable();
            $table->foreign('opened_by_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->timestamp('opened_at');
            $table->unsignedBigInteger('resubmitted_by_user_id')->nullable();
            $table->foreign('resubmitted_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('resubmitted_at')->nullable();
            $table->timestamps();

            $table->unique(['job_id', 'number'], 'uq_editing_rounds_number');
        });
        // One open round per job, enforced by the database (a partial unique index; sqlite and PostgreSQL both have them).
        DB::statement("CREATE UNIQUE INDEX uq_editing_rounds_one_open ON editing_rounds (job_id) WHERE state = 'open'");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE editing_rounds ADD CONSTRAINT chk_er_state CHECK (state IN ('open', 'resubmitted'))");
            DB::statement("ALTER TABLE editing_rounds ADD CONSTRAINT chk_er_reason CHECK (reason IN ('changes_requested', 'script_changed'))");
            DB::statement('ALTER TABLE editing_rounds ADD CONSTRAINT chk_er_number CHECK (number >= 1)');
            DB::statement("ALTER TABLE editing_rounds ADD CONSTRAINT chk_er_resubmitted CHECK ((state = 'resubmitted') = (resubmitted_at IS NOT NULL))");
            // Exactly the column of the kind may be set; both may be NULL once the person is deleted ("a former team member").
            DB::statement("ALTER TABLE editing_rounds ADD CONSTRAINT chk_er_opened_by CHECK ((opened_by_kind = 'agency' AND opened_by_client_person_id IS NULL) OR (opened_by_kind = 'client' AND opened_by_user_id IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('editing_rounds');
    }
};
