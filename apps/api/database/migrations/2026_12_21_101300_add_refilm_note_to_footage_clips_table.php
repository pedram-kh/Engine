<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: two new, empty, nullable columns on `footage_clips` (catalog-only, no table rewrite). No row is read, written or
 * backfilled: a clip re-filmed before this cannot show its earlier clip or note (the file is gone already). Lock: ACCESS EXCLUSIVE on
 * `footage_clips` for the migration transaction. `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL.
 * Measured: docs/reviews/staging-walk-part-3-migrations.md.
 *
 * Staging walk, part 3 (C9, Q12): a clip the agency asked to RE-FILM is kept when the new one arrives, with the agency's note and when
 * it was asked, until the new clip is approved. Both columns stay NULL on every other clip.
 *
 * down(): the notes on kept clips are lost, and the kept clips themselves stay in the store with nothing that removes them (they are the
 * `superseded` rows with no `purge_after` and no `object_deleted_at`): give them a `purge_after` by hand after a rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->patient();
        Schema::table('footage_clips', function (Blueprint $table): void {
            $table->text('refilm_note')->nullable();
            $table->timestamp('refilm_asked_at')->nullable();
        });
    }

    public function down(): void
    {
        $this->patient();
        Schema::table('footage_clips', function (Blueprint $table): void {
            $table->dropColumn(['refilm_note', 'refilm_asked_at']);
        });
    }

    private function patient(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
    }
};
