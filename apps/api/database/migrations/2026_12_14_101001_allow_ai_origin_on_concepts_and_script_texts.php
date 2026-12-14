<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: LOW. The one change of PL-9.2 to tables that hold people's work on staging: `wave_concepts`, `wave_script_hook_texts` and
 * `wave_script_line_texts` (production has none of the three: they arrive with the first merge of `pl`). No row is read into the code, written
 * or changed. The rule "where a text came from" allows `ai` beside `manual`; every row that passed the old rule passes the new one. Order: ADD the
 * new rule NOT VALID (no scan), VALIDATE it (the scan), DROP the old one, in this migration's one transaction, so reads and writes of each table
 * wait until the commit. They are small tables (one row per concept, per text and language). `SET LOCAL lock_timeout = '5s'`; schema only.
 *
 * PL-9.2 (plan §5.3): a text that came from an accepted AI draft carries the mark `ai`.
 *
 * down(): puts the old rule back. It FAILS ON PURPOSE when a row with `ai` exists: a rollback changes and deletes no text.
 */
return new class extends Migration
{
    private const TABLES = ['wave_concepts', 'wave_script_hook_texts', 'wave_script_line_texts'];

    public function up(): void
    {
        $this->replace('', '_v2', "'manual', 'ai'");
    }

    public function down(): void
    {
        $this->replace('_v2', '', "'manual'");
    }

    private function replace(string $old, string $new, string $values): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;   // sqlite carries no CHECK on these tables (the PostgreSQL-only constraints of the create migrations)
        }
        DB::statement("SET LOCAL lock_timeout = '5s'");
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_{$table}_origin{$new} CHECK (origin IN ({$values})) NOT VALID");
            DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT chk_{$table}_origin{$new}");
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT chk_{$table}_origin{$old}");
        }
    }
};
