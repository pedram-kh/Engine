<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on `agencies` and `users`
 * for the migration transaction (milliseconds): writes wait, reads do not. `SET LOCAL lock_timeout = '5s'` is the first statement on
 * PostgreSQL. Schema only: NO LIMIT IS WRITTEN HERE (ruling Q2 of 2026-12-13); until a platform admin sets one, no AI run is allowed.
 *
 * PL-9.1 (docs/reviews/pl-9-plan.md §4): the spending limits that hold NOW. `scope`: `platform` (all agencies, per month),
 * `agency_default` (each agency without its own amount, per month), `agency` (one agency's own amount, per month), `run` (one press of the
 * button). Amounts are MILLIONTHS OF A US DOLLAR: one run can cost less than a cent, so whole cents (the house rule) would round it away.
 *
 * down(): drops the table and so destroys its own rows (and only its own); no run is then allowed until limits are set again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('ai_limits', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 16);
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->bigInteger('amount_micros');
            $table->unsignedBigInteger('set_by_user_id')->nullable();
            $table->foreign('set_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });
        // One row per platform-wide scope, and one per agency. Both engines know partial unique indexes.
        DB::statement('CREATE UNIQUE INDEX uq_ai_limits_scope ON ai_limits (scope) WHERE agency_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX uq_ai_limits_agency ON ai_limits (agency_id) WHERE agency_id IS NOT NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_limits ADD CONSTRAINT chk_ai_limits_scope CHECK (scope IN ('platform', 'agency_default', 'agency', 'run'))");
            DB::statement("ALTER TABLE ai_limits ADD CONSTRAINT chk_ai_limits_agency CHECK ((scope = 'agency') = (agency_id IS NOT NULL))");
            DB::statement('ALTER TABLE ai_limits ADD CONSTRAINT chk_ai_limits_amount CHECK (amount_micros >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_limits');
    }
};
