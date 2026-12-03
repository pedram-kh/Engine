<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. Two NEW, EMPTY tables (what each send contained); no existing table is altered.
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

        Schema::create('handoff_brief_versions', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('brief_id');
            $table->foreign('brief_id')->references('id')->on('handoff_briefs')->restrictOnDelete();

            $table->unsignedSmallInteger('number');
            $table->string('kind', 10);
            $table->text('creator_notes')->nullable();
            $table->timestamp('sent_at');
            $table->unsignedBigInteger('sent_by_user_id')->nullable();
            $table->foreign('sent_by_user_id')->references('id')->on('users')->nullOnDelete();

            $table->unique(['brief_id', 'number'], 'uq_handoff_brief_versions_number');
        });

        Schema::create('handoff_brief_version_scripts', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('version_id');
            $table->foreign('version_id')->references('id')->on('handoff_brief_versions')->restrictOnDelete();

            $table->unsignedBigInteger('script_id');
            $table->foreign('script_id')->references('id')->on('wave_scripts')->restrictOnDelete();

            $table->unsignedBigInteger('script_version_id');
            $table->foreign('script_version_id')->references('id')->on('wave_script_versions')->restrictOnDelete();

            $table->unsignedSmallInteger('position');
            $table->boolean('changed')->default(false);

            $table->unique(['version_id', 'script_id'], 'uq_handoff_brief_version_scripts');
            $table->index('script_version_id', 'idx_handoff_bvs_script_version');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE handoff_brief_versions ADD CONSTRAINT chk_handoff_brief_versions_kind CHECK (kind IN ('send', 'update'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('handoff_brief_version_scripts');
        Schema::dropIfExists('handoff_brief_versions');
    }
};
