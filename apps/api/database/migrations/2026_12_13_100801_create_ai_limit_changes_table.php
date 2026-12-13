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
 * for the migration transaction (milliseconds). `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data.
 *
 * PL-9.1 (plan §5.1): every change of a spending limit, for the admin page: which limit, the old and the new amount (NULL: there was none /
 * it was taken away), the reason the platform admin typed, who and when. Rows are only ever added. The audit log holds the same change.
 *
 * down(): drops the table and so destroys its own rows (and only its own); the audit log keeps its entries.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('ai_limit_changes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('scope', 16);
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->bigInteger('old_micros')->nullable();
            $table->bigInteger('new_micros')->nullable();
            $table->text('reason');
            $table->unsignedBigInteger('changed_by_user_id')->nullable();
            $table->foreign('changed_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('created_at');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_limit_changes ADD CONSTRAINT chk_ai_limit_changes_scope CHECK (scope IN ('platform', 'agency_default', 'agency', 'run'))");
            DB::statement("ALTER TABLE ai_limit_changes ADD CONSTRAINT chk_ai_limit_changes_agency CHECK ((scope = 'agency') = (agency_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_limit_changes');
    }
};
