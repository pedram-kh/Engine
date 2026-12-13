<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @migration-risk low
 *
 * PROD-DATA RISK: NONE. `client_ad_batches` is a PL-8 table that has run on no environment other than local and CI (deploy log: PL-8
 * "pushed, not deployed"); it holds no staging or production row. Schema only, no row read or written: two nullable columns with no
 * default (catalog-only) and one foreign key. The foreign key locks `client_ad_batches` and `users` (SHARE ROW EXCLUSIVE) for the
 * migration transaction. `SET LOCAL lock_timeout = '5s'` is the first statement on PostgreSQL.
 *
 * PL-8X walk ruling R.X.5 (tech-debt 191): after "Send again" the batch page names the current sending: when, and by whom. Both stay
 * NULL until a batch is sent a second time; `sent_at` and `sent_by_user_id` keep the first sending. A batch sent again before this
 * migration keeps NULL, and the page then shows the first sending as before: nothing is filled in afterwards.
 *
 * down(): drops the foreign key and the two columns. The date and the name of later sendings are then no longer shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        self::keepingTheNameIndex(static function (): void {
            Schema::table('client_ad_batches', function (Blueprint $table): void {
                $table->timestamp('last_sent_at')->nullable();
                $table->unsignedBigInteger('last_sent_by_user_id')->nullable();
                $table->foreign('last_sent_by_user_id', 'fk_client_ad_batches_last_sent_by')->references('id')->on('users')->nullOnDelete();
            });
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
        // PostgreSQL drops the foreign key by its name; SQLite by column.
        $sqlite = DB::getDriverName() === 'sqlite';
        self::keepingTheNameIndex(static function () use ($sqlite): void {
            Schema::table('client_ad_batches', function (Blueprint $table) use ($sqlite): void {
                $table->dropForeign($sqlite ? ['last_sent_by_user_id'] : 'fk_client_ad_batches_last_sent_by');
                $table->dropColumn(['last_sent_at', 'last_sent_by_user_id']);
            });
        });
    }

    /**
     * SQLite only (local and CI tests): adding or dropping a foreign key REBUILDS the table, and the rebuild cannot copy
     * `uq_client_ad_batches_name` (an expression, with a WHERE). It is taken away first and put back exactly as the create migration made
     * it. PostgreSQL alters in place and keeps the index: nothing to do there.
     *
     * @param  Closure(): void  $alter
     */
    private static function keepingTheNameIndex(Closure $alter): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $alter();

            return;
        }
        DB::statement('DROP INDEX IF EXISTS uq_client_ad_batches_name');
        $alter();
        DB::statement("CREATE UNIQUE INDEX uq_client_ad_batches_name ON client_ad_batches (wave_id, lower(name)) WHERE state = 'sent'");
    }
};
