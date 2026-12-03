<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table (one brief per wave creator); no existing table is altered.
 * Foreign keys take short SHARE ROW EXCLUSIVE locks on the referenced tables; `SET LOCAL lock_timeout = '5s'`; no data written.
 * docs/reviews/pl-6-2-migration-rehearsal.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('handoff_briefs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();

            $table->unsignedBigInteger('wave_creator_id')->unique();
            $table->foreign('wave_creator_id')->references('id')->on('wave_creators')->restrictOnDelete();

            $table->unsignedBigInteger('assignment_id')->unique();
            $table->foreign('assignment_id')->references('id')->on('campaign_assignments')->restrictOnDelete();

            $table->unsignedBigInteger('creator_id');
            $table->foreign('creator_id')->references('id')->on('creators')->restrictOnDelete();

            $table->unsignedSmallInteger('current_version')->default(1);
            $table->timestamp('sent_at');
            $table->unsignedBigInteger('sent_by_user_id')->nullable();
            $table->foreign('sent_by_user_id')->references('id')->on('users')->nullOnDelete();

            $table->timestamp('viewed_at')->nullable();
            $table->unsignedSmallInteger('viewed_version')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->text('decline_reason')->nullable();

            $table->date('ack_due_on');
            $table->date('film_due_on');
            $table->date('upload_due_on');
            $table->timestamp('dates_changed_at')->nullable();

            $table->timestamps();

            $table->index('creator_id', 'idx_handoff_briefs_creator_id');
            $table->index('wave_id', 'idx_handoff_briefs_wave_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE handoff_briefs ADD CONSTRAINT chk_handoff_briefs_decline_pair CHECK ((declined_at IS NULL) = (decline_reason IS NULL))');
            DB::statement('ALTER TABLE handoff_briefs ADD CONSTRAINT chk_handoff_briefs_reason_length CHECK (decline_reason IS NULL OR char_length(decline_reason) <= 1000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('handoff_briefs');
    }
};
