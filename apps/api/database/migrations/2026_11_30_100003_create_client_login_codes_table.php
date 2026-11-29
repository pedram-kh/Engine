<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table; no existing table is altered. Foreign keys take SHARE ROW
 * EXCLUSIVE locks on `agencies`, `brands` (milliseconds) and on the new `client_people`. `SET LOCAL lock_timeout = '5s'`.
 * docs/reviews/pl-4-1-migration-rehearsal.md.
 *
 * PL-4.1 (S3): the one-time sign-in codes. The code itself is NEVER stored: `code_hmac` is a keyed hash (the key lives on the
 * server, not in the database), so a copy of this table cannot be used to sign in. At most one live code per person (a new
 * request voids the earlier one). Rows go with the person (`ON DELETE CASCADE`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_login_codes', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();

            $table->unsignedBigInteger('client_person_id');
            $table->foreign('client_person_id')->references('id')->on('client_people')->cascadeOnDelete();

            $table->char('code_hmac', 64);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['client_person_id', 'created_at'], 'idx_client_login_codes_person_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_login_codes');
    }
};
