<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `editing_jobs`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-7.2 (plan §1.2): one ad slot per hook of an editing job's script version, made lazily on the first read of the job's ads. `hook_key` is the hook's ref inside the frozen version (stable across versions). `code` (the hook's letter) and `spec_hash` / `changed_since_upload` (plan §1.4: a changed hook keeps its ad and is marked) follow the footage slots. `current_version_id` gets its foreign key in the next migration (the versions table must exist first). `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('editing_ads', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('job_id');
            $table->foreign('job_id')->references('id')->on('editing_jobs')->restrictOnDelete();
            $table->string('hook_key', 40);
            $table->unsignedSmallInteger('position');
            $table->string('code', 8)->nullable();
            $table->string('spec_hash', 40);
            $table->boolean('changed_since_upload')->default(false);
            $table->string('state', 20)->default('empty');
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->unique(['job_id', 'hook_key'], 'uq_editing_ads_job_hook');
            $table->index(['job_id', 'state'], 'idx_editing_ads_job_state');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE editing_ads ADD CONSTRAINT chk_editing_ads_state CHECK (state IN ('empty', 'uploaded', 'in_review', 'changes_requested', 'approved', 'retired'))");
            DB::statement('ALTER TABLE editing_ads ADD CONSTRAINT chk_editing_ads_retired CHECK ((state = \'retired\') = (retired_at IS NOT NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('editing_ads');
    }
};
