<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brands`, `client_people`, `file_requests`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.2 (a Files-page upload in parts; the row is the only memory of the multipart upload, so an abandoned one can be swept). `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_file_uploads', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('client_person_id')->nullable();
            $table->foreign('client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->unsignedBigInteger('file_request_id')->nullable();
            $table->foreign('file_request_id')->references('id')->on('file_requests')->nullOnDelete();
            $table->string('status', 12)->default('uploading');
            $table->string('kind', 8);
            $table->string('declared_mime', 120)->nullable();
            $table->string('original_filename', 255);
            $table->string('object_key', 255);
            $table->string('s3_upload_id', 255)->nullable();
            $table->unsignedInteger('part_size');
            $table->unsignedBigInteger('declared_bytes');
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->unique('object_key', 'unique_cfu_object');
            $table->index(['brand_id', 'status'], 'idx_cfu_brand_status');
            $table->index(['status', 'expires_at'], 'idx_cfu_sweep');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE client_file_uploads ADD CONSTRAINT chk_cfu_status CHECK (status IN ('uploading', 'completing', 'done', 'aborted'))");
            DB::statement('ALTER TABLE client_file_uploads ADD CONSTRAINT chk_cfu_declared CHECK (declared_bytes > 0 AND declared_bytes <= 314572800)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_file_uploads');
    }
};
