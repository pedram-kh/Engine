<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brands`, `client_people`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.2 (who invited whom: a row exists only for a person a client person added; the "Added by client" mark). `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_person_inviters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('client_person_id');
            $table->foreign('client_person_id')->references('id')->on('client_people')->cascadeOnDelete();
            $table->unsignedBigInteger('invited_by_client_person_id')->nullable();
            $table->foreign('invited_by_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique('client_person_id', 'unique_cpi_person');
            $table->index(['invited_by_client_person_id', 'created_at'], 'idx_cpi_inviter_day');
            $table->index(['brand_id', 'created_at'], 'idx_cpi_brand_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_person_inviters');
    }
};
