<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1: the CHECK constraints of the two new tables. They exist only on PostgreSQL (the sqlite leg skips); the run on
 * `pl61_test` is the proof.
 */

beforeEach(function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL only');
    }
});

function insertNotice(?string $note): void
{
    DB::statement('SET session_replication_role = replica'); // throwaway test database: foreign keys are not the subject
    DB::table('assignment_not_selected_notices')->insert([
        'ulid' => strtoupper(substr(md5(uniqid('', true)), 0, 26)), 'agency_id' => 1, 'wave_id' => 1, 'assignment_id' => 1,
        'creator_id' => 1, 'note' => $note, 'created_by_user_id' => 1, 'created_at' => now(),
    ]);
}

it('accepts a 500-character note and no note, refuses 501', function (): void {
    insertNotice(str_repeat('a', 500));
    insertNotice(null);
    expect(DB::table('assignment_not_selected_notices')->count())->toBe(2);

    expect(fn () => DB::transaction(fn () => insertNotice(str_repeat('a', 501))))->toThrow(QueryException::class, 'chk_not_selected_notices_note_length');
});

it('the candidate marker: a reason and a revealed_at go together, and only known reasons', function (): void {
    DB::statement('SET session_replication_role = replica');
    $row = ['agency_id' => 1, 'creator_id' => 1, 'hidden' => true];
    DB::table('assignment_candidate_markers')->insert($row + ['assignment_id' => 1]);
    DB::table('assignment_candidate_markers')->insert($row + ['assignment_id' => 2, 'revealed_at' => now(), 'reveal_reason' => 'not_selected']);

    expect(fn () => DB::transaction(fn () => DB::table('assignment_candidate_markers')->insert($row + ['assignment_id' => 3, 'revealed_at' => now()])))
        ->toThrow(QueryException::class, 'chk_candidate_markers_pair')
        ->and(fn () => DB::transaction(fn () => DB::table('assignment_candidate_markers')->insert($row + ['assignment_id' => 4, 'revealed_at' => now(), 'reveal_reason' => 'because'])))
        ->toThrow(QueryException::class, 'chk_candidate_markers_reason');
});
