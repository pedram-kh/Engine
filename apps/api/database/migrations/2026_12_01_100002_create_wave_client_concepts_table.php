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
 * backfilled. Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands`, `users` (busy) and `waves`, `wave_concepts`
 * for the migration transaction (milliseconds).
 * `SET LOCAL lock_timeout = '5s'` bounds any wait. docs/reviews/pl-4-2-migration-rehearsal.md has the measured locks.
 *
 * PL-4.2 (S1, ruling 5): one row = "the agency puts this concept forward" (a tick PER CONCEPT). A ticked concept is shown as it
 * currently is. The composite key to `wave_concepts` makes the tick name a concept of its own wave and market, and deleting a
 * concept removes the tick. Approvals (PL-5) will need a frozen copy of a concept as it was sent: not built here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_client_concepts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('concept_id');
            $table->foreign(['wave_id', 'market_id', 'concept_id'], 'fk_wave_client_concepts_concept')
                ->references(['wave_id', 'market_id', 'id'])->on('wave_concepts')->cascadeOnDelete();
            $table->unsignedBigInteger('put_forward_by_user_id')->nullable();
            $table->foreign('put_forward_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('put_forward_at');
            $table->timestamps();

            $table->unique('concept_id', 'unique_wave_client_concepts_concept');
            $table->index(['agency_id', 'brand_id', 'wave_id', 'market_id'], 'idx_wave_client_concepts_brand_wave');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_client_concepts');
    }
};
