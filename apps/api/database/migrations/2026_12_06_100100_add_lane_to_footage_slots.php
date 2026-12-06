<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. `footage_slots` was created on branch pl by PL-6.3 and holds no production or staging data (only throwaway walk
 * databases, which are re-seeded). ONE NEW column `lane` (`video` or `voice`), NOT NULL with default 'video' (a constant default: no table
 * rewrite on PostgreSQL 11 and later), and the unique key `(submission_id, script_id, kind, ref)` becomes `(..., lane)`: a hook or a line
 * block holds one video row and one voice row. Locks: ACCESS EXCLUSIVE on `footage_slots` for the ALTERs and the index build, in ONE
 * transaction, with `SET LOCAL lock_timeout = '5s'` as the first statement. No data is written or moved. B-roll is video only (CHECK).
 * PL-6X.1 ruling A1; docs/reviews/pl-6x-1-a1-design.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('footage_slots', function (Blueprint $table): void {
            $table->string('lane', 5)->default('video')->after('ref');
        });
        Schema::table('footage_slots', function (Blueprint $table): void {
            $table->dropUnique('uq_footage_slots_ref');
            $table->unique(['submission_id', 'script_id', 'kind', 'ref', 'lane'], 'uq_footage_slots_ref_lane');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE footage_slots ADD CONSTRAINT chk_footage_slots_lane CHECK (lane IN ('video', 'voice'))");
            DB::statement("ALTER TABLE footage_slots ADD CONSTRAINT chk_footage_slots_broll_video CHECK (NOT (kind = 'broll' AND lane = 'voice'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE footage_slots DROP CONSTRAINT IF EXISTS chk_footage_slots_broll_video');
            DB::statement('ALTER TABLE footage_slots DROP CONSTRAINT IF EXISTS chk_footage_slots_lane');
        }

        // Down is for a throwaway database: a voice row has no place in the old shape, so it must be gone first or the old key refuses.
        Schema::table('footage_slots', function (Blueprint $table): void {
            $table->dropUnique('uq_footage_slots_ref_lane');
            $table->unique(['submission_id', 'script_id', 'kind', 'ref'], 'uq_footage_slots_ref');
        });
        Schema::table('footage_slots', function (Blueprint $table): void {
            $table->dropColumn('lane');
        });
    }
};
