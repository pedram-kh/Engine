<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table; no existing table is altered, no row is read, written or backfilled.
 * Foreign keys take SHARE ROW EXCLUSIVE locks on `agencies`, `brands` and `client_people` for the migration transaction (writes to them
 * wait, reads do not). `SET LOCAL lock_timeout = '5s'` bounds any wait. Measured: docs/reviews/staging-walk-part-3-migrations.md.
 *
 * Staging walk, part 3 (C1, C14): up to which agency reply a client person has read, per question of the questionnaire (`question`) and
 * per sent ad (`ad_item`). One row per person and thing; ids and codes only: no text, no staff member, no IP. Deleted with the person
 * (cascade). `last_reply_id` is plain (no key): the reply lives in one of two tables, and a removed reply changes nothing here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_reply_reads', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('client_person_id');
            $table->foreign('client_person_id')->references('id')->on('client_people')->cascadeOnDelete();
            $table->string('subject', 12);
            $table->string('subject_key', 40);
            $table->unsignedBigInteger('last_reply_id');
            $table->timestamp('read_at');

            $table->unique(['client_person_id', 'subject', 'subject_key'], 'unique_client_reply_reads_subject');
            $table->index(['agency_id', 'brand_id'], 'idx_client_reply_reads_brand');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_reply_reads');
    }
};
