<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table (one slot per hook, line or B-roll shot of a sent brief); no existing table is altered. The foreign keys take short SHARE ROW EXCLUSIVE locks on agencies, footage_submissions, wave_scripts and users.
 * `SET LOCAL lock_timeout = '5s'`; schema only, no data written. docs/reviews/pl-6-3-migration-rehearsal.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('footage_slots', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('submission_id');
            $table->foreign('submission_id')->references('id')->on('footage_submissions')->restrictOnDelete();
            $table->unsignedBigInteger('script_id');
            $table->foreign('script_id')->references('id')->on('wave_scripts')->restrictOnDelete();

            $table->string('kind', 5);
            $table->string('ref', 64);
            $table->string('code', 16)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->char('spec_hash', 40);
            $table->string('state', 12)->default('empty');
            // The clip that counts. The foreign key to footage_clips is added by the clips migration (the two tables point at each other).
            $table->unsignedBigInteger('current_clip_id')->nullable();

            $table->text('said_text')->nullable();
            $table->text('refilm_note')->nullable();
            $table->unsignedBigInteger('refilm_by_user_id')->nullable();
            $table->foreign('refilm_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('refilm_at')->nullable();
            $table->unsignedBigInteger('approved_by_user_id')->nullable();
            $table->foreign('approved_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('changed_since_upload')->default(false);
            $table->timestamp('retired_at')->nullable();

            $table->timestamps();

            $table->unique(['submission_id', 'script_id', 'kind', 'ref'], 'uq_footage_slots_ref');
            $table->index(['submission_id', 'retired_at'], 'idx_footage_slots_submission');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE footage_slots ADD CONSTRAINT chk_footage_slots_kind CHECK (kind IN ('hook', 'line', 'broll'))");
            DB::statement("ALTER TABLE footage_slots ADD CONSTRAINT chk_footage_slots_state CHECK (state IN ('empty', 'uploaded', 'approved', 'refilm_asked'))");
            DB::statement('ALTER TABLE footage_slots ADD CONSTRAINT chk_footage_slots_said_length CHECK (said_text IS NULL OR char_length(said_text) <= 2000)');
            DB::statement('ALTER TABLE footage_slots ADD CONSTRAINT chk_footage_slots_note_length CHECK (refilm_note IS NULL OR char_length(refilm_note) <= 1000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('footage_slots');
    }
};
