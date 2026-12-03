<?php

declare(strict_types=1);

/*
 * PL close-out (R6): the migration rehearsal. Run by hand, never by the suite:
 *
 *   env -i PATH="$PATH" HOME="$HOME" DB_PORT=<port> DB_DATABASE=<name>_test php tests/Support/pl_migration_rehearsal.php <pl-list-file>
 *
 * On an EMPTY PostgreSQL database it runs every migration up in order (the older ones plainly), then the migrations named in the
 * list file (the PL ones) are taken down in reverse order and up again. For every PL migration, in each direction, it prints one JSON
 * line: the time in milliseconds and the locks the migration's own transaction held at the moment before it committed (pg_locks of
 * its own backend, relation locks only: mode and table). A migration that opts out of a transaction is run plainly and says so.
 * Last it prints the schema fingerprint (a hash of every column, index and constraint) after the first up and after the second up.
 * Refuses a database whose name does not end in `_test` or that is not empty.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) DB::connection()->getDatabaseName();
if (DB::connection()->getDriverName() !== 'pgsql' || ! str_ends_with($database, '_test')) {
    fwrite(STDERR, "refused: not a PostgreSQL database whose name ends in _test ({$database})\n");
    exit(2);
}
if ((int) DB::selectOne("select count(*) as n from information_schema.tables where table_schema = 'public'")->n !== 0) {
    fwrite(STDERR, "refused: database {$database} is not empty\n");
    exit(2);
}

/** @var list<string> $pl */
$pl = array_values(array_filter(array_map('trim', file($argv[1] ?? '', FILE_IGNORE_NEW_LINES) ?: [])));
$dir = __DIR__.'/../../database/migrations';
$files = glob($dir.'/*.php') ?: [];
sort($files);

DB::statement('create table migrations (id serial primary key, migration varchar(255) not null, batch integer not null)');

function rehearsalOut(array $row): void
{
    echo json_encode($row, JSON_UNESCAPED_SLASHES), "\n";
}

/** @return list<string> */
function rehearsalLocks(): array
{
    $rows = DB::select("select c.relname, l.mode from pg_locks l join pg_class c on c.oid = l.relation join pg_namespace n on n.oid = c.relnamespace where l.pid = pg_backend_pid() and l.locktype = 'relation' and n.nspname = 'public' and c.relkind in ('r','p') order by c.relname, l.mode");

    return array_values(array_map(static function (object $row): string {
        $r = (array) $row;

        return $r['relname'].':'.$r['mode'];
    }, $rows));
}

function rehearsalRun(string $name, Migration $m, string $direction, bool $record): void
{
    $transactional = $m->withinTransaction;
    $locks = [];
    $start = hrtime(true);
    $body = function () use ($m, $direction, $record, &$locks): void {
        $m->{$direction}();
        if ($record) {
            $locks = rehearsalLocks();
        }
    };
    if ($transactional) {
        DB::transaction($body);
    } else {
        $body();
    }
    if ($record) {
        rehearsalOut(['migration' => $name, 'direction' => $direction, 'ms' => round((hrtime(true) - $start) / 1e6, 1), 'transaction' => $transactional, 'locks' => $locks]);
    }
}

function rehearsalFingerprint(): string
{
    $parts = [];
    foreach (DB::select("select table_name, column_name, data_type, is_nullable, coalesce(column_default,'') as d from information_schema.columns where table_schema='public' order by 1,2") as $r) {
        $parts[] = implode('|', (array) $r);
    }
    foreach (DB::select("select tablename, indexdef from pg_indexes where schemaname='public' order by 1,2") as $r) {
        $parts[] = implode('|', (array) $r);
    }
    foreach (DB::select("select conrelid::regclass::text as t, conname, pg_get_constraintdef(oid) as d from pg_constraint where connamespace = 'public'::regnamespace order by 1,2") as $r) {
        $parts[] = implode('|', (array) $r);
    }

    sort($parts, SORT_STRING);

    return md5(implode("\n", $parts)).' ('.count($parts).' schema facts)';
}

/** @var array<string, Migration> $loaded */
$loaded = [];
foreach ($files as $file) {
    $name = basename($file, '.php');
    $m = require $file;
    $loaded[$name] = $m;
    rehearsalRun($name, $m, 'up', in_array($name.'.php', $pl, true) || in_array($name, $pl, true));
    DB::table('migrations')->insert(['migration' => $name, 'batch' => 1]);
}
rehearsalOut(['step' => 'first up done', 'fingerprint' => rehearsalFingerprint()]);

foreach (array_reverse($files) as $file) {
    $name = basename($file, '.php');
    if (! (in_array($name.'.php', $pl, true) || in_array($name, $pl, true))) {
        continue;
    }
    rehearsalRun($name, $loaded[$name], 'down', true);
    DB::table('migrations')->where('migration', $name)->delete();
}
rehearsalOut(['step' => 'PL migrations down', 'tables_left' => (int) DB::selectOne("select count(*) as n from information_schema.tables where table_schema='public' and table_name like 'wave%'")->n]);

foreach ($files as $file) {
    $name = basename($file, '.php');
    if (! (in_array($name.'.php', $pl, true) || in_array($name, $pl, true))) {
        continue;
    }
    rehearsalRun($name, $loaded[$name], 'up', true);
    DB::table('migrations')->insert(['migration' => $name, 'batch' => 2]);
}
rehearsalOut(['step' => 'second up done', 'fingerprint' => rehearsalFingerprint()]);
