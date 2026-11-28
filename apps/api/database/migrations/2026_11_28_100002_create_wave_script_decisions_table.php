<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table; no existing table is altered. Its foreign keys take SHARE
 * ROW EXCLUSIVE locks on `agencies`, `waves`, `wave_script_versions` and `users` for the length of the migration
 * transaction (milliseconds). `SET LOCAL lock_timeout = '5s'`. docs/reviews/pl-3-3-migration-rehearsal.md.
 *
 * PL-3.3 (M3): the client's decision on ONE VERSION of a script (append-only). The note and the comment are free text that
 * lives here and nowhere else (never in audit); erasure scrubs them to NULL, so the database does NOT require a comment with
 * "changes requested" (the service does), or the scrub would violate it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_script_decisions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();

            $table->unsignedBigInteger('script_id');
            $table->unsignedBigInteger('version_id');
            $table->foreign(['script_id', 'version_id'], 'fk_wave_script_decisions_version')
                ->references(['script_id', 'id'])->on('wave_script_versions')->restrictOnDelete();

            $table->string('status', 20);
            $table->string('client_name', 80);
            $table->string('note', 500)->nullable();
            $table->string('comment', 1000)->nullable();
            $table->string('source', 16)->default('agency');

            $table->unsignedBigInteger('recorded_by_user_id')->nullable();
            $table->foreign('recorded_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index(['version_id', 'id'], 'idx_wave_script_decisions_version_id_id');
            $table->index(['script_id', 'id'], 'idx_wave_script_decisions_script_id_id');
            $table->index('agency_id', 'idx_wave_script_decisions_agency_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE wave_script_decisions ADD CONSTRAINT chk_wave_script_decisions_status CHECK (status IN ('approved', 'changes_requested'))");
            DB::statement("ALTER TABLE wave_script_decisions ADD CONSTRAINT chk_wave_script_decisions_comment_only_changes CHECK (status = 'changes_requested' OR comment IS NULL)");
            DB::statement("ALTER TABLE wave_script_decisions ADD CONSTRAINT chk_wave_script_decisions_note_only_approval CHECK (status = 'approved' OR note IS NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_script_decisions');
    }
};
