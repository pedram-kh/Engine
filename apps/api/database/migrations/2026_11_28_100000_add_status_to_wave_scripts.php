<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data (no production database has `wave_scripts`: the first merge of `pl` creates it).
 * One column with a constant default (metadata-only on PostgreSQL 11+, no table rewrite) and one CHECK added `NOT VALID`,
 * then VALIDATEd (SHARE UPDATE EXCLUSIVE). No row is read, written or backfilled. The brief ACCESS EXCLUSIVE lock on
 * `wave_scripts` for the ADD COLUMN is bounded by `SET LOCAL lock_timeout = '5s'`.
 *
 * PL-3.3 (M1): the review status of a script. Written by one service only (ScriptStatusService); a status move never
 * moves `revision`. docs/reviews/pl-3-3-migration-rehearsal.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('wave_scripts', function (Blueprint $table): void {
            $table->string('status', 20)->default('draft');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE wave_scripts ADD CONSTRAINT chk_wave_scripts_status CHECK (status IN ('draft', 'internal_review', 'client_review', 'changes_requested', 'approved')) NOT VALID");
            DB::statement('ALTER TABLE wave_scripts VALIDATE CONSTRAINT chk_wave_scripts_status');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_scripts DROP CONSTRAINT IF EXISTS chk_wave_scripts_status');
        }
        Schema::table('wave_scripts', function (Blueprint $table): void {
            $table->dropColumn('status');
        });
    }
};
