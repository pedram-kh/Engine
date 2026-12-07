<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. The table `brand_client_files` was created by PL-6X.2 (2026_12_07_100002) and is NEW with this sprint:
 * it holds no production data. ONE NEW nullable column `note` (up to 500 characters; a free-text note the client typed for the agency when it
 * sent the file). No default, no backfill, no data written: on PostgreSQL adding a nullable column without a default is a catalog change only
 * (no table rewrite). Locks: ACCESS EXCLUSIVE on `brand_client_files` for the ALTER, in ONE transaction, with `SET LOCAL lock_timeout = '5s'` as
 * the first statement. PL-6X.2 walk ruling A3 (2026-12-07). The note STAYS with the file when its uploader is erased (like the file name,
 * ruling 13); it is in the erasure registry's kept free-text list. `down()` drops the column and so destroys the notes (and only them).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('brand_client_files', function (Blueprint $table): void {
            $table->string('note', 500)->nullable()->after('file_request_id');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('brand_client_files', function (Blueprint $table): void {
            $table->dropColumn('note');
        });
    }
};
