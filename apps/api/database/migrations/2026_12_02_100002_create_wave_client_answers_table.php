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
 * backfilled. The three decision tables (concept, creator, script) are NOT touched and stay readable in place. Foreign keys take
 * SHARE ROW EXCLUSIVE locks on `agencies`, `brands`, `users` (busy), `waves`, `client_people`, `wave_concepts`, `wave_creators`,
 * `wave_scripts`, the two version tables and `wave_client_comments` for the migration transaction (milliseconds).
 * `SET LOCAL lock_timeout = '5s'` bounds any wait. docs/reviews/pl-5-1-migration-rehearsal.md has the measured locks.
 *
 * PL-5.1 (S1, ruling 2, 8 and 17): ONE append-only row per answer (approve, request changes, suggest another, undo), with who
 * gave it. The newest row of a subject stands. The database refuses a row that reads as a client's own answer and carries an
 * agency user, and a row recorded on the client's behalf without a reason (ruling 8). Nothing updates or deletes a row except
 * the cascade when its subject is hard-deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('wave_client_answers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();
            // NULL for the USPs section (per wave).
            $table->unsignedBigInteger('market_id')->nullable();

            $table->string('subject_kind', 8);
            $table->unsignedBigInteger('concept_id')->nullable();
            $table->unsignedBigInteger('wave_creator_id')->nullable();
            $table->unsignedBigInteger('script_id')->nullable();
            $table->string('section_key', 8)->nullable();

            // The exact copy the answer belongs to: a concept copy or a script version (creator: none; section: the hash).
            $table->unsignedBigInteger('concept_version_id')->nullable();
            $table->unsignedBigInteger('script_version_id')->nullable();
            $table->char('content_hash', 64)->nullable();

            $table->string('status', 18);

            // `client` (a person of the brand) or `agency_on_behalf` (an agency user recorded it). Never both.
            $table->string('by_kind', 16);
            $table->unsignedBigInteger('client_person_id')->nullable();
            $table->foreign('client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->unsignedBigInteger('recorded_by_user_id')->nullable();
            $table->foreign('recorded_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('behalf_reason', 500)->nullable();
            $table->string('behalf_client_name', 80)->nullable();

            // The reason given with "Request changes" or "Suggest another" is the first comment of its thread.
            $table->unsignedBigInteger('reason_comment_id')->nullable();
            $table->foreign('reason_comment_id')->references('id')->on('wave_client_comments')->nullOnDelete();

            $table->char('request_id', 36)->nullable();
            $table->timestamp('answered_at');
            $table->timestamp('created_at')->nullable();

            $table->unique(['client_person_id', 'request_id'], 'unique_wave_client_answers_person_request');
            $table->index(['wave_id', 'subject_kind', 'concept_id', 'id'], 'idx_wave_client_answers_concept');
            $table->index(['wave_id', 'subject_kind', 'wave_creator_id', 'id'], 'idx_wave_client_answers_creator');
            $table->index(['wave_id', 'subject_kind', 'script_id', 'id'], 'idx_wave_client_answers_script');
            $table->index(['wave_id', 'section_key', 'market_id', 'id'], 'idx_wave_client_answers_section');
            $table->index(['agency_id', 'brand_id', 'wave_id', 'answered_at'], 'idx_wave_client_answers_brand_wave');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_client_answers ADD CONSTRAINT fk_wave_client_answers_concept FOREIGN KEY (concept_id) REFERENCES wave_concepts (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE wave_client_answers ADD CONSTRAINT fk_wave_client_answers_creator FOREIGN KEY (wave_creator_id) REFERENCES wave_creators (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE wave_client_answers ADD CONSTRAINT fk_wave_client_answers_script FOREIGN KEY (script_id) REFERENCES wave_scripts (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE wave_client_answers ADD CONSTRAINT fk_wave_client_answers_concept_version FOREIGN KEY (concept_version_id) REFERENCES wave_concept_versions (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE wave_client_answers ADD CONSTRAINT fk_wave_client_answers_script_version FOREIGN KEY (script_version_id) REFERENCES wave_script_versions (id) ON DELETE CASCADE');

            DB::statement("ALTER TABLE wave_client_answers ADD CONSTRAINT chk_wave_client_answers_subject CHECK (
                (subject_kind = 'concept' AND concept_id IS NOT NULL AND concept_version_id IS NOT NULL AND wave_creator_id IS NULL AND script_id IS NULL AND section_key IS NULL AND script_version_id IS NULL AND content_hash IS NULL)
                OR (subject_kind = 'creator' AND wave_creator_id IS NOT NULL AND concept_id IS NULL AND script_id IS NULL AND section_key IS NULL AND concept_version_id IS NULL AND script_version_id IS NULL AND content_hash IS NULL)
                OR (subject_kind = 'script' AND script_id IS NOT NULL AND script_version_id IS NOT NULL AND concept_id IS NULL AND wave_creator_id IS NULL AND section_key IS NULL AND concept_version_id IS NULL AND content_hash IS NULL)
                OR (subject_kind = 'section' AND section_key IN ('usps', 'personas', 'matrix') AND content_hash IS NOT NULL AND concept_id IS NULL AND wave_creator_id IS NULL AND script_id IS NULL AND concept_version_id IS NULL AND script_version_id IS NULL)
            )");
            DB::statement("ALTER TABLE wave_client_answers ADD CONSTRAINT chk_wave_client_answers_status CHECK (
                (subject_kind = 'creator' AND status IN ('approved', 'suggest_another', 'withdrawn'))
                OR (subject_kind <> 'creator' AND status IN ('approved', 'changes_requested', 'withdrawn'))
            )");
            // Ruling 8: a client's own row carries no agency user and no reason; an on-behalf row carries no client person and a reason.
            DB::statement("ALTER TABLE wave_client_answers ADD CONSTRAINT chk_wave_client_answers_by CHECK (
                (by_kind = 'client' AND recorded_by_user_id IS NULL AND behalf_reason IS NULL AND behalf_client_name IS NULL)
                OR (by_kind = 'agency_on_behalf' AND client_person_id IS NULL AND behalf_reason IS NOT NULL AND length(behalf_reason) > 0)
            )");
        } else {
            Schema::table('wave_client_answers', function (Blueprint $table): void {
                $table->foreign('concept_id', 'fk_wave_client_answers_concept')->references('id')->on('wave_concepts')->cascadeOnDelete();
                $table->foreign('wave_creator_id', 'fk_wave_client_answers_creator')->references('id')->on('wave_creators')->cascadeOnDelete();
                $table->foreign('script_id', 'fk_wave_client_answers_script')->references('id')->on('wave_scripts')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_client_answers');
    }
};
