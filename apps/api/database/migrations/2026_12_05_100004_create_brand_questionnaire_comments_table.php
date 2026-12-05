<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brands`, `brand_questionnaires`, `client_people`, `users`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.1 (comments on one question (a sibling of wave_client_comments, which is not altered)).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('brand_questionnaire_comments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('questionnaire_id');
            $table->foreign('questionnaire_id')->references('id')->on('brand_questionnaires')->restrictOnDelete();
            $table->string('question_key', 40);

            $table->unsignedBigInteger('parent_id')->nullable();
            $table->foreign('parent_id')->references('id')->on('brand_questionnaire_comments')->cascadeOnDelete();

            $table->string('author_kind', 6);
            $table->unsignedBigInteger('client_person_id')->nullable();
            $table->foreign('client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->unsignedBigInteger('author_user_id')->nullable();
            $table->foreign('author_user_id')->references('id')->on('users')->nullOnDelete();

            $table->text('body')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('text_removed_at')->nullable();
            $table->unsignedBigInteger('text_removed_by_user_id')->nullable();
            $table->foreign('text_removed_by_user_id')->references('id')->on('users')->nullOnDelete();

            $table->timestamp('resolved_at')->nullable();
            $table->string('resolved_by_kind', 6)->nullable();
            $table->unsignedBigInteger('resolved_by_person_id')->nullable();
            $table->foreign('resolved_by_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->unsignedBigInteger('resolved_by_user_id')->nullable();
            $table->foreign('resolved_by_user_id')->references('id')->on('users')->nullOnDelete();

            $table->char('request_id', 36)->nullable();
            $table->timestamps();

            $table->unique(['client_person_id', 'request_id'], 'unique_bq_comments_person_request');
            $table->unique(['author_user_id', 'request_id'], 'unique_bq_comments_user_request');
            $table->index(['questionnaire_id', 'question_key', 'id'], 'idx_bq_comments_question');
            $table->index('parent_id', 'idx_bq_comments_parent');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE brand_questionnaire_comments ADD CONSTRAINT chk_bq_comments_author CHECK (author_kind IN ('client', 'agency') AND (author_kind = 'client' OR client_person_id IS NULL) AND (author_kind = 'agency' OR author_user_id IS NULL))");
            DB::statement("ALTER TABLE brand_questionnaire_comments ADD CONSTRAINT chk_bq_comments_resolver CHECK (resolved_by_kind IS NULL OR resolved_by_kind IN ('client', 'agency'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_questionnaire_comments');
    }
};
