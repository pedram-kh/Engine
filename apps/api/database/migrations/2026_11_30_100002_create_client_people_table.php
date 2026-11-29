<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table; no existing table is altered. Foreign keys take SHARE ROW
 * EXCLUSIVE locks on `agencies`, `brands` and `users` for the migration transaction (milliseconds). `users` is a busy table:
 * writes to it wait for that time, bounded by `SET LOCAL lock_timeout = '5s'`. docs/reviews/pl-4-1-migration-rehearsal.md.
 *
 * PL-4.1 (S3): the brand's own people who may look at what the agency shares. NOT users: no password, no 2FA, no token, no
 * relation to the `users` table except the two staff ids that added and removed access. One row per person per brand for ever
 * (re-giving access reuses the row), so `(brand_id, email_normalized)` is a plain unique key: the same address on two brands
 * is two people. `name` and `email` are personal data: never in an audit payload, a log or a Sentry event.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('client_people', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();

            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();

            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();

            $table->string('name', 160);
            $table->string('email', 320);
            $table->string('email_normalized', 320);
            $table->string('status', 16)->default('invited');
            $table->char('preferred_language', 2)->nullable();

            $table->timestamp('invited_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamp('last_sign_in_at')->nullable();
            $table->timestamp('erased_at')->nullable();
            $table->timestamp('locked_until')->nullable();

            $table->unsignedBigInteger('added_by_user_id')->nullable();
            $table->foreign('added_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('removed_by_user_id')->nullable();
            $table->foreign('removed_by_user_id')->references('id')->on('users')->nullOnDelete();

            $table->timestamps();

            $table->unique(['brand_id', 'email_normalized'], 'unique_client_people_brand_email');
            $table->index(['agency_id', 'brand_id', 'status'], 'idx_client_people_agency_brand_status');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE client_people ADD CONSTRAINT chk_client_people_status CHECK (status IN ('invited', 'active', 'removed')) NOT VALID");
            DB::statement('ALTER TABLE client_people VALIDATE CONSTRAINT chk_client_people_status');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_people');
    }
};
