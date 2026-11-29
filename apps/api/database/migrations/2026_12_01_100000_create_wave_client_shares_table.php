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
 * backfilled. Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands`, `users` (busy) and `waves`, `wave_markets`
 * for the migration transaction (milliseconds).
 * `SET LOCAL lock_timeout = '5s'` bounds any wait. docs/reviews/pl-4-2-migration-rehearsal.md has the measured locks.
 *
 * PL-4.2 (S1): one row = "this section of this wave is shared with the brand's people". USPs are per wave (`market_id` null);
 * personas, matrix, concepts, creators and scripts are per market. A section that is off has NO row (switch-off deletes it; the
 * audit row is the history). The composite key to `wave_markets` makes "a share names a market of its own wave" a database fact
 * and removes the share when the market goes. `shared_by_user_id` is internal: never in a portal payload.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_client_shares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();
            $table->string('section', 12);
            $table->unsignedBigInteger('market_id')->nullable();
            $table->foreign(['wave_id', 'market_id'], 'fk_wave_client_shares_market')
                ->references(['wave_id', 'id'])->on('wave_markets')->cascadeOnDelete();
            $table->unsignedBigInteger('shared_by_user_id')->nullable();
            $table->foreign('shared_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('shared_at');
            $table->timestamps();

            $table->unique(['wave_id', 'section', 'market_id'], 'unique_wave_client_shares_market');
            $table->index(['agency_id', 'brand_id', 'wave_id'], 'idx_wave_client_shares_brand_wave');
        });

        // A null market never collides in a plain unique key: the wave-level (USPs) row gets its own partial key.
        DB::statement('CREATE UNIQUE INDEX unique_wave_client_shares_wave ON wave_client_shares (wave_id, section) WHERE market_id IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE wave_client_shares ADD CONSTRAINT chk_wave_client_shares_section CHECK (section IN ('usps', 'personas', 'matrix', 'concepts', 'creators', 'scripts')) NOT VALID");
            DB::statement('ALTER TABLE wave_client_shares VALIDATE CONSTRAINT chk_wave_client_shares_section');
            DB::statement("ALTER TABLE wave_client_shares ADD CONSTRAINT chk_wave_client_shares_market CHECK ((section = 'usps') = (market_id IS NULL)) NOT VALID");
            DB::statement('ALTER TABLE wave_client_shares VALIDATE CONSTRAINT chk_wave_client_shares_market');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_client_shares');
    }
};
