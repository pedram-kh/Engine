<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: LOW, a change to an EXISTING table (`footage_clips`; production rows: not read). The new CHECK allows every value the old one
 * allowed plus `m4a`, `mp3`, `wav` (audio on a hook or line slot, PL-6X.1). Order: ADD the new CHECK NOT VALID (ACCESS EXCLUSIVE for a few milliseconds,
 * no scan), VALIDATE it (SHARE UPDATE EXCLUSIVE: reads and writes go on), DROP the old one (ACCESS EXCLUSIVE, milliseconds).
 * `SET LOCAL lock_timeout = '5s'` first; schema only, no data written. The pattern of `2026_12_04_100003`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;   // sqlite carries no CHECK on this table.
        }

        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement("ALTER TABLE footage_clips ADD CONSTRAINT chk_footage_clips_container_v2 CHECK (container IS NULL OR container IN ('mp4', 'mov', 'm4a', 'mp3', 'wav')) NOT VALID");
        DB::statement('ALTER TABLE footage_clips VALIDATE CONSTRAINT chk_footage_clips_container_v2');
        DB::statement('ALTER TABLE footage_clips DROP CONSTRAINT chk_footage_clips_container');
    }

    /** Fails on purpose when an audio clip exists: the old constraint could not hold it (nothing is deleted by a rollback). */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement("ALTER TABLE footage_clips ADD CONSTRAINT chk_footage_clips_container CHECK (container IS NULL OR container IN ('mp4', 'mov')) NOT VALID");
        DB::statement('ALTER TABLE footage_clips VALIDATE CONSTRAINT chk_footage_clips_container');
        DB::statement('ALTER TABLE footage_clips DROP CONSTRAINT chk_footage_clips_container_v2');
    }
};
