<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61NormalScenario;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 S10 — a normal campaign (and a wave campaign with the hand-off flag off) behaves exactly as it did at the pushed tip
 * `15e742e3`. One fixed story (apply, accept the application, list and detail reads, creator accept, agency message, invite,
 * decline, re-invite, idempotent invite, reject, erased-row invite, draft submit, board) is run and compared with a golden file
 * RECORDED AT `15e742e3` (tests/Fixtures/pl61-normal-golden.json, made by running tests/Support/Pl61NormalScenario.php in a
 * checkout of that commit). Each step compares: status code, response body (ids, dates and signed urls scrubbed), mails (class,
 * outcome, subject, text), in-app rows (type and data) with the push each would send (title, body, data), chat lines, and the
 * NUMBER OF QUERIES. It also compares the final assignment rows, availability blocks, audit actions and the columns and indexes of
 * the five tables the feature sits next to. The inventory's rows A8 1 to 17 map as noted per test.
 *
 * To record again (only ever from `15e742e3`): copy Pl61NormalScenario.php into that checkout and dump `run()` / `edges()` as JSON.
 */

function golden61(): array
{
    return json_decode(Pl61NormalScenario::scrubBrandSlug((string) file_get_contents(base_path('tests/Fixtures/pl61-normal-golden.json'))), true, 512, JSON_THROW_ON_ERROR);
}

// A8 rows 3 to 10 and 14 to 17 for the invite, accept, decline, re-invite, apply, message, jobs, chat, push, draft and board paths.
dataset('stories', [
    'normal campaign, all flags off' => [false, 'off', 'normal-off'],
    'normal campaign, the four older flags on' => [false, 'four', 'normal-four'],
    'normal campaign, all five flags on (the flag is never read)' => [false, 'all', 'normal-four'],
    'wave campaign, hand-off flag off, older flags off' => [true, 'off', 'wave-off'],
    'wave campaign, hand-off flag off, the four older flags on' => [true, 'four', 'wave-four'],
]);

it('reproduces the story of 15e742e3 step by step, including the query counts', function (bool $wave, string $flags, string $key): void {
    $expected = golden61()[$key];
    $actual = Pl61NormalScenario::run(Pl61Current::test(), $wave, $flags);

    expect(array_keys($actual['steps']))->toBe(array_keys($expected['steps']));
    foreach ($expected['steps'] as $name => $step) {
        foreach (['status', 'body', 'mails', 'in_app', 'chat', 'queries'] as $part) {
            $got = $actual['steps'][$name][$part];
            $want = $step[$part];
            if ($name === 'agency_board') {
                $got = Pl61NormalScenario::canonicalBoard($got);
                $want = Pl61NormalScenario::canonicalBoard($want);
            }
            expect($got)->toEqual($want, "$key: step $name: $part");
        }
    }
    expect($actual['final_rows'])->toEqual($expected['final_rows'])
        ->and($actual['availability_blocks'])->toBe($expected['availability_blocks'])
        ->and($actual['audit_actions'])->toBe($expected['audit_actions']);
})->with('stories');

it('A8 row 17: no column or index of the neighbouring tables changed', function (): void {
    $actual = Pl61NormalScenario::run(Pl61Current::test(), false, 'off');

    expect($actual['schema'])->toEqual(golden61()['normal-off']['schema']);
});

it('A8 row 1: every old transition method leads from every status to the same place (or is refused) as at 15e742e3', function (): void {
    expect(Pl61NormalScenario::edges())->toEqual(golden61()['edges']);
});
