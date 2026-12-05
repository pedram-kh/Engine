<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: LOW, and it is a change to an EXISTING table (`brand_files`; production rows: not read). The column is nullable with no default, so no row is rewritten (metadata only). On PostgreSQL the foreign key is added NOT VALID and then validated: ACCESS EXCLUSIVE on `brand_files` for the column (milliseconds), SHARE ROW EXCLUSIVE on `brand_files` and `client_people` for the key, then only SHARE UPDATE EXCLUSIVE for VALIDATE (reads and writes go on). No index (a nullOnDelete scan when a client person is deleted is rare).
 * `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL; schema only, no data written. PL-6X.1 (who uploaded a Client file when it was a client person).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::table('brand_files', function (Blueprint $table): void {
            $table->unsignedBigInteger('uploaded_by_client_person_id')->nullable();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE brand_files ADD CONSTRAINT brand_files_uploaded_by_client_person_id_foreign FOREIGN KEY (uploaded_by_client_person_id) REFERENCES client_people (id) ON DELETE SET NULL NOT VALID');
            DB::statement('ALTER TABLE brand_files VALIDATE CONSTRAINT brand_files_uploaded_by_client_person_id_foreign');
        } else {
            Schema::table('brand_files', function (Blueprint $table): void {
                $table->foreign('uploaded_by_client_person_id')->references('id')->on('client_people')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE brand_files DROP CONSTRAINT brand_files_uploaded_by_client_person_id_foreign');
        } else {
            Schema::table('brand_files', function (Blueprint $table): void {
                $table->dropForeign(['uploaded_by_client_person_id']);
            });
        }
        Schema::table('brand_files', function (Blueprint $table): void {
            $table->dropColumn('uploaded_by_client_person_id');
        });
    }
};
