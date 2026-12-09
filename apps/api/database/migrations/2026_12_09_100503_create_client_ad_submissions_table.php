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
 * for the migration transaction (milliseconds): `agencies`, `client_ad_batches`, `client_people`, `users`. `SET LOCAL lock_timeout = '5s'`
 * is the first statement on PostgreSQL; schema only, no data written.
 *
 * PL-8 (plan §3.1): one row per Submit of the brand's feedback, one Submit per sending of a batch (unique). The counts are stored for the
 * confirmation and the agency's view. `forwarded_at` / `forwarded_by_user_id` record the agency's "Send to editor". The person is kept as
 * NULL once deleted ("a former client contact", RQ14). Stage 1 Part 1 creates the table; Submit and Send to editor write it in Part 2.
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

        Schema::create('client_ad_submissions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('batch_id');
            $table->foreign('batch_id')->references('id')->on('client_ad_batches')->restrictOnDelete();
            $table->unsignedSmallInteger('send_number');
            $table->unsignedBigInteger('client_person_id')->nullable();
            $table->foreign('client_person_id')->references('id')->on('client_people')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->unsignedInteger('approved_count')->default(0);
            $table->unsignedInteger('changes_count')->default(0);
            $table->unsignedInteger('comment_count')->default(0);
            $table->string('request_id', 64)->nullable();
            $table->timestamp('forwarded_at')->nullable();
            $table->unsignedBigInteger('forwarded_by_user_id')->nullable();
            $table->foreign('forwarded_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['batch_id', 'send_number'], 'uq_client_ad_submissions_sending');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE client_ad_submissions ADD CONSTRAINT chk_cas_send_number CHECK (send_number >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_ad_submissions');
    }
};
