<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table; no existing table is altered, no row moves, no data command.
 * Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies` and `brands` for the migration transaction (milliseconds; they
 * block writes to those two tables, not reads). `SET LOCAL lock_timeout = '5s'`. docs/reviews/pl-4-1-migration-rehearsal.md.
 *
 * PL-4.1 (S3): the portal address of a brand. One row per brand, created when the first client person is added. `public_key`
 * is the random, unguessable part of the shareable address (16 base32 characters, 80 bits); it carries no brand id, ulid,
 * slug or name. The `brands` table is not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('brand_portals', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('brand_id')->unique();
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();

            $table->char('public_key', 16)->unique();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_portals');
    }
};
