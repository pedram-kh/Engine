<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 step a: the database's own backstops for the three new tables (PostgreSQL only; SQLite has the columns and the unique indexes,
 * not the CHECKs). Each bad row is refused by its constraint, named; a good row beside it goes in (control). The services refuse all of
 * these first (ReviewCommentsTest, ReviewDecisionsAndRoundsTest); this proves the database would too.
 */

/** @return array<string, mixed> the ids a row needs */
function pl73Ids(array $w): array
{
    $job = R::job($w);
    $ad = R::ad($w['ads'][0]);

    return ['agency_id' => $job->agency_id, 'job_id' => $job->id, 'ad_id' => $ad->id, 'ad_version_id' => $ad->current_version_id];
}

/** @param  array<string, mixed>  $row */
function pl73Insert(string $table, array $row): ?string
{
    try {
        DB::transaction(static fn () => DB::table($table)->insert($row + ['ulid' => (string) Str::ulid(), 'created_at' => now(), 'updated_at' => now()]));

        return null;
    } catch (QueryException $e) {
        return preg_match('/(chk_[a-z_]+|uq_[a-z_]+)/', $e->getMessage(), $m) === 1 ? $m[1] : 'other: '.substr($e->getMessage(), 0, 120);
    }
}

it('editing_comments: time, text, removed, drawing size, author kind and the request id are held by the database', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The CHECK constraints are PostgreSQL only.');
    }
    $w = R::inReview();
    $ok = pl73Ids($w) + ['author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'at_ms' => 10, 'body' => 'x', 'request_id' => 'req-schema-0001'];
    expect(pl73Insert('editing_comments', $ok))->toBeNull();   // control
    expect(pl73Insert('editing_comments', ['request_id' => 'req-schema-0002', 'at_ms' => 86_401_001] + $ok))->toBe('chk_ec_at')
        ->and(pl73Insert('editing_comments', ['request_id' => 'req-schema-0003', 'body' => str_repeat('a', 2001)] + $ok))->toBe('chk_ec_body')
        ->and(pl73Insert('editing_comments', ['request_id' => 'req-schema-0004', 'body' => ''] + $ok))->toBe('chk_ec_body')
        ->and(pl73Insert('editing_comments', ['request_id' => 'req-schema-0005', 'body' => null] + $ok))->toBe('chk_ec_removed')
        ->and(pl73Insert('editing_comments', ['request_id' => 'req-schema-0006', 'deleted_at' => now()] + $ok))->toBe('chk_ec_removed')
        ->and(pl73Insert('editing_comments', ['request_id' => 'req-schema-0007', 'drawing' => json_encode(['v' => 1, 'pad' => str_repeat('x', 16400)])] + $ok))->toBe('chk_ec_drawing')
        ->and(pl73Insert('editing_comments', ['request_id' => 'req-schema-0008', 'author_kind' => 'client'] + $ok))->toBe('chk_ec_author')
        ->and(pl73Insert('editing_comments', $ok))->toBe('uq_editing_comments_request');
});

it('editing_ad_decisions: the decision word, the note length, a note only with changes, the decider kind', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The CHECK constraints are PostgreSQL only.');
    }
    $w = R::inReview();
    $ok = pl73Ids($w) + ['decision' => 'changes_requested', 'note' => 'n', 'decided_by_kind' => 'agency', 'decided_by_user_id' => $w['manager']->id];
    expect(pl73Insert('editing_ad_decisions', $ok))->toBeNull();   // control
    expect(pl73Insert('editing_ad_decisions', ['decision' => 'maybe'] + $ok))->toBe('chk_ead_decision')
        ->and(pl73Insert('editing_ad_decisions', ['note' => str_repeat('n', 2001)] + $ok))->toBe('chk_ead_note')
        ->and(pl73Insert('editing_ad_decisions', ['decision' => 'approved'] + $ok))->toBe('chk_ead_note_kind')
        // PL-8: a client decision row with no client person and no submission breaks two CHECKs; PostgreSQL names the PL-8 one
        // (`chk_ead_client_submission`, a client decision only with its Submit). The decider CHECK is still pinned by an agency row that
        // names a client person.
        ->and(pl73Insert('editing_ad_decisions', ['decided_by_kind' => 'client'] + $ok))->toBe('chk_ead_client_submission')
        ->and(pl73Insert('editing_ad_decisions', ['decided_by_client_person_id' => PortalFixtures::person($w['brand'])->id] + $ok))->toBe('chk_ead_decided_by');
});

it('editing_rounds: one open round per job, numbers from 1 and unique, the state and reason words, resubmitted with its time', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The CHECK constraints are PostgreSQL only.');
    }
    $w = R::inReview();
    $ids = pl73Ids($w);
    $ok = ['agency_id' => $ids['agency_id'], 'job_id' => $ids['job_id'], 'number' => 1, 'state' => 'open', 'reason' => 'changes_requested', 'opened_by_kind' => 'agency', 'opened_by_user_id' => $w['manager']->id, 'opened_at' => now()];
    expect(pl73Insert('editing_rounds', $ok))->toBeNull();   // control
    expect(pl73Insert('editing_rounds', ['number' => 2] + $ok))->toBe('uq_editing_rounds_one_open')
        ->and(pl73Insert('editing_rounds', ['state' => 'resubmitted', 'resubmitted_at' => now()] + $ok))->toBe('uq_editing_rounds_number')
        ->and(pl73Insert('editing_rounds', ['number' => 0, 'state' => 'resubmitted', 'resubmitted_at' => now()] + $ok))->toBe('chk_er_number')
        ->and(pl73Insert('editing_rounds', ['number' => 3, 'state' => 'closed'] + $ok))->toBe('chk_er_state')
        ->and(pl73Insert('editing_rounds', ['number' => 3, 'state' => 'resubmitted', 'resubmitted_at' => now(), 'reason' => 'other'] + $ok))->toBe('chk_er_reason')
        ->and(pl73Insert('editing_rounds', ['number' => 3, 'state' => 'resubmitted'] + $ok))->toBe('chk_er_resubmitted')
        ->and(pl73Insert('editing_rounds', ['number' => 3, 'state' => 'resubmitted', 'resubmitted_at' => now(), 'opened_by_kind' => 'client'] + $ok))->toBe('chk_er_opened_by')
        ->and(pl73Insert('editing_rounds', ['number' => 3, 'state' => 'resubmitted', 'resubmitted_at' => now()] + $ok))->toBeNull();   // control
});
