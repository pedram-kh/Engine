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
 * for the migration transaction (milliseconds): `agencies`, `brands`, `waves`, `users`. `SET LOCAL lock_timeout = '5s'` is the first
 * statement on PostgreSQL; schema only, no data written.
 *
 * PL-8 (plan §3.1): a named set of agency-approved editing jobs of ONE wave, sent to that wave's brand for review. `state` is `sent`
 * (with the brand) or `withdrawn`; a batch name is unique per wave among batches that are not withdrawn (a partial unique index, on
 * both drivers). `downloads_enabled` is the agency's switch; `note` is the optional message (RQ4: shown in the portal, never in a mail).
 * `send_count` counts the sendings (1 at the first send). `revision` is the optimistic lock of the PL-7 pattern. The users are kept
 * as NULL when an account is erased ("a former team member").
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

        Schema::create('client_ad_batches', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('state', 12)->default('sent');
            $table->boolean('downloads_enabled')->default(true);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('sent_by_user_id')->nullable();
            $table->foreign('sent_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->unsignedBigInteger('withdrawn_by_user_id')->nullable();
            $table->foreign('withdrawn_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->unsignedSmallInteger('send_count')->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->index(['brand_id', 'state', 'id'], 'idx_client_ad_batches_brand');
            $table->index(['wave_id', 'id'], 'idx_client_ad_batches_wave');
        });
        // A name once per wave among the batches not withdrawn, compared without case (sqlite and PostgreSQL both have partial and
        // expression indexes).
        DB::statement("CREATE UNIQUE INDEX uq_client_ad_batches_name ON client_ad_batches (wave_id, lower(name)) WHERE state = 'sent'");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE client_ad_batches ADD CONSTRAINT chk_cab_state CHECK (state IN ('sent', 'withdrawn'))");
            DB::statement('ALTER TABLE client_ad_batches ADD CONSTRAINT chk_cab_name CHECK (char_length(name) BETWEEN 1 AND 80)');
            DB::statement('ALTER TABLE client_ad_batches ADD CONSTRAINT chk_cab_note CHECK (note IS NULL OR char_length(note) BETWEEN 1 AND 2000)');
            DB::statement('ALTER TABLE client_ad_batches ADD CONSTRAINT chk_cab_send_count CHECK (send_count >= 1)');
            DB::statement("ALTER TABLE client_ad_batches ADD CONSTRAINT chk_cab_withdrawn CHECK ((state = 'withdrawn') = (withdrawn_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_ad_batches');
    }
};
