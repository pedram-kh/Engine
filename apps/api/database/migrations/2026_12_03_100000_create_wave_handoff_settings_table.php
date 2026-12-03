<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. One NEW, EMPTY table (the wave's hand-off dates and notes); no existing table is altered.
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

        Schema::create('wave_handoff_settings', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('wave_id')->unique();
            $table->foreign('wave_id')->references('id')->on('waves')->restrictOnDelete();

            // PL-6.2 Q5: real dates; an empty acknowledge date means "the agency rule, applied on the send day".
            $table->date('ack_by_on')->nullable();
            $table->date('film_by_on')->nullable();
            $table->date('upload_by_on')->nullable();
            $table->text('creator_notes')->nullable();

            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->foreign('updated_by_user_id')->references('id')->on('users')->nullOnDelete();

            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wave_handoff_settings ADD CONSTRAINT chk_wave_handoff_notes_length CHECK (creator_notes IS NULL OR char_length(creator_notes) <= 4000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wave_handoff_settings');
    }
};
