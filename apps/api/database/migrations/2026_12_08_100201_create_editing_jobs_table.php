<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `waves`, `handoff_briefs`, `wave_scripts`, `wave_script_versions`, `creators`, `users`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-7.1 (one editing job per creator per script, plan §1.1, P2). No soft delete: a job is never deleted. `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('editing_jobs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();
            $table->unsignedBigInteger('brief_id');
            $table->foreign('brief_id')->references('id')->on('handoff_briefs')->restrictOnDelete();
            $table->unsignedBigInteger('script_id');
            $table->foreign('script_id')->references('id')->on('wave_scripts')->restrictOnDelete();
            $table->unsignedBigInteger('script_version_id');
            $table->foreign('script_version_id')->references('id')->on('wave_script_versions')->restrictOnDelete();
            $table->unsignedBigInteger('creator_id');
            $table->foreign('creator_id')->references('id')->on('creators')->restrictOnDelete();
            $table->unsignedBigInteger('editor_user_id')->nullable();
            $table->foreign('editor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('assigned_by_user_id')->nullable();
            $table->foreign('assigned_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('assignment_source', 8)->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->string('state', 20)->default('ready');
            $table->date('due_on')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('notes_updated_by_user_id')->nullable();
            $table->foreign('notes_updated_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('notes_updated_at')->nullable();
            $table->unsignedSmallInteger('round')->default(0);
            $table->timestamp('script_changed_at')->nullable();
            $table->timestamp('script_removed_at')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();

            $table->unique(['brief_id', 'script_id'], 'uq_editing_jobs_brief_script');
            $table->index(['agency_id', 'state'], 'idx_editing_jobs_agency_state');
            $table->index(['editor_user_id', 'state'], 'idx_editing_jobs_editor_state');
            $table->index('wave_id', 'idx_editing_jobs_wave');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE editing_jobs ADD CONSTRAINT chk_editing_jobs_state CHECK (state IN ('ready', 'on_hold', 'editing', 'in_review', 'changes_requested', 'approved'))");
            DB::statement("ALTER TABLE editing_jobs ADD CONSTRAINT chk_editing_jobs_source CHECK (assignment_source IS NULL OR assignment_source IN ('assigned', 'claimed'))");
            DB::statement('ALTER TABLE editing_jobs ADD CONSTRAINT chk_editing_jobs_notes CHECK (notes IS NULL OR char_length(notes) <= 4000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('editing_jobs');
    }
};
