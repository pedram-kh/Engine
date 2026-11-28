<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data (no production database has `wave_strategy_notes`: the first merge of `pl` creates
 * it). A nullable column (metadata-only), a composite foreign key added `NOT VALID` then VALIDATEd (SHARE ROW EXCLUSIVE on
 * `wave_scripts`; SHARE UPDATE EXCLUSIVE on the notes), one CHECK and one index on a small table. No row is read, written
 * or backfilled; existing notes keep `script_id` NULL (the market-level thread). `SET LOCAL lock_timeout = '5s'`.
 *
 * PL-3.3 (M4): a note can belong to ONE script (the per-script internal thread). Deleting the script deletes its notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('wave_strategy_notes', function (Blueprint $table): void {
            $table->unsignedBigInteger('script_id')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_strategy_notes ADD CONSTRAINT fk_wave_strategy_notes_script FOREIGN KEY (wave_id, market_id, script_id) REFERENCES wave_scripts (wave_id, market_id, id) ON DELETE CASCADE NOT VALID');
            DB::statement('ALTER TABLE wave_strategy_notes VALIDATE CONSTRAINT fk_wave_strategy_notes_script');
            DB::statement("ALTER TABLE wave_strategy_notes ADD CONSTRAINT chk_wave_strategy_notes_script CHECK (script_id IS NULL OR (step = 'scripts' AND market_id IS NOT NULL))");
        } else {
            Schema::table('wave_strategy_notes', function (Blueprint $table): void {
                $table->foreign(['wave_id', 'market_id', 'script_id'], 'fk_wave_strategy_notes_script')
                    ->references(['wave_id', 'market_id', 'id'])->on('wave_scripts')->cascadeOnDelete();
            });
        }

        Schema::table('wave_strategy_notes', function (Blueprint $table): void {
            $table->index(['wave_id', 'step', 'market_id', 'script_id', 'created_at', 'id'], 'idx_wave_strategy_notes_script_thread');
        });
    }

    public function down(): void
    {
        Schema::table('wave_strategy_notes', function (Blueprint $table): void {
            $table->dropIndex('idx_wave_strategy_notes_script_thread');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_strategy_notes DROP CONSTRAINT IF EXISTS chk_wave_strategy_notes_script');
            DB::statement('ALTER TABLE wave_strategy_notes DROP CONSTRAINT IF EXISTS fk_wave_strategy_notes_script');
        }
        Schema::table('wave_strategy_notes', function (Blueprint $table): void {
            // sqlite rebuilds the table once: the foreign key and the column go in the same call.
            if (DB::getDriverName() !== 'pgsql') {
                $table->dropForeign(['wave_id', 'market_id', 'script_id']);
            }
            $table->dropColumn('script_id');
        });
    }
};
