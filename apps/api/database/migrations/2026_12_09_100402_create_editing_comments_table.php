<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `editing_jobs`, `editing_ads`, `editing_ad_versions`, `editing_rounds`, `users`, `client_people`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-7.3 (plan §1.5): a comment pinned to one VERSION of an ad at a time in milliseconds, plain text, with an optional drawing stored as SHAPES (never a picture; validated on the server). The author is an agency user or, from PL-8, a client person (`author_kind`); PL-7 writes `agency` only. A removed comment keeps its row with no text and no drawing. `request_id` makes a double click one row (unique per version). `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('editing_comments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('job_id');
            $table->foreign('job_id')->references('id')->on('editing_jobs')->restrictOnDelete();
            $table->unsignedBigInteger('ad_id');
            $table->foreign('ad_id')->references('id')->on('editing_ads')->restrictOnDelete();
            $table->unsignedBigInteger('ad_version_id');
            $table->foreign('ad_version_id')->references('id')->on('editing_ad_versions')->restrictOnDelete();
            $table->unsignedBigInteger('round_id')->nullable();
            $table->foreign('round_id')->references('id')->on('editing_rounds')->restrictOnDelete();
            $table->string('author_kind', 8);
            $table->unsignedBigInteger('author_user_id')->nullable();
            $table->foreign('author_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('author_client_person_id')->nullable();
            $table->foreign('author_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->unsignedInteger('at_ms');
            $table->text('body')->nullable();
            $table->jsonb('drawing')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->unsignedBigInteger('done_by_user_id')->nullable();
            $table->foreign('done_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('request_id', 64);
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->unique(['ad_version_id', 'request_id'], 'uq_editing_comments_request');
            $table->index(['ad_version_id', 'at_ms', 'id'], 'idx_editing_comments_version_time');
            $table->index(['job_id'], 'idx_editing_comments_job');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_at CHECK (at_ms <= 86401000)');
            DB::statement('ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_body CHECK (body IS NULL OR char_length(body) BETWEEN 1 AND 2000)');
            // A live comment has its text; a removed one has neither text nor drawing.
            DB::statement('ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_removed CHECK ((deleted_at IS NULL AND body IS NOT NULL) OR (deleted_at IS NOT NULL AND body IS NULL AND drawing IS NULL))');
            DB::statement('ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_drawing CHECK (drawing IS NULL OR octet_length(drawing::text) <= 16384)');
            // Exactly the column of the kind may be set; both may be NULL once the person is deleted ("a former team member").
            DB::statement("ALTER TABLE editing_comments ADD CONSTRAINT chk_ec_author CHECK ((author_kind = 'agency' AND author_client_person_id IS NULL) OR (author_kind = 'client' AND author_user_id IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('editing_comments');
    }
};
