<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brand_questionnaires`, `brand_files`, `client_people`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.1 (which Client file answers which question).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('brand_questionnaire_files', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('questionnaire_id');
            $table->foreign('questionnaire_id')->references('id')->on('brand_questionnaires')->restrictOnDelete();
            $table->string('question_key', 40);
            $table->unsignedBigInteger('brand_file_id');
            $table->foreign('brand_file_id')->references('id')->on('brand_files')->restrictOnDelete();
            $table->unsignedBigInteger('added_by_client_person_id')->nullable();
            $table->foreign('added_by_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique('brand_file_id', 'unique_bq_files_file');
            $table->index(['questionnaire_id', 'question_key'], 'idx_bq_files_question');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_questionnaire_files');
    }
};
