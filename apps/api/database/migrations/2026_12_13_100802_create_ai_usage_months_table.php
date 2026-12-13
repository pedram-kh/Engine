<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign key takes a SHARE ROW EXCLUSIVE lock on `agencies` for the
 * migration transaction (milliseconds). `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data.
 *
 * PL-9.1 (plan §4): what AI runs set aside and spent, per month (UTC, `2026-12`): one row for the platform (`agency_id` NULL) and one per
 * agency. THE ROW THAT IS LOCKED: every run locks the platform's row first and then its agency's, so two runs at once cannot pass a limit
 * together. Amounts are millionths of a US dollar (see `ai_limits`).
 *
 * down(): drops the table and so destroys its own rows (and only its own): the month's count is lost and starts at zero again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('ai_usage_months', function (Blueprint $table): void {
            $table->id();
            $table->string('month', 7);
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->bigInteger('reserved_micros')->default(0);
            $table->bigInteger('spent_micros')->default(0);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX uq_ai_usage_months_platform ON ai_usage_months (month) WHERE agency_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX uq_ai_usage_months_agency ON ai_usage_months (month, agency_id) WHERE agency_id IS NOT NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_usage_months ADD CONSTRAINT chk_ai_usage_months_amounts CHECK (reserved_micros >= 0 AND spent_micros >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_months');
    }
};
