<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `waves`,
 * `wave_markets`, `wave_usps`, `wave_personas`, `wave_matrix_cells` and `users` for the migration transaction (milliseconds): writes wait,
 * reads do not. `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data.
 *
 * PL-9.1 (plan §5.1): one proposed text (one USP, or one cell of the matrix) that waits for a person. It is NOT in the live tables, so the
 * client's portal cannot show it. `content` becomes NULL 90 days after the decision (or after it was written, when nobody decided).
 *
 *   - A matrix draft belongs to its USP and persona: when one of them is deleted the draft goes too (CASCADE), so deleting a USP, a persona
 *     or a market works exactly as before PL-9.
 *   - `became_usp_id` / `became_cell_id`: what an accepted draft became, NULL once that is deleted.
 *
 * down(): drops the table and so destroys its own rows (and only its own); accepted texts stay, they live in the live tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('ai_drafts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('run_id');
            $table->foreign('run_id')->references('id')->on('ai_runs')->cascadeOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();
            $table->unsignedBigInteger('market_id')->nullable();
            $table->foreign('market_id')->references('id')->on('wave_markets')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->unsignedBigInteger('usp_id')->nullable();
            $table->foreign('usp_id')->references('id')->on('wave_usps')->cascadeOnDelete();
            $table->unsignedBigInteger('persona_id')->nullable();
            $table->foreign('persona_id')->references('id')->on('wave_personas')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->json('content')->nullable();
            $table->timestamp('edited_at')->nullable();

            $table->string('state', 16);
            $table->unsignedBigInteger('decided_by_user_id')->nullable();
            $table->foreign('decided_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('became_usp_id')->nullable();
            $table->foreign('became_usp_id')->references('id')->on('wave_usps')->nullOnDelete();
            $table->unsignedBigInteger('became_cell_id')->nullable();
            $table->foreign('became_cell_id')->references('id')->on('wave_matrix_cells')->nullOnDelete();
            $table->timestamps();

            $table->index(['wave_id', 'kind', 'market_id', 'state'], 'idx_ai_drafts_wave_kind');
            $table->index('run_id', 'idx_ai_drafts_run');
            $table->index('usp_id', 'idx_ai_drafts_usp');
            $table->index('persona_id', 'idx_ai_drafts_persona');
            $table->index('became_usp_id', 'idx_ai_drafts_became_usp');
            $table->index('became_cell_id', 'idx_ai_drafts_became_cell');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_drafts ADD CONSTRAINT chk_ai_drafts_kind CHECK (kind IN ('usps', 'matrix'))");
            DB::statement("ALTER TABLE ai_drafts ADD CONSTRAINT chk_ai_drafts_state CHECK (state IN ('proposed', 'accepted', 'accepted_edited', 'thrown_away', 'replaced', 'expired'))");
            DB::statement("ALTER TABLE ai_drafts ADD CONSTRAINT chk_ai_drafts_cell CHECK ((kind = 'matrix') = (usp_id IS NOT NULL AND persona_id IS NOT NULL AND market_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_drafts');
    }
};
