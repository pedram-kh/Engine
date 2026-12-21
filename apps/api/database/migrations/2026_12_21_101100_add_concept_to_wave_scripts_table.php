<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: one new, empty, nullable column on `wave_scripts` (catalog-only, no table rewrite). No row is read, written or
 * backfilled: a script made before this has NO concept, stays readable and editable, and asks for one before it is sent. Production has
 * no row in this table (deploy log: the Production Line is not on `main`); staging has live scripts.
 *
 * Locks, for the migration transaction: ACCESS EXCLUSIVE on `wave_scripts` (reads of scripts wait too) and SHARE ROW EXCLUSIVE on
 * `wave_concepts` (only writes wait). `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL, so a blocked migration
 * fails instead of holding every later query behind it. Measured times: docs/reviews/staging-walk-script-concept-migration.md.
 *
 * Staging walk, part 2: a script names ONE concept. The foreign key is over wave, market AND concept (the unique key it needs is on
 * `wave_concepts` since PL-2.3), so the database itself refuses a concept of another market, wave or agency. RESTRICT: a concept that
 * a script uses, archived scripts included, cannot be deleted; the service says so first, with the number.
 *
 * down(): drops the foreign key, the index and the column: which script had which concept is lost (sent versions keep their own copy).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->patient();
        $this->keepingLiveNumbers(static function (): void {
            Schema::table('wave_scripts', function (Blueprint $table): void {
                $table->unsignedBigInteger('concept_id')->nullable();
                $table->foreign(['wave_id', 'market_id', 'concept_id'], 'fk_wave_scripts_concept')
                    ->references(['wave_id', 'market_id', 'id'])->on('wave_concepts')->restrictOnDelete();
                $table->index('concept_id', 'idx_wave_scripts_concept_id');
            });
        });
    }

    public function down(): void
    {
        $this->patient();
        $sqlite = DB::getDriverName() === 'sqlite';   // SQLite drops a foreign key by its columns (the table is rebuilt)
        $this->keepingLiveNumbers(static function () use ($sqlite): void {
            Schema::table('wave_scripts', function (Blueprint $table) use ($sqlite): void {
                $table->dropForeign($sqlite ? ['wave_id', 'market_id', 'concept_id'] : 'fk_wave_scripts_concept');
                $table->dropIndex('idx_wave_scripts_concept_id');
                $table->dropColumn('concept_id');
            });
        });
    }

    /** SQLite rebuilds a table to add or drop a foreign key and loses the condition of a partial index: take it away first, put it back after. */
    private function keepingLiveNumbers(Closure $change): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $change();

            return;
        }
        DB::statement('DROP INDEX unique_wave_scripts_live_wave_creator_number');
        $change();
        DB::statement('CREATE UNIQUE INDEX unique_wave_scripts_live_wave_creator_number ON wave_scripts (wave_id, creator_id, number) WHERE archived_at IS NULL');
    }

    private function patient(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
    }
};
