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
 * for the migration transaction (milliseconds): `agencies`, `client_ad_batches`, `editing_jobs`, `editing_ads`, `editing_ad_versions`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written.
 *
 * PL-8 (plan §3.1): what was sent, one row per ad per sending. `ad_version_id` is THE VERSION SENT: written once at insert and never
 * updated (no code path updates it; a source test pins that), so a newer internal version of the ad never reaches the client.
 * `superseded_at` is set when the same ad is sent again in a later sending. One live item per ad per batch (a partial unique index).
 * "An ad sits in at most one live batch" spans two tables and is enforced by the service under the job lock (tested).
 * `client_label` is the neutral name shown to the client and used for downloads.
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

        Schema::create('client_ad_batch_items', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('batch_id');
            $table->foreign('batch_id')->references('id')->on('client_ad_batches')->restrictOnDelete();
            $table->unsignedBigInteger('job_id');
            $table->foreign('job_id')->references('id')->on('editing_jobs')->restrictOnDelete();
            $table->unsignedBigInteger('ad_id');
            $table->foreign('ad_id')->references('id')->on('editing_ads')->restrictOnDelete();
            $table->unsignedBigInteger('ad_version_id');
            $table->foreign('ad_version_id')->references('id')->on('editing_ad_versions')->restrictOnDelete();
            $table->unsignedSmallInteger('send_number')->default(1);
            $table->timestamp('superseded_at')->nullable();
            $table->string('client_label', 40);
            $table->timestamps();

            $table->unique(['batch_id', 'ad_id', 'send_number'], 'uq_client_ad_batch_items_sending');
            $table->index(['ad_id', 'id'], 'idx_client_ad_batch_items_ad');
            $table->index(['job_id'], 'idx_client_ad_batch_items_job');
        });
        DB::statement('CREATE UNIQUE INDEX uq_client_ad_batch_items_live ON client_ad_batch_items (batch_id, ad_id) WHERE superseded_at IS NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE client_ad_batch_items ADD CONSTRAINT chk_cabi_send_number CHECK (send_number >= 1)');
            DB::statement('ALTER TABLE client_ad_batch_items ADD CONSTRAINT chk_cabi_label CHECK (char_length(client_label) BETWEEN 1 AND 40)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_ad_batch_items');
    }
};
