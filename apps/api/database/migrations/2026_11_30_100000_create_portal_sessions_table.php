<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. One NEW, EMPTY table with no foreign key; no existing table is altered. No lock on any live table.
 * `SET LOCAL lock_timeout = '5s'`. docs/reviews/pl-4-1-migration-rehearsal.md.
 *
 * PL-4.1 (S2/S3): the sessions of client people, in their own table, in the shape of Laravel's `sessions`. Separate because
 * Laravel's session cleanup deletes rows older than the CURRENT request's lifetime: on a shared table an ordinary request
 * (120 minutes) would delete 30-day portal sessions after two idle hours. `user_id` is unused (a client person is not a user);
 * the person is kept in the session payload and in `client_devices`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('portal_sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_sessions');
    }
};
