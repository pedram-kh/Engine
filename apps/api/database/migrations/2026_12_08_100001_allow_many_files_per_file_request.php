<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. `brand_client_files` was created by PL-6X.2 (2026_12_07_100002) and is NEW with this sprint: it holds no
 * production data. The table allowed ONE file per request (`unique_bcf_request` on `file_request_id`). Walk ruling A4 (2026-12-07): a request takes
 * SEVERAL files. The unique index is dropped and a plain index on the same column takes its place (lookups by request stay fast). No column is added or
 * changed, no row is read, written or moved; nothing that was allowed is refused afterwards, and every existing row stays valid. Locks: ACCESS EXCLUSIVE
 * on `brand_client_files` for the DROP and the index build (the table is small and new), in ONE transaction, with `SET LOCAL lock_timeout = '5s'` first.
 * `down()` restores the unique index and so REFUSES (by the database, not silently) when a request already has two files: remove the extra links first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('brand_client_files', function (Blueprint $table): void {
            $table->dropUnique('unique_bcf_request');
        });
        Schema::table('brand_client_files', function (Blueprint $table): void {
            $table->index('file_request_id', 'idx_bcf_request');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('brand_client_files', function (Blueprint $table): void {
            $table->dropIndex('idx_bcf_request');
        });
        Schema::table('brand_client_files', function (Blueprint $table): void {
            $table->unique('file_request_id', 'unique_bcf_request');
        });
    }
};
