<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables
 * for the migration transaction (milliseconds): `agencies`, `client_ad_batch_items`, `client_people`. `SET LOCAL lock_timeout = '5s'` is
 * the first statement on PostgreSQL; schema only, no data written.
 *
 * PL-8 (plan §3.1): the brand's DRAFT decision on one sent item, before Submit. At most one per item (unique). "Not reviewed" is no row;
 * clearing the decision deletes the row (a draft is not a record: it never reached the agency). Any person of the brand may set,
 * change or clear it; the row keeps the last person, NULL once that person is deleted (the `wave_client_comments` precedent; RQ14
 * deletes the drafts of an erased person). `revision` is the optimistic lock.
 *
 * down(): drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_ad_drafts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('item_id');
            $table->foreign('item_id')->references('id')->on('client_ad_batch_items')->restrictOnDelete();
            $table->string('decision', 20);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('client_person_id')->nullable();
            $table->foreign('client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->timestamp('decided_at');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(['item_id'], 'uq_client_ad_drafts_item');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE client_ad_drafts ADD CONSTRAINT chk_cad_decision CHECK (decision IN ('approved', 'changes_requested'))");
            DB::statement('ALTER TABLE client_ad_drafts ADD CONSTRAINT chk_cad_note CHECK (note IS NULL OR char_length(note) BETWEEN 1 AND 2000)');
            DB::statement("ALTER TABLE client_ad_drafts ADD CONSTRAINT chk_cad_note_kind CHECK (note IS NULL OR decision = 'changes_requested')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_ad_drafts');
    }
};
