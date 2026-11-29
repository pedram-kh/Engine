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
 * PL-4.1 (S3): a remembered browser, which is also the sign-in history: a sign-in IS the creation of a row here (who, when,
 * how). 30 days absolute (`expires_at`), never extended by use. `session_id` names the row of `portal_sessions` (no foreign
 * key: that table is cleaned by session lifetime). No IP address and no user agent are stored in this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_devices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();

            $table->unsignedBigInteger('client_person_id');
            $table->foreign('client_person_id')->references('id')->on('client_people')->cascadeOnDelete();

            $table->string('session_id')->nullable()->index();
            $table->string('method', 16)->default('code');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 16)->nullable();

            $table->index(['client_person_id', 'revoked_at'], 'idx_client_devices_person_revoked');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_devices');
    }
};
