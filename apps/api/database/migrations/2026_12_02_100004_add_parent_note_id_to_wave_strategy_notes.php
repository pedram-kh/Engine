<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NULLABLE column, one foreign key to the same table and one index on
 * `wave_strategy_notes`. ADD COLUMN takes an ACCESS EXCLUSIVE lock on that table for the migration transaction (a column without a
 * default is a catalogue change, milliseconds); the table exists only on the `pl` branch and is empty in production when it is
 * first created. No row is read, written or backfilled; every existing note keeps `parent_note_id` NULL.
 * `SET LOCAL lock_timeout = '5s'` bounds any wait. docs/reviews/pl-5-1-migration-rehearsal.md has the measured locks.
 *
 * PL-5.1 (S1, ruling 12): a reply to an internal note (agency only), one level deep (the service refuses a reply to a reply).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('wave_strategy_notes', function (Blueprint $table): void {
            $table->unsignedBigInteger('parent_note_id')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_strategy_notes ADD CONSTRAINT fk_wave_strategy_notes_parent FOREIGN KEY (parent_note_id) REFERENCES wave_strategy_notes (id) ON DELETE CASCADE NOT VALID');
            DB::statement('ALTER TABLE wave_strategy_notes VALIDATE CONSTRAINT fk_wave_strategy_notes_parent');
        } else {
            Schema::table('wave_strategy_notes', function (Blueprint $table): void {
                $table->foreign('parent_note_id', 'fk_wave_strategy_notes_parent')->references('id')->on('wave_strategy_notes')->cascadeOnDelete();
            });
        }

        Schema::table('wave_strategy_notes', function (Blueprint $table): void {
            $table->index('parent_note_id', 'idx_wave_strategy_notes_parent');
        });
    }

    public function down(): void
    {
        Schema::table('wave_strategy_notes', function (Blueprint $table): void {
            $table->dropIndex('idx_wave_strategy_notes_parent');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_strategy_notes DROP CONSTRAINT IF EXISTS fk_wave_strategy_notes_parent');
        }
        Schema::table('wave_strategy_notes', function (Blueprint $table): void {
            if (DB::getDriverName() !== 'pgsql') {
                $table->dropForeign('fk_wave_strategy_notes_parent');
            }
            $table->dropColumn('parent_note_id');
        });
    }
};
