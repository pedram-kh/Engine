<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One nullable column on `waves` (metadata-only; existing waves keep NULL) and a
 * foreign key to `waves` itself, added `NOT VALID` then VALIDATEd (a scan of `waves`, a small table). Brief ACCESS
 * EXCLUSIVE for the ADD COLUMN, bounded by `SET LOCAL lock_timeout = '5s'`. docs/reviews/pl-3-3-migration-rehearsal.md.
 *
 * PL-3.3 (M5): `created_from_wave_id`, for reference only ("Copied from Wave 7"). Nothing reads it for logic, and nothing in
 * the new wave points at a row of the old one. SET NULL if the source row is ever removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE waves ADD COLUMN created_from_wave_id bigint NULL');
            DB::statement('ALTER TABLE waves ADD CONSTRAINT fk_waves_created_from FOREIGN KEY (created_from_wave_id) REFERENCES waves (id) ON DELETE SET NULL NOT VALID');
            DB::statement('ALTER TABLE waves VALIDATE CONSTRAINT fk_waves_created_from');

            return;
        }

        // sqlite (the test database): a plain column. Adding a foreign key there rebuilds the table and loses the partial unique
        // index `unique_waves_campaign_id`, which the wave tests rely on; the real constraint is the Postgres one above.
        Schema::table('waves', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_from_wave_id')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE waves DROP CONSTRAINT IF EXISTS fk_waves_created_from');
        }
        Schema::table('waves', function (Blueprint $table): void {
            $table->dropColumn('created_from_wave_id');
        });
    }
};
