<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `footage_submissions`, `wave_scripts`, `users`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.1 (the creator's extra files per script (photos, audio, video)).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('footage_extras', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('submission_id');
            $table->foreign('submission_id')->references('id')->on('footage_submissions')->restrictOnDelete();
            $table->unsignedBigInteger('script_id');
            $table->foreign('script_id')->references('id')->on('wave_scripts')->restrictOnDelete();
            $table->string('status', 12)->default('uploading');
            $table->string('kind', 8)->nullable();
            $table->string('container', 8)->nullable();
            $table->string('declared_mime', 40)->nullable();
            $table->string('original_filename', 255)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('object_key', 255);
            $table->string('s3_upload_id', 255)->nullable();
            $table->unsignedInteger('part_size');
            $table->unsignedBigInteger('declared_bytes');
            $table->unsignedBigInteger('actual_bytes')->nullable();
            $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $table->foreign('uploaded_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('removed_at')->nullable();
            $table->timestamp('object_deleted_at')->nullable();
            $table->timestamps();

            $table->unique('object_key', 'unique_footage_extras_object');
            $table->index(['script_id', 'submission_id', 'status'], 'idx_footage_extras_script');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE footage_extras ADD CONSTRAINT chk_footage_extras_status CHECK (status IN ('uploading', 'completing', 'ready', 'aborted'))");
            DB::statement('ALTER TABLE footage_extras ADD CONSTRAINT chk_footage_extras_declared CHECK (declared_bytes > 0 AND declared_bytes <= 2147483648)');
            DB::statement("ALTER TABLE footage_extras ADD CONSTRAINT chk_footage_extras_kind CHECK (kind IS NULL OR kind IN ('photo', 'audio', 'video'))");
            DB::statement("ALTER TABLE footage_extras ADD CONSTRAINT chk_footage_extras_container CHECK (container IS NULL OR container IN ('jpg', 'png', 'heic', 'm4a', 'mp3', 'wav', 'mp4', 'mov'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('footage_extras');
    }
};
