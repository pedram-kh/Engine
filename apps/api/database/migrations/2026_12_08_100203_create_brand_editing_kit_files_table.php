<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brands`, `users`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-7.1 (the brand's editing kit, plan §1.2 P7, moved into PL-7.1 by the Stage 1 prompt): any file up to 500 MB, sent in parts; the row is the upload and, once `ready`, the file. `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('brand_editing_kit_files', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->string('kind', 8);
            $table->string('status', 12)->default('uploading');
            $table->string('original_filename', 255);
            $table->string('declared_mime', 120)->nullable();
            $table->string('object_key', 255);
            $table->string('s3_upload_id', 255)->nullable();
            $table->unsignedInteger('part_size');
            $table->unsignedBigInteger('declared_bytes');
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $table->foreign('uploaded_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('object_deleted_at')->nullable();
            $table->timestamps();

            $table->unique('object_key', 'uq_bekf_object');
            $table->index(['brand_id', 'status'], 'idx_bekf_brand_status');
            $table->index(['status', 'expires_at'], 'idx_bekf_sweep');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE brand_editing_kit_files ADD CONSTRAINT chk_bekf_status CHECK (status IN ('uploading', 'completing', 'ready', 'aborted'))");
            DB::statement("ALTER TABLE brand_editing_kit_files ADD CONSTRAINT chk_bekf_kind CHECK (kind IN ('music', 'logo', 'font', 'end_card', 'other'))");
            DB::statement('ALTER TABLE brand_editing_kit_files ADD CONSTRAINT chk_bekf_declared CHECK (declared_bytes > 0 AND declared_bytes <= 524288000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_editing_kit_files');
    }
};
