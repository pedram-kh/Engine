<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table (one row per reminder or alert sent; the unique key is the claim).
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

        Schema::create('handoff_brief_reminders', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('brief_id');
            $table->foreign('brief_id')->references('id')->on('handoff_briefs')->restrictOnDelete();

            $table->string('kind', 24);
            $table->date('due_on');
            $table->timestamp('sent_at');

            $table->unique(['brief_id', 'kind', 'due_on'], 'uq_handoff_brief_reminders');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE handoff_brief_reminders ADD CONSTRAINT chk_handoff_brief_reminders_kind CHECK (kind IN ('ack_before', 'film_before', 'upload_before', 'ack_overdue', 'agency_ack_overdue'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('handoff_brief_reminders');
    }
};
