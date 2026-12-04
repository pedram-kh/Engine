<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: LOW, and it is the only change to an EXISTING table (`handoff_brief_reminders`; production rows: not read, the table may hold some). The new CHECK allows every value the old one allowed plus three, so no row can fail it. Order: ADD the new constraint NOT VALID (no scan), VALIDATE it (the scan, SHARE UPDATE EXCLUSIVE), then DROP the old one. All three run in this migration's ONE transaction, so the ACCESS EXCLUSIVE lock taken by the first statement is held until the commit, validate scan included: reads and writes of this table wait for it. The table holds a handful of rows per brief (measured 3.6 ms on an empty one); it is not a big table. Between the add and the drop both constraints exist and both pass.
 * `SET LOCAL lock_timeout = '5s'`; schema only, no data written. docs/reviews/pl-6-3-migration-rehearsal.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;   // sqlite carries no CHECK on this table (the PostgreSQL-only constraint of the create migration).
        }

        DB::statement("ALTER TABLE handoff_brief_reminders ADD CONSTRAINT chk_handoff_brief_reminders_kind_v2 CHECK (kind IN ('ack_before', 'film_before', 'upload_before', 'ack_overdue', 'agency_ack_overdue', 'film_passed', 'upload_passed', 'agency_upload_passed')) NOT VALID");
        DB::statement('ALTER TABLE handoff_brief_reminders VALIDATE CONSTRAINT chk_handoff_brief_reminders_kind_v2');
        DB::statement('ALTER TABLE handoff_brief_reminders DROP CONSTRAINT chk_handoff_brief_reminders_kind');
    }

    /** Fails on purpose when a `*_passed` row exists: the old constraint could not hold it (nothing is deleted by a rollback). */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement("ALTER TABLE handoff_brief_reminders ADD CONSTRAINT chk_handoff_brief_reminders_kind CHECK (kind IN ('ack_before', 'film_before', 'upload_before', 'ack_overdue', 'agency_ack_overdue')) NOT VALID");
        DB::statement('ALTER TABLE handoff_brief_reminders VALIDATE CONSTRAINT chk_handoff_brief_reminders_kind');
        DB::statement('ALTER TABLE handoff_brief_reminders DROP CONSTRAINT chk_handoff_brief_reminders_kind_v2');
    }
};
