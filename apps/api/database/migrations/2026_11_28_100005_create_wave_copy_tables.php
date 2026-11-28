<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. TWO NEW, EMPTY tables; no existing table is altered. Foreign keys take SHARE ROW
 * EXCLUSIVE locks on `agencies`, `waves`, `wave_markets`, `wave_concepts`, `wave_copies` for the migration transaction
 * (milliseconds). `SET LOCAL lock_timeout = '5s'`. docs/reviews/pl-3-3-migration-rehearsal.md.
 *
 * PL-3.3 (M6): the bookkeeping of a copy from a previous wave. `wave_copies` is one row per copy (state and image counts);
 * `wave_copy_images` is one work row per concept image still to be copied by the queued job (source keys, the reserved
 * target keys). No free text. The new wave's data rows never point at the source wave's rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_copies', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            // The NEW wave. One copy per wave.
            $table->unsignedBigInteger('wave_id')->unique();
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();

            $table->string('state', 10)->default('queued');
            $table->unsignedInteger('images_total')->default(0);
            $table->unsignedInteger('images_done')->default(0);
            $table->unsignedInteger('images_failed')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('agency_id', 'idx_wave_copies_agency_id');
        });

        Schema::create('wave_copy_images', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('copy_id');
            $table->foreign('copy_id')->references('id')->on('wave_copies')->cascadeOnDelete();

            $table->unsignedBigInteger('wave_id');
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('concept_id');
            $table->foreign(['wave_id', 'market_id', 'concept_id'], 'fk_wave_copy_images_concept')
                ->references(['wave_id', 'market_id', 'id'])->on('wave_concepts')->cascadeOnDelete();

            // The reserved identity of the NEW image row (created `ready` only after the objects are copied).
            $table->ulid('target_ulid')->unique();
            $table->string('target_storage_key', 255)->unique();
            $table->string('target_thumb_key', 255)->nullable()->unique();

            $table->string('source_storage_key', 255);
            $table->string('source_thumb_key', 255)->nullable();
            $table->string('original_filename', 255);
            $table->string('mime_type', 16)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedSmallInteger('position')->default(0);

            $table->string('state', 8)->default('todo');
            $table->string('error_code', 32)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();

            $table->index(['copy_id', 'state'], 'idx_wave_copy_images_copy_state');
            $table->index('agency_id', 'idx_wave_copy_images_agency_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE wave_copies ADD CONSTRAINT chk_wave_copies_state CHECK (state IN ('queued', 'running', 'done', 'partial'))");
            DB::statement("ALTER TABLE wave_copy_images ADD CONSTRAINT chk_wave_copy_images_state CHECK (state IN ('todo', 'done', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_copy_images');
        Schema::dropIfExists('wave_copies');
    }
};
