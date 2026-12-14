<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. New, empty, nullable columns, wider rules and one index on `ai_runs` and `ai_drafts`, two tables that have a row only on
 * local machines (the flag `ai_enabled` was never on anywhere else). The new foreign keys take a SHARE ROW EXCLUSIVE lock on `wave_creators`,
 * `wave_scripts` and `wave_concepts` for the migration transaction (milliseconds): writes wait, reads do not. The new rules allow every value the
 * old ones allowed, so no row can fail them. `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data.
 *
 * PL-9.2 (plan §5.1): drafts of concepts, of scripts, and the translation of a script.
 *
 *   - `wave_creator_id`: the creator's place a script is drafted for. `script_id`: the script that exists already, or the one that is
 *     translated. `language`: the two letters of a translation. `concept_id` (run): the concept a script is written from.
 *   - A draft goes with its place: the creator's place or the script deleted, the draft is gone (CASCADE), so removing a creator or a script works
 *     as before PL-9. The run's line stays and points at nothing (NULL).
 *   - `uq_ai_runs_active`: one run that is going per place. Two people can ask for two creators, or two languages, at the same time. The place is
 *     written down once more as a word of ids (`place`, no foreign key): were the rule built on the keys above, removing two creators with a run
 *     going each would leave two rows with NULL in the same place, and the second removal would be refused.
 *
 * down(): takes the columns and their data away. It FAILS ON PURPOSE when a run or a draft of a new kind exists: the old rule could not hold it,
 * and a rollback deletes nothing (`ai:prune` or a person does).
 */
return new class extends Migration
{
    private const KINDS = "'usps', 'matrix', 'concepts', 'scripts', 'translation'";

    public function up(): void
    {
        $this->patient();
        // First: sqlite rebuilds a table to add a foreign key, and would lose an index that has a condition.
        DB::statement('DROP INDEX uq_ai_runs_active');

        Schema::table('ai_runs', function (Blueprint $table): void {
            $table->unsignedBigInteger('wave_creator_id')->nullable();
            $table->foreign('wave_creator_id')->references('id')->on('wave_creators')->nullOnDelete();
            $table->unsignedBigInteger('script_id')->nullable();
            $table->foreign('script_id')->references('id')->on('wave_scripts')->nullOnDelete();
            $table->unsignedBigInteger('concept_id')->nullable();
            $table->foreign('concept_id')->references('id')->on('wave_concepts')->nullOnDelete();
            $table->char('language', 2)->nullable();
            $table->string('place', 60)->nullable();
            $table->index('wave_creator_id', 'idx_ai_runs_wave_creator');
            $table->index('script_id', 'idx_ai_runs_script');
            $table->index('concept_id', 'idx_ai_runs_concept');
        });
        Schema::table('ai_drafts', function (Blueprint $table): void {
            $table->unsignedBigInteger('wave_creator_id')->nullable();
            $table->foreign('wave_creator_id')->references('id')->on('wave_creators')->cascadeOnDelete();
            $table->unsignedBigInteger('script_id')->nullable();
            $table->foreign('script_id')->references('id')->on('wave_scripts')->cascadeOnDelete();
            $table->char('language', 2)->nullable();
            $table->unsignedBigInteger('became_concept_id')->nullable();
            $table->foreign('became_concept_id')->references('id')->on('wave_concepts')->nullOnDelete();
            $table->unsignedBigInteger('became_script_id')->nullable();
            $table->foreign('became_script_id')->references('id')->on('wave_scripts')->nullOnDelete();
            $table->index('wave_creator_id', 'idx_ai_drafts_wave_creator');
            $table->index('script_id', 'idx_ai_drafts_script');
            $table->index('became_concept_id', 'idx_ai_drafts_became_concept');
            $table->index('became_script_id', 'idx_ai_drafts_became_script');
        });

        DB::statement("CREATE UNIQUE INDEX uq_ai_runs_active ON ai_runs (wave_id, kind, coalesce(market_id, 0), coalesce(place, '')) WHERE state IN ('asked', 'running')");
        if (DB::getDriverName() === 'pgsql') {
            foreach (['ai_runs', 'ai_drafts'] as $table) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_{$table}_kind_v2 CHECK (kind IN (".self::KINDS.')) NOT VALID');
                DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT chk_{$table}_kind_v2");
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT chk_{$table}_kind");
            }
            DB::statement("ALTER TABLE ai_drafts ADD CONSTRAINT chk_ai_drafts_place CHECK ((kind <> 'concepts' OR (persona_id IS NOT NULL AND market_id IS NOT NULL)) AND (kind <> 'scripts' OR wave_creator_id IS NOT NULL) AND (kind <> 'translation' OR (script_id IS NOT NULL AND language IS NOT NULL)))");
        }
    }

    public function down(): void
    {
        $this->patient();
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_drafts DROP CONSTRAINT chk_ai_drafts_place');
            foreach (['ai_drafts', 'ai_runs'] as $table) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_{$table}_kind CHECK (kind IN ('usps', 'matrix')) NOT VALID");
                DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT chk_{$table}_kind");
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT chk_{$table}_kind_v2");
            }
        }
        DB::statement('DROP INDEX uq_ai_runs_active');

        Schema::table('ai_drafts', function (Blueprint $table): void {
            $table->dropIndex('idx_ai_drafts_wave_creator');
            $table->dropIndex('idx_ai_drafts_script');
            $table->dropIndex('idx_ai_drafts_became_concept');
            $table->dropIndex('idx_ai_drafts_became_script');
            $table->dropForeign(['wave_creator_id']);
            $table->dropForeign(['script_id']);
            $table->dropForeign(['became_concept_id']);
            $table->dropForeign(['became_script_id']);
            $table->dropColumn(['wave_creator_id', 'script_id', 'language', 'became_concept_id', 'became_script_id']);
        });
        Schema::table('ai_runs', function (Blueprint $table): void {
            $table->dropIndex('idx_ai_runs_wave_creator');
            $table->dropIndex('idx_ai_runs_script');
            $table->dropIndex('idx_ai_runs_concept');
            $table->dropForeign(['wave_creator_id']);
            $table->dropForeign(['script_id']);
            $table->dropForeign(['concept_id']);
            $table->dropColumn(['wave_creator_id', 'script_id', 'concept_id', 'language', 'place']);
        });
        DB::statement("CREATE UNIQUE INDEX uq_ai_runs_active ON ai_runs (wave_id, kind, coalesce(market_id, 0)) WHERE state IN ('asked', 'running')");
    }

    private function patient(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
    }
};
