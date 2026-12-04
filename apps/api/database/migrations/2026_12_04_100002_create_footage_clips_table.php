<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table (one row per upload attempt) and one foreign key from the new, empty footage_slots to it; no existing table is altered. The foreign keys take short SHARE ROW EXCLUSIVE locks on agencies, footage_slots and users; the ALTER on footage_slots takes ACCESS EXCLUSIVE on an empty new table.
 * `SET LOCAL lock_timeout = '5s'`; schema only, no data written. docs/reviews/pl-6-3-migration-rehearsal.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('footage_clips', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('slot_id');
            $table->foreign('slot_id')->references('id')->on('footage_slots')->restrictOnDelete();

            $table->string('status', 12)->default('uploading');
            $table->string('object_key', 255)->unique();
            $table->string('s3_upload_id', 255)->nullable();
            $table->unsignedInteger('part_size');
            $table->unsignedBigInteger('declared_bytes');
            $table->unsignedBigInteger('actual_bytes')->nullable();
            $table->string('container', 8)->nullable();
            $table->string('declared_mime', 40)->nullable();
            // The creator's own words about the file: erased with the creator (scrubbed), never an audit or a notification value.
            $table->string('original_filename', 255)->nullable();
            $table->unsignedBigInteger('file_last_modified')->nullable();

            $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $table->foreign('uploaded_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('purge_after')->nullable();
            $table->timestamp('object_deleted_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'last_activity_at'], 'idx_footage_clips_status_activity');
            $table->index(['status', 'purge_after'], 'idx_footage_clips_purge');
            $table->index('slot_id', 'idx_footage_clips_slot_id');
        });

        // One open upload per slot, enforced by the database (a partial unique index; sqlite and PostgreSQL both have them).
        DB::statement("CREATE UNIQUE INDEX uq_footage_clips_one_open ON footage_clips (slot_id) WHERE status IN ('uploading', 'completing')");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE footage_clips ADD CONSTRAINT chk_footage_clips_status CHECK (status IN ('uploading', 'completing', 'uploaded', 'superseded', 'aborted'))");
            DB::statement('ALTER TABLE footage_clips ADD CONSTRAINT chk_footage_clips_declared CHECK (declared_bytes > 0 AND declared_bytes <= 2147483648)');
            DB::statement("ALTER TABLE footage_clips ADD CONSTRAINT chk_footage_clips_container CHECK (container IS NULL OR container IN ('mp4', 'mov'))");
            DB::statement('ALTER TABLE footage_slots ADD CONSTRAINT fk_footage_slots_current_clip FOREIGN KEY (current_clip_id) REFERENCES footage_clips (id) ON DELETE RESTRICT');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE footage_slots DROP CONSTRAINT IF EXISTS fk_footage_slots_current_clip');
        }
        Schema::dropIfExists('footage_clips');
    }
};
