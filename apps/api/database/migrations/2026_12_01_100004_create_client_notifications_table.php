<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table; no existing table is altered, no row is read, written or
 * backfilled. Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands`, `users` (busy) and `waves`
 * for the migration transaction (milliseconds).
 * `SET LOCAL lock_timeout = '5s'` bounds any wait. docs/reviews/pl-4-2-migration-rehearsal.md has the measured locks.
 *
 * PL-4.2 (S1, ruling 11): one row per press of "Notify client": who pressed, when, how many people it went to and how many were
 * skipped by a limit. NO addresses and no names: only counts. It is what the rate limit and "last notified" read.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();
            $table->unsignedBigInteger('sent_by_user_id')->nullable();
            $table->foreign('sent_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedSmallInteger('recipients')->default(0);
            $table->unsignedSmallInteger('skipped')->default(0);
            $table->timestamp('sent_at');

            $table->index(['wave_id', 'sent_at'], 'idx_client_notifications_wave_sent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_notifications');
    }
};
