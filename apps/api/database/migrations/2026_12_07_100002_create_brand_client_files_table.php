<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brands`, `brand_files`, `client_people`, `file_requests`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.2 (a Client file that was sent by the brand's own people, and the request it answers; survives Delete person (which nulls the uploader)). `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('brand_client_files', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('brand_file_id');
            $table->foreign('brand_file_id')->references('id')->on('brand_files')->restrictOnDelete();
            $table->unsignedBigInteger('uploaded_by_client_person_id')->nullable();
            $table->foreign('uploaded_by_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->unsignedBigInteger('file_request_id')->nullable();
            $table->foreign('file_request_id')->references('id')->on('file_requests')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique('brand_file_id', 'unique_bcf_file');
            $table->unique('file_request_id', 'unique_bcf_request');
            $table->index(['brand_id', 'created_at'], 'idx_bcf_brand');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_client_files');
    }
};
