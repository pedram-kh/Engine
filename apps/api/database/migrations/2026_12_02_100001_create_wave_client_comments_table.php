<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table; no existing table is altered, no row is read, written or
 * backfilled. Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands`, `users` (busy), `waves`, `client_people`,
 * `wave_concepts`, `wave_creators`, `wave_scripts` and the two version tables for the migration transaction (milliseconds).
 * `SET LOCAL lock_timeout = '5s'` bounds any wait. docs/reviews/pl-5-1-migration-rehearsal.md has the measured locks.
 *
 * PL-5.1 (S1, ruling 10 and 11): the comments the brand's people and the agency write to each other. NOT the internal notes
 * (`wave_strategy_notes`): a separate table, so no note can reach a client payload by a join. The author is a client person
 * or an agency user; a deleted person leaves the row with `client_person_id` NULL ("a former client contact") and the text
 * kept (ruling 11). `text_removed_at` is the admin's removal of the text of one comment; the row and the thread stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_client_comments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();
            $table->unsignedBigInteger('market_id')->nullable();

            // What the comment is about: section, concept, creator, script, script_line (a hook or a line), picture.
            $table->string('anchor_kind', 12);
            $table->string('section_key', 8)->nullable();
            $table->unsignedBigInteger('concept_id')->nullable();
            $table->unsignedBigInteger('wave_creator_id')->nullable();
            $table->unsignedBigInteger('script_id')->nullable();
            // The copy or version it was written on (comments on an older one stay visible from the newer).
            $table->unsignedBigInteger('concept_version_id')->nullable();
            $table->unsignedBigInteger('script_version_id')->nullable();
            $table->string('block_kind', 4)->nullable();
            $table->char('block_ref', 26)->nullable();
            $table->string('picture_kind', 7)->nullable();
            $table->char('picture_ref', 26)->nullable();

            $table->unsignedBigInteger('parent_id')->nullable();
            $table->foreign('parent_id')->references('id')->on('wave_client_comments')->cascadeOnDelete();

            $table->string('author_kind', 6);
            $table->unsignedBigInteger('client_person_id')->nullable();
            $table->foreign('client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->unsignedBigInteger('author_user_id')->nullable();
            $table->foreign('author_user_id')->references('id')->on('users')->nullOnDelete();

            // The reason given with "Request changes" or "Suggest another" is the first comment of its thread.
            $table->boolean('is_reason')->default(false);
            $table->text('body')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('text_removed_at')->nullable();
            $table->unsignedBigInteger('text_removed_by_user_id')->nullable();
            $table->foreign('text_removed_by_user_id')->references('id')->on('users')->nullOnDelete();

            $table->timestamp('resolved_at')->nullable();
            $table->string('resolved_by_kind', 6)->nullable();
            $table->unsignedBigInteger('resolved_by_person_id')->nullable();
            $table->foreign('resolved_by_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->unsignedBigInteger('resolved_by_user_id')->nullable();
            $table->foreign('resolved_by_user_id')->references('id')->on('users')->nullOnDelete();

            $table->char('request_id', 36)->nullable();
            $table->timestamps();

            $table->unique(['client_person_id', 'request_id'], 'unique_wave_client_comments_person_request');
            $table->unique(['author_user_id', 'request_id'], 'unique_wave_client_comments_user_request');
            $table->index(['wave_id', 'anchor_kind', 'concept_id', 'id'], 'idx_wave_client_comments_concept');
            $table->index(['wave_id', 'anchor_kind', 'script_id', 'id'], 'idx_wave_client_comments_script');
            $table->index(['wave_id', 'anchor_kind', 'wave_creator_id', 'id'], 'idx_wave_client_comments_creator');
            $table->index(['wave_id', 'section_key', 'market_id', 'id'], 'idx_wave_client_comments_section');
            $table->index(['agency_id', 'brand_id', 'wave_id', 'created_at'], 'idx_wave_client_comments_brand_wave');
            $table->index('parent_id', 'idx_wave_client_comments_parent');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_client_comments ADD CONSTRAINT fk_wave_client_comments_concept FOREIGN KEY (concept_id) REFERENCES wave_concepts (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE wave_client_comments ADD CONSTRAINT fk_wave_client_comments_creator FOREIGN KEY (wave_creator_id) REFERENCES wave_creators (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE wave_client_comments ADD CONSTRAINT fk_wave_client_comments_script FOREIGN KEY (script_id) REFERENCES wave_scripts (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE wave_client_comments ADD CONSTRAINT fk_wave_client_comments_concept_version FOREIGN KEY (concept_version_id) REFERENCES wave_concept_versions (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE wave_client_comments ADD CONSTRAINT fk_wave_client_comments_script_version FOREIGN KEY (script_version_id) REFERENCES wave_script_versions (id) ON DELETE CASCADE');
            DB::statement("ALTER TABLE wave_client_comments ADD CONSTRAINT chk_wave_client_comments_anchor CHECK (anchor_kind IN ('section', 'concept', 'creator', 'script', 'script_line', 'picture'))");
            DB::statement("ALTER TABLE wave_client_comments ADD CONSTRAINT chk_wave_client_comments_author CHECK (author_kind IN ('client', 'agency') AND (author_kind = 'client' OR client_person_id IS NULL) AND (author_kind = 'agency' OR author_user_id IS NULL))");
            DB::statement("ALTER TABLE wave_client_comments ADD CONSTRAINT chk_wave_client_comments_section CHECK (section_key IS NULL OR section_key IN ('usps', 'personas', 'matrix'))");
            DB::statement("ALTER TABLE wave_client_comments ADD CONSTRAINT chk_wave_client_comments_block CHECK (block_kind IS NULL OR block_kind IN ('hook', 'line'))");
            DB::statement("ALTER TABLE wave_client_comments ADD CONSTRAINT chk_wave_client_comments_picture CHECK (picture_kind IS NULL OR picture_kind IN ('concept', 'script'))");
            DB::statement("ALTER TABLE wave_client_comments ADD CONSTRAINT chk_wave_client_comments_resolver CHECK (resolved_by_kind IS NULL OR resolved_by_kind IN ('client', 'agency'))");
        } else {
            Schema::table('wave_client_comments', function (Blueprint $table): void {
                $table->foreign('concept_id', 'fk_wave_client_comments_concept')->references('id')->on('wave_concepts')->cascadeOnDelete();
                $table->foreign('wave_creator_id', 'fk_wave_client_comments_creator')->references('id')->on('wave_creators')->cascadeOnDelete();
                $table->foreign('script_id', 'fk_wave_client_comments_script')->references('id')->on('wave_scripts')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_client_comments');
    }
};
