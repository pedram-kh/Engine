<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. TWO NEW, EMPTY tables; no existing table is altered, no row is read, written or
 * backfilled. Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands`, `users` (busy), `waves` and `wave_concepts`
 * for the migration transaction (milliseconds). `SET LOCAL lock_timeout = '5s'` bounds any wait.
 * docs/reviews/pl-5-1-migration-rehearsal.md has the measured locks.
 *
 * PL-5.1 (S1, ruling 6): the frozen copy of a concept as it was sent. `content` holds ONLY what the client may see (built by
 * `ConceptVersionContent`), `content_hash` is the fingerprint of that content. The images are POINTERS to the same storage
 * objects (nothing is copied): an object is deleted only when no live image row and no version-image row points at it, exactly
 * as for script versions. Deleting a concept removes its copies (the service releases the objects first).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_concept_versions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();

            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('concept_id');
            $table->foreign(['wave_id', 'market_id', 'concept_id'], 'fk_wave_concept_versions_concept')
                ->references(['wave_id', 'market_id', 'id'])->on('wave_concepts')->cascadeOnDelete();

            $table->unsignedSmallInteger('number');
            $table->jsonb('content');
            $table->char('content_hash', 64);
            // `tick` (the agency put it forward), `send_new` ("Send new version"), `on_behalf` (an answer recorded for the client).
            $table->string('made_reason', 10);

            $table->unsignedBigInteger('made_by_user_id')->nullable();
            $table->foreign('made_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('made_at');
            $table->timestamps();

            $table->unique(['concept_id', 'number'], 'unique_wave_concept_versions_concept_number');
            $table->unique(['concept_id', 'id'], 'unique_wave_concept_versions_concept_id_id');
            $table->index(['agency_id', 'brand_id', 'wave_id'], 'idx_wave_concept_versions_brand_wave');
        });

        Schema::create('wave_concept_version_images', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();

            $table->unsignedBigInteger('concept_id');
            $table->unsignedBigInteger('version_id');
            $table->foreign(['concept_id', 'version_id'], 'fk_wave_concept_version_images_version')
                ->references(['concept_id', 'id'])->on('wave_concept_versions')->cascadeOnDelete();

            // The ulid of the live image as it was sent (the live image may be gone later). Never a file name.
            $table->char('image_ulid', 26);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('storage_key', 255);
            $table->string('thumb_key', 255)->nullable();
            $table->string('mime_type', 16)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamps();

            $table->unique(['version_id', 'image_ulid'], 'unique_wave_concept_version_images_image');
            $table->index('storage_key', 'idx_wave_concept_version_images_storage_key');
            $table->index('thumb_key', 'idx_wave_concept_version_images_thumb_key');
            $table->index(['version_id', 'position'], 'idx_wave_concept_version_images_version');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE wave_concept_versions ADD CONSTRAINT chk_wave_concept_versions_reason CHECK (made_reason IN ('tick', 'send_new', 'on_behalf'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_concept_version_images');
        Schema::dropIfExists('wave_concept_versions');
    }
};
