<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. TWO NEW NULLABLE columns on `brand_client_settings` (a table created by PL-6X.1 and empty or near-empty:
 * one row per brand that has set a booking link). `ALTER TABLE ... ADD COLUMN` with no default and no rewrite takes an ACCESS EXCLUSIVE lock on
 * that one table for milliseconds; `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL. No data is written or moved.
 * PL-6X.1 ruling A8: a brand may carry its own Meta partner ID and design contact e-mail; empty falls back to the agency's value.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('brand_client_settings', function (Blueprint $table): void {
            $table->string('meta_partner_id', 24)->nullable()->after('booking_url');
            $table->string('design_contact_email', 320)->nullable()->after('meta_partner_id');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('brand_client_settings', function (Blueprint $table): void {
            $table->dropColumn(['meta_partner_id', 'design_contact_email']);
        });
    }
};
