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
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.1 (one answer per question, with its revision and who wrote it).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('brand_questionnaire_answers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('questionnaire_id');
            $table->foreign('questionnaire_id')->references('id')->on('brand_questionnaires')->restrictOnDelete();
            $table->string('question_key', 40);
            // text, a list of choices, a number, a link, rows or people rows: shape decided by the question's kind in code.
            $table->json('value')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('answered_by_client_person_id')->nullable();
            $table->foreign('answered_by_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->unique(['questionnaire_id', 'question_key'], 'unique_bq_answers_question');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_questionnaire_answers');
    }
};
