<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Foreign keys take SHARE ROW EXCLUSIVE locks on `users` (busy) and
 * `waves` for the migration transaction (milliseconds). `SET LOCAL lock_timeout = '5s'` bounds any wait.
 *
 * PL-5.1 (S1, ruling 14): the batching mark for the e-mail an agency user gets when a client answers or comments: at most one
 * e-mail per recipient and wave in 30 minutes. One row per (user, wave); an atomic conditional update decides who sends.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('agency_activity_mail_marks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('wave_id');
            $table->foreign('wave_id')->references('id')->on('waves')->cascadeOnDelete();
            $table->timestamp('last_emailed_at');
            $table->timestamps();

            $table->unique(['user_id', 'wave_id'], 'unique_agency_activity_mail_marks_user_wave');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_activity_mail_marks');
    }
};
