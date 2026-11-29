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
 * backfilled. Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands` (busy) and `waves`, `client_people`
 * for the migration transaction (milliseconds).
 * `SET LOCAL lock_timeout = '5s'` bounds any wait. docs/reviews/pl-4-2-migration-rehearsal.md has the measured locks.
 *
 * PL-4.2 (S1, ruling 12): the seen record. One row per client person and section of a wave and market; first and last seen and a
 * count. No IP, no browser, no page content, no item. Deleted with the person (cascade); rows older than 12 months are pruned.
 * `market_id` is plain (no key): a market removed from a wave leaves history, which the prune removes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_section_views', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();
            $table->unsignedBigInteger('market_id')->nullable();
            $table->unsignedBigInteger('client_person_id');
            $table->foreign('client_person_id')->references('id')->on('client_people')->cascadeOnDelete();
            $table->string('section', 12);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->unsignedInteger('views')->default(1);

            $table->unique(['client_person_id', 'wave_id', 'section', 'market_id'], 'unique_client_section_views_market');
            $table->index(['agency_id', 'brand_id', 'wave_id'], 'idx_client_section_views_brand_wave');
            $table->index('last_seen_at', 'idx_client_section_views_last_seen');
        });

        DB::statement('CREATE UNIQUE INDEX unique_client_section_views_wave ON client_section_views (client_person_id, wave_id, section) WHERE market_id IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('client_section_views');
    }
};
