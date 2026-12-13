<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * PL close-out R1 — helpers for proofs with TWO real PostgreSQL connections (committed data, `PostgresCommittedTestCase`).
 *
 * Three tools:
 *   PROBE   while the app holds its lock (the instant its locking SELECT returns), a second connection's `FOR UPDATE NOWAIT` on the
 *           same row must be REFUSED (55P03). Remove the lock and the probe gets the row.
 *   HOLD    the real code path runs inside an open outer transaction on the test connection (so it keeps every lock it took, and its
 *           uncommitted writes), a second PROCESS then runs the competing call, the test checks that it is still waiting, commits,
 *           and reads the outcome.
 *   RACE    two processes start behind an advisory-lock barrier and run the same kind of call at the same moment.
 */
final class LockProof
{
    private const CHILD = 'tests/Support/lockproof_child.php';

    private static int $barrier = 880000;

    public static function second(): Connection
    {
        config(['database.connections.pgsql_second' => config('database.connections.'.config('database.default'))]);

        return DB::connection('pgsql_second');
    }

    /** The throwaway database name; refuses any name that is not a `_test` database. */
    public static function database(): string
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($database, '_test') || $database === 'catalyst' || $database === 'catalyst_demo') {
            throw new RuntimeException('Lock proofs run on a throwaway _test database only.');
        }

        return $database;
    }

    public static function lockedByAnother(Connection $probe, string $table, int $id): bool
    {
        $probe->beginTransaction();
        try {
            $probe->select("select id from {$table} where id = ? for update nowait", [$id]);

            return false;
        } catch (QueryException $e) {
            return $e->getCode() === '55P03';
        } finally {
            $probe->rollBack();
        }
    }

    /**
     * Runs $act; returns, per locking read of `$table` the app issued, whether the second connection was refused at that moment.
     *
     * @return list<bool>
     */
    public static function probeWhile(string $table, int $id, Closure $act): array
    {
        $probe = self::second();
        $seen = [];

        DB::listen(static function ($query) use ($probe, $table, $id, &$seen): void {
            if ($query->connection === $probe) {
                return;
            }
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'from "'.$table.'"') && str_contains($sql, 'for update')) {
                $seen[] = self::lockedByAnother($probe, $table, $id);
            }
        });

        $act();

        return $seen;
    }

    /**
     * Starts one child process (a real service call, see lockproof_child.php).
     *
     * @param  array<string, mixed>  $job
     * @return array{proc: resource, pipes: array<int, resource>}
     */
    public static function spawn(array $job): array
    {
        $config = config('database.connections.'.config('database.default'));
        $env = array_merge(getenv(), [
            'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => self::database(), 'DB_HOST' => (string) $config['host'], 'DB_PORT' => (string) $config['port'],
            'DB_USERNAME' => (string) $config['username'], 'DB_PASSWORD' => (string) $config['password'], 'PENNANT_STORE' => 'array', 'APP_ENV' => 'testing',
            'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'array',
        ]);
        $pipes = [];
        $proc = proc_open([PHP_BINARY, base_path(self::CHILD), base64_encode((string) json_encode($job))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        if (! is_resource($proc)) {
            throw new RuntimeException('The child process did not start.');
        }

        return ['proc' => $proc, 'pipes' => $pipes];
    }

    /** @param  array{proc: resource, pipes: array<int, resource>}  $child */
    public static function running(array $child): bool
    {
        return proc_get_status($child['proc'])['running'];
    }

    /**
     * @param  array{proc: resource, pipes: array<int, resource>}  $child
     * @return array<string, mixed>
     */
    public static function finish(array $child): array
    {
        $out = (string) stream_get_contents($child['pipes'][1]);
        $err = (string) stream_get_contents($child['pipes'][2]);
        proc_close($child['proc']);
        $decoded = json_decode($out, true);

        return is_array($decoded) ? $decoded : ['result' => 'no-output', 'stderr' => substr($err.$out, 0, 400)];
    }

    /**
     * HOLD: with `$hold` still uncommitted on the test connection, one child runs `$job`. Returns what the child did and whether it
     * was still waiting when the holder had held the locks for `$seconds`. `$then` runs in the holder's transaction while the child waits,
     * just before the commit: for a lock that is taken to READ a row first and write it later.
     *
     * @param  array<string, mixed>  $job
     * @return array{waited: bool, out: array<string, mixed>}
     */
    public static function holdAndRun(Closure $hold, array $job, int $seconds = 3, ?Closure $then = null): array
    {
        $child = null;
        $open = false;
        try {
            DB::beginTransaction();
            $open = true;
            $hold();

            $child = self::spawn($job);
            sleep($seconds);
            $waited = self::running($child);
            if ($then !== null) {
                $then();
            }

            DB::commit();
            $open = false;
            $out = self::finish($child);
            $child = null;

            return ['waited' => $waited, 'out' => $out];
        } finally {
            if ($open) {
                DB::rollBack();
            }
            if ($child !== null && is_resource($child['proc'])) {
                proc_terminate($child['proc']);
            }
        }
    }

    /**
     * RACE: every job starts behind one advisory-lock barrier and is released at the same moment.
     *
     * @param  list<array<string, mixed>>  $jobs
     * @return list<array<string, mixed>>
     */
    public static function race(array $jobs): array
    {
        $barrier = ++self::$barrier;
        DB::select('select pg_advisory_lock(?)', [$barrier]);
        $children = [];
        try {
            foreach ($jobs as $i => $job) {
                $children[] = self::spawn($job + ['barrier' => $barrier, 'side' => (string) $i]);
            }
            $deadline = microtime(true) + 90;
            do {
                usleep(100_000);
                $waiting = (int) DB::selectOne("select count(*) as n from pg_locks where locktype = 'advisory' and not granted")->n;
            } while ($waiting < count($jobs) && microtime(true) < $deadline);
            if ($waiting < count($jobs)) {
                throw new RuntimeException('Not every child reached the barrier.');
            }
            DB::select('select pg_advisory_unlock(?)', [$barrier]);

            $out = [];
            foreach ($children as $child) {
                $out[] = self::finish($child);
            }
            $children = [];

            return $out;
        } finally {
            foreach ($children as $child) {
                if (is_resource($child['proc'])) {
                    proc_terminate($child['proc']);
                }
            }
        }
    }
}
