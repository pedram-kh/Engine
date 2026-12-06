<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE for existing data. ONE NEW, EMPTY table. Its foreign keys take SHARE ROW EXCLUSIVE locks on the referenced tables for the migration transaction (milliseconds): `agencies`, `brands`, `users`.
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.2 (a file the agency asks the brand's people for; shown on the portal Home until a file answers it or the agency withdraws it). `down()` drops the table and so destroys its own rows (and only its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('file_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('agency_id');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->unsignedBigInteger('brand_id');
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->string('title', 120);
            $table->string('status', 12)->default('open');
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->foreign('requested_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('withdrawn_by_user_id')->nullable();
            $table->foreign('withdrawn_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamps();

            $table->index(['brand_id', 'status'], 'idx_file_requests_brand_status');
            $table->index(['brand_id', 'created_at'], 'idx_file_requests_brand_day');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE file_requests ADD CONSTRAINT chk_file_requests_status CHECK (status IN ('open', 'fulfilled', 'withdrawn'))");
            DB::statement("ALTER TABLE file_requests ADD CONSTRAINT chk_file_requests_times CHECK ((fulfilled_at IS NULL OR status = 'fulfilled') AND (withdrawn_at IS NULL OR status = 'withdrawn'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('file_requests');
    }
};
