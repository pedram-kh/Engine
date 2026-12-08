<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table, and one foreign key added to `editing_ads` (created by the migration before this one, empty). The foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `editing_jobs`, `editing_ads`, `users`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-7.2 (plan §1.2, P8): one version (V1, V2, ...) of one ad, and the upload that makes it (the footage clip pattern). `number` is set at complete, so an aborted upload uses none. `reported_*` are read and sent by the editor's browser: information only, never used for a decision. The `thumb_*` columns hold the one frame the editor's browser captured (a small JPEG, checked by its bytes on the server; ruling R3). `job_id` repeats the ad's job so the deliverables and the "a cut exists" rule read one table. `down()` drops the key on `editing_ads`, then the table, and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('editing_ad_versions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('job_id');
            $table->foreign('job_id')->references('id')->on('editing_jobs')->restrictOnDelete();
            $table->unsignedBigInteger('ad_id');
            $table->foreign('ad_id')->references('id')->on('editing_ads')->restrictOnDelete();
            $table->unsignedSmallInteger('number')->nullable();
            $table->string('status', 12)->default('uploading');
            $table->string('object_key', 255);
            $table->string('s3_upload_id', 255)->nullable();
            $table->unsignedInteger('part_size');
            $table->unsignedBigInteger('declared_bytes');
            $table->unsignedBigInteger('actual_bytes')->nullable();
            $table->string('container', 4)->nullable();
            $table->string('declared_mime', 120)->nullable();
            $table->string('original_filename', 255)->nullable();
            $table->timestamp('file_last_modified')->nullable();
            $table->unsignedInteger('reported_width')->nullable();
            $table->unsignedInteger('reported_height')->nullable();
            $table->unsignedInteger('reported_duration_ms')->nullable();
            // The hash of the hook when the upload STARTED: the finishing step compares it with the ad's hash then, so a file cut for
            // an older hook is marked "the script changed since this upload" even when the change came while it was being sent.
            $table->string('spec_hash', 40)->nullable();
            $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $table->foreign('uploaded_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('purge_after')->nullable();
            $table->timestamp('object_deleted_at')->nullable();
            $table->string('thumb_status', 10)->nullable();
            $table->string('thumb_object_key', 255)->nullable();
            $table->string('thumb_s3_upload_id', 255)->nullable();
            $table->unsignedInteger('thumb_declared_bytes')->nullable();
            $table->unsignedInteger('thumb_bytes')->nullable();
            $table->unsignedSmallInteger('thumb_width')->nullable();
            $table->unsignedSmallInteger('thumb_height')->nullable();
            $table->timestamp('thumb_completed_at')->nullable();
            $table->timestamps();

            $table->unique('object_key', 'uq_editing_ad_versions_object');
            $table->unique('thumb_object_key', 'uq_editing_ad_versions_thumb');
            $table->unique(['ad_id', 'number'], 'uq_editing_ad_versions_number');
            $table->index(['job_id', 'status'], 'idx_editing_ad_versions_job_status');
            $table->index(['status', 'expires_at'], 'idx_editing_ad_versions_sweep');
        });
        // One open upload per ad, enforced by the database (a partial unique index; sqlite and PostgreSQL both have them).
        DB::statement("CREATE UNIQUE INDEX uq_editing_ad_versions_one_open ON editing_ad_versions (ad_id) WHERE status IN ('uploading', 'completing')");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE editing_ad_versions ADD CONSTRAINT chk_eav_status CHECK (status IN ('uploading', 'completing', 'uploaded', 'aborted'))");
            DB::statement('ALTER TABLE editing_ad_versions ADD CONSTRAINT chk_eav_declared CHECK (declared_bytes > 0 AND declared_bytes <= 2147483648)');
            DB::statement("ALTER TABLE editing_ad_versions ADD CONSTRAINT chk_eav_container CHECK (container IS NULL OR container IN ('mp4', 'mov'))");
            DB::statement("ALTER TABLE editing_ad_versions ADD CONSTRAINT chk_eav_numbered CHECK ((status = 'uploaded') = (number IS NOT NULL))");
            DB::statement('ALTER TABLE editing_ad_versions ADD CONSTRAINT chk_eav_reported CHECK ((reported_width IS NULL OR reported_width BETWEEN 1 AND 16384) AND (reported_height IS NULL OR reported_height BETWEEN 1 AND 16384) AND (reported_duration_ms IS NULL OR reported_duration_ms BETWEEN 1 AND 86400000))');
            DB::statement("ALTER TABLE editing_ad_versions ADD CONSTRAINT chk_eav_thumb CHECK ((thumb_status IS NULL OR thumb_status IN ('uploading', 'ready')) AND (thumb_declared_bytes IS NULL OR thumb_declared_bytes BETWEEN 1 AND 262144))");
        }

        Schema::table('editing_ads', function (Blueprint $table): void {
            $table->foreign('current_version_id')->references('id')->on('editing_ad_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('editing_ads')) {
            Schema::table('editing_ads', function (Blueprint $table): void {
                $table->dropForeign(['current_version_id']);
            });
        }
        Schema::dropIfExists('editing_ad_versions');
    }
};
