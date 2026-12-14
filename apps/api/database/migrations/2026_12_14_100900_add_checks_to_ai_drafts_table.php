<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. One new, empty, nullable column on `ai_drafts`, a table that has no row anywhere but on local machines (the flag
 * `ai_enabled` was never on). On PostgreSQL this takes an ACCESS EXCLUSIVE lock on that table for a moment and rewrites nothing.
 * `SET LOCAL lock_timeout = '5s'` is the first statement; schema only, no data.
 *
 * PL-9.1 walk, fix F6: `checks` holds what a draft is checked AGAINST, worked out when the model answered. For an internal code ("U2"): the
 * codes that stand in the brand's own texts, and so are no mistake. Deleted together with the draft's text.
 *
 * down(): drops the column, and only its own data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
        Schema::table('ai_drafts', function (Blueprint $table): void {
            $table->json('checks')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
        Schema::table('ai_drafts', function (Blueprint $table): void {
            $table->dropColumn('checks');
        });
    }
};
