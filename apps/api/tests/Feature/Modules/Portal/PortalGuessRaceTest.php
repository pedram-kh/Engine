<?php

declare(strict_types=1);

use App\Modules\Portal\Models\ClientLoginCode;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Support\Facades\DB;
use Tests\PostgresCommittedTestCase;
use Tests\Support\PortalFixtures;

uses(PostgresCommittedTestCase::class);

/*
 * PL-4.1 Part 0.1 — simultaneous wrong guesses at one code. Ten PHP processes, released together by an advisory lock, each make ONE
 * wrong guess at the same live code. The database must count at most 5 of them (the code is then dead); the old read-then-write
 * let them share one count, so a code could be guessed at many more than 5 times. PostgreSQL only (it skips on SQLite).
 */
it('counts simultaneous wrong guesses in the database: ten at once leave the code dead at exactly 5', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $person = PortalFixtures::person($w['brand'], 'Race Person', 'race@client.example.test');
    $key = app(BrandPortalAddress::class)->ensure($w['brand'])->public_key;
    $code = ClientLoginCode::query()->create([
        'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'client_person_id' => $person->id,
        'code_hmac' => str_repeat('a', 64), 'attempts' => 0, 'expires_at' => now()->addMinutes(10),
    ]);

    $barrier = 770041;
    DB::select('select pg_advisory_lock(?)', [$barrier]);
    $children = [];
    $env = array_merge(getenv(), ['PENNANT_STORE' => 'array', 'APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
    try {
        foreach (range(1, 10) as $n) {
            $job = ['barrier' => $barrier, 'key' => $key, 'email' => 'race@client.example.test', 'guess' => '000000', 'n' => $n];
            $pipes = [];
            $proc = proc_open([PHP_BINARY, base_path('tests/Support/portal_guess_child.php'), base64_encode((string) json_encode($job))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            if ($proc === false) {
                throw new RuntimeException('could not start a child process');
            }
            $children[] = [$proc, $pipes];
        }
        $deadline = microtime(true) + 90;
        do {
            usleep(100_000);
            $waiting = (int) DB::selectOne("select count(*) as n from pg_locks where locktype = 'advisory' and not granted")->n;
        } while ($waiting < 10 && microtime(true) < $deadline);
        expect($waiting)->toBe(10);
        DB::select('select pg_advisory_unlock(?)', [$barrier]);

        $out = [];
        foreach ($children as [$proc, $pipes]) {
            $out[] = json_decode((string) stream_get_contents($pipes[1]), true) ?? ['error' => stream_get_contents($pipes[2])];
            proc_close($proc);
        }
        $children = [];
    } finally {
        foreach ($children as [$proc]) {
            if (is_resource($proc)) {
                proc_terminate($proc);
            }
        }
    }

    expect(array_column($out, 'signed_in'))->toBe(array_fill(0, 10, false));
    $row = ClientLoginCode::query()->findOrFail($code->id);
    expect($row->attempts)->toBe(5);
    expect($row->voided_at)->not->toBeNull();
    expect(ClientPerson::query()->withoutGlobalScopes()->findOrFail($person->id)->status)->toBe('invited');
});
