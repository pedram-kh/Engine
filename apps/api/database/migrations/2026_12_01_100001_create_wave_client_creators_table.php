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
 * backfilled. Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands`, `users` (busy) and `waves`, `wave_creators`
 * for the migration transaction (milliseconds). No key to `creators`: the composite key to `wave_creators` carries the creator.
 * `SET LOCAL lock_timeout = '5s'` bounds any wait. docs/reviews/pl-4-2-migration-rehearsal.md has the measured locks.
 *
 * PL-4.2 (S1): one row = "the agency puts this creator forward to the brand's people". `ulid` is the creator's key IN THE PORTAL:
 * not the creator's platform ulid and not the slot ulid, so a client never holds an id that exists in an agency payload.
 * The composite key `(wave_id, market_id, wave_creator_id, creator_id)` uses the key PL-3.2a made on `wave_creators`: replacing the
 * creator of a slot cannot leave a tick behind (the service deletes the tick first; the database refuses otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_client_creators', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('wave_creator_id');
            $table->unsignedBigInteger('creator_id');
            $table->foreign(['wave_id', 'market_id', 'wave_creator_id', 'creator_id'], 'fk_wave_client_creators_slot')
                ->references(['wave_id', 'market_id', 'id', 'creator_id'])->on('wave_creators')->cascadeOnDelete();
            $table->unsignedBigInteger('put_forward_by_user_id')->nullable();
            $table->foreign('put_forward_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('put_forward_at');
            $table->timestamps();

            $table->unique('wave_creator_id', 'unique_wave_client_creators_slot');
            $table->index(['agency_id', 'brand_id', 'wave_id', 'market_id'], 'idx_wave_client_creators_brand_wave');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_client_creators');
    }
};
