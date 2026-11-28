<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. TWO NEW, EMPTY tables; no existing table is altered, no row is read or written.
 * Their foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `waves`, `wave_markets`, `wave_scripts`, `users` and
 * **`creators`** (a busy production table) for the length of the migration transaction (milliseconds on empty children).
 * `SET LOCAL lock_timeout = '5s'` makes a blocked migration fail fast. docs/reviews/pl-3-3-migration-rehearsal.md.
 *
 * PL-3.3 (M2): a version is one frozen snapshot of a script, made when it is SENT (never by saving). `content` is the snapshot
 * (jsonb on PostgreSQL). A version image row points at the SAME stored object as the live image row, so there is NO unique
 * on `storage_key` here; an object is deleted only when no live row and no version row points at it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_script_versions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();

            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('script_id');
            $table->foreign(['wave_id', 'market_id', 'script_id'], 'fk_wave_script_versions_script')
                ->references(['wave_id', 'market_id', 'id'])->on('wave_scripts')->restrictOnDelete();

            $table->unsignedSmallInteger('number');
            $table->unsignedInteger('script_revision');

            // The creator the script belonged to when it was sent (the creator row is anonymised in place, never deleted).
            $table->unsignedBigInteger('creator_id');
            $table->foreign('creator_id')->references('id')->on('creators')->restrictOnDelete();

            $table->jsonb('content');

            $table->unsignedBigInteger('sent_by_user_id')->nullable();
            $table->foreign('sent_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['script_id', 'number'], 'unique_wave_script_versions_script_number');
            $table->unique(['script_id', 'id'], 'unique_wave_script_versions_script_id_id');
            $table->index('agency_id', 'idx_wave_script_versions_agency_id');
            $table->index('creator_id', 'idx_wave_script_versions_creator_id');
        });

        Schema::create('wave_script_version_images', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();

            $table->unsignedBigInteger('script_id');
            $table->unsignedBigInteger('version_id');
            $table->foreign(['script_id', 'version_id'], 'fk_wave_script_version_images_version')
                ->references(['script_id', 'id'])->on('wave_script_versions')->restrictOnDelete();

            // `hook` or `line`, and the ulid of that block as it was sent (the live block may be gone later).
            $table->string('owner_kind', 8);
            $table->string('owner_ref', 26);
            $table->unsignedInteger('position')->default(0);

            // The SAME objects as the live image row. Never unique.
            $table->string('storage_key', 512);
            $table->string('thumb_key', 512)->nullable();
            $table->string('original_filename', 255);
            $table->string('mime_type', 32)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamps();

            $table->index('storage_key', 'idx_wave_script_version_images_storage_key');
            $table->index('thumb_key', 'idx_wave_script_version_images_thumb_key');
            $table->index(['version_id', 'position'], 'idx_wave_script_version_images_version');
            $table->index('agency_id', 'idx_wave_script_version_images_agency_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE wave_script_version_images ADD CONSTRAINT chk_wave_script_version_images_owner CHECK (owner_kind IN ('hook', 'line'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_script_version_images');
        Schema::dropIfExists('wave_script_versions');
    }
};
