<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brands`, `users`, `client_people`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.1 (the questionnaire of one brand: sent, submitted, changed after submit).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('brand_questionnaires', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            // The fixed definition in code (QuestionnaireDefinition) this brand was sent. Keys are never renamed; a new version is a new number.
            $table->unsignedSmallInteger('definition_version');
            $table->timestamp('sent_at');
            $table->unsignedBigInteger('sent_by_user_id')->nullable();
            $table->foreign('sent_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('last_invited_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('submitted_by_client_person_id')->nullable();
            $table->foreign('submitted_by_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->timestamp('changed_after_submit_at')->nullable();
            $table->timestamps();

            $table->unique('brand_id', 'unique_brand_questionnaires_brand');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_questionnaires');
    }
};
