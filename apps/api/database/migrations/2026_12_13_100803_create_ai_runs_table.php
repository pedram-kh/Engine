<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands`,
 * `waves`, `wave_markets`, `users` and `brand_files` for the migration transaction (milliseconds): writes wait, reads do not.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data.
 *
 * PL-9.1 (plan §5.1, ruling Q8): the log of AI runs. It NEVER holds the text that was sent: `sent_fields` is field name => number of
 * characters. `basis_hash` is a fingerprint of the USPs (and personas) the run was written for, so a draft can say "changed since".
 * `set_aside_micros` is the highest possible cost kept back while the run is going, `cost_micros` the real one (millionths of a US dollar).
 *
 *   - `uq_ai_runs_active`: at most one run that is going per wave, kind and market. The second person who presses gets that one.
 *   - A market, a person or a file that goes away leaves the run (NULL): nothing here stops what worked before PL-9.
 *
 * down(): drops the table and so destroys its own rows (and only its own). `ai_drafts` goes first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('ai_runs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();
            $table->unsignedBigInteger('market_id')->nullable();
            $table->foreign('market_id')->references('id')->on('wave_markets')->nullOnDelete();
            $table->string('kind', 16);
            $table->string('state', 10);
            $table->string('failure_code', 40)->nullable();

            $table->unsignedBigInteger('asked_by_user_id')->nullable();
            $table->foreign('asked_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('asked_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();

            $table->string('provider', 16);
            $table->string('model', 64)->nullable();
            $table->unsignedSmallInteger('instructions_version');
            $table->json('sent_fields')->nullable();
            $table->unsignedBigInteger('brand_file_id')->nullable();
            $table->foreign('brand_file_id')->references('id')->on('brand_files')->nullOnDelete();
            $table->char('basis_hash', 64)->nullable();

            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('usage_month', 7)->nullable();
            $table->bigInteger('set_aside_micros')->default(0);
            $table->bigInteger('cost_micros')->default(0);
            $table->timestamps();

            $table->index(['wave_id', 'kind', 'market_id', 'id'], 'idx_ai_runs_wave_kind');
            $table->index(['state', 'asked_at'], 'idx_ai_runs_state_asked');
            $table->index(['agency_id', 'id'], 'idx_ai_runs_agency');
        });
        DB::statement("CREATE UNIQUE INDEX uq_ai_runs_active ON ai_runs (wave_id, kind, coalesce(market_id, 0)) WHERE state IN ('asked', 'running')");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_runs ADD CONSTRAINT chk_ai_runs_kind CHECK (kind IN ('usps', 'matrix'))");
            DB::statement("ALTER TABLE ai_runs ADD CONSTRAINT chk_ai_runs_state CHECK (state IN ('asked', 'running', 'done', 'failed', 'refused'))");
            DB::statement('ALTER TABLE ai_runs ADD CONSTRAINT chk_ai_runs_amounts CHECK (set_aside_micros >= 0 AND cost_micros >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_runs');
    }
};
