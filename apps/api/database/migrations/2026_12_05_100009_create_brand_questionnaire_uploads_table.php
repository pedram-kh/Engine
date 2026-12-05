<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brand_questionnaires`, `client_people`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.1 (a Client file a person is sending to the storage in parts; the row is the only memory of the multipart upload, so an abandoned one can be swept).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('brand_questionnaire_uploads', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('questionnaire_id');
            $table->foreign('questionnaire_id')->references('id')->on('brand_questionnaires')->restrictOnDelete();
            $table->string('question_key', 40);
            $table->unsignedBigInteger('client_person_id')->nullable();
            $table->foreign('client_person_id')->references('id')->on('client_people')->nullOnDelete();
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

            $table->unique('object_key', 'unique_bq_uploads_object');
            $table->index(['questionnaire_id', 'question_key', 'status'], 'idx_bq_uploads_question');
            $table->index(['status', 'expires_at'], 'idx_bq_uploads_sweep');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE brand_questionnaire_uploads ADD CONSTRAINT chk_bq_uploads_status CHECK (status IN ('uploading', 'completing', 'done', 'aborted'))");
            DB::statement('ALTER TABLE brand_questionnaire_uploads ADD CONSTRAINT chk_bq_uploads_declared CHECK (declared_bytes > 0 AND declared_bytes <= 314572800)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_questionnaire_uploads');
    }
};
