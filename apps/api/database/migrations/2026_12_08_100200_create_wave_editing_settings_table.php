<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `waves`, `users`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-7.1 (the editing spec of a wave, plan §1.1, P6). `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_editing_settings', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id')->unique();
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();
            $table->jsonb('aspect_ratios');
            $table->unsignedSmallInteger('min_seconds')->nullable();
            $table->unsignedSmallInteger('max_seconds')->nullable();
            $table->string('subtitles', 300)->nullable();
            $table->string('placement', 300)->nullable();
            $table->string('end_card', 300)->nullable();
            $table->unsignedSmallInteger('edits_due_days_before_go_live')->default(10);
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->foreign('updated_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_editing_settings ADD CONSTRAINT chk_wes_seconds CHECK ((min_seconds IS NULL OR min_seconds > 0) AND (max_seconds IS NULL OR max_seconds <= 600) AND (min_seconds IS NULL OR max_seconds IS NULL OR min_seconds <= max_seconds))');
            DB::statement('ALTER TABLE wave_editing_settings ADD CONSTRAINT chk_wes_due_days CHECK (edits_due_days_before_go_live <= 365)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_editing_settings');
    }
};
