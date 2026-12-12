<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-8 Stage 1 Part 1: the database's own backstops for the four new tables and the PL-8 columns of the three PL-7 tables (PostgreSQL
 * only for the CHECKs; the partial unique indexes exist on both engines). Each bad row is refused by its constraint, named; a good row
 * beside it goes in (control). The services refuse all of these first; this proves the database would too.
 */

/** @param  array<string, mixed>  $row */
function p8Insert(string $table, array $row): ?string
{
    try {
        DB::transaction(static fn () => DB::table($table)->insert($row + ['ulid' => (string) Str::ulid(), 'created_at' => now(), 'updated_at' => now()]));

        return null;
    } catch (QueryException $e) {
        return preg_match('/(chk_[a-z_]+|uq_[a-z_]+)/', $e->getMessage(), $m) === 1 ? $m[1] : 'other: '.substr($e->getMessage(), 0, 160);
    }
}

/** @return array<string, mixed> */
function p8SchemaWorld(): array
{
    if (DB::getDriverName() !== 'pgsql') {
        Assert::markTestSkipped('The CHECK constraints are PostgreSQL only.');
    }
    $w = P::approved();
    $w['batch'] = P::batch((string) P::send($w)->assertCreated()->json('data.id'));
    $w['item'] = P::items($w['batch']->ulid)[0];

    return $w;
}

it('client_ad_batches: the state word, the name and note lengths, the send count, withdrawn with its time; one live name per wave', function (): void {
    $w = p8SchemaWorld();
    $ok = ['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'name' => 'Schema one', 'sent_at' => now()];
    expect(p8Insert('client_ad_batches', $ok))->toBeNull();   // control
    expect(p8Insert('client_ad_batches', ['name' => 'B', 'state' => 'lost'] + $ok))->toBe('chk_cab_state')
        ->and(p8Insert('client_ad_batches', ['name' => ''] + $ok))->toBe('chk_cab_name')
        ->and(p8Insert('client_ad_batches', ['name' => 'C', 'note' => ''] + $ok))->toBe('chk_cab_note')
        ->and(p8Insert('client_ad_batches', ['name' => 'D', 'note' => str_repeat('n', 2001)] + $ok))->toBe('chk_cab_note')
        ->and(p8Insert('client_ad_batches', ['name' => 'E', 'send_count' => 0] + $ok))->toBe('chk_cab_send_count')
        ->and(p8Insert('client_ad_batches', ['name' => 'F', 'state' => 'withdrawn'] + $ok))->toBe('chk_cab_withdrawn')
        ->and(p8Insert('client_ad_batches', ['name' => 'G', 'withdrawn_at' => now()] + $ok))->toBe('chk_cab_withdrawn')
        ->and(p8Insert('client_ad_batches', ['name' => 'SCHEMA ONE'] + $ok))->toBe('uq_client_ad_batches_name')
        ->and(p8Insert('client_ad_batches', ['name' => 'SCHEMA ONE', 'state' => 'withdrawn', 'withdrawn_at' => now()] + $ok))->toBeNull();   // a withdrawn one may share it
});

it('client_ad_batch_items: the send number, the label length, one live item per ad and batch', function (): void {
    $w = p8SchemaWorld();
    $i = $w['item'];
    $ok = ['agency_id' => $i->agency_id, 'batch_id' => $i->batch_id, 'job_id' => $i->job_id, 'ad_id' => $i->ad_id, 'ad_version_id' => $i->ad_version_id, 'send_number' => 2, 'client_label' => 'Hook A'];
    expect(p8Insert('client_ad_batch_items', $ok))->toBe('uq_client_ad_batch_items_live');   // the first sending's item is still live
    DB::table('client_ad_batch_items')->where('id', $i->id)->update(['superseded_at' => now()]);
    expect(p8Insert('client_ad_batch_items', $ok))->toBeNull();   // control: once the first is superseded
    expect(p8Insert('client_ad_batch_items', ['send_number' => 0, 'superseded_at' => now()] + $ok))->toBe('chk_cabi_send_number')
        ->and(p8Insert('client_ad_batch_items', ['send_number' => 3, 'client_label' => '', 'superseded_at' => now()] + $ok))->toBe('chk_cabi_label')
        // Over 40: the column type (varchar 40) refuses it before the CHECK.
        ->and(p8Insert('client_ad_batch_items', ['send_number' => 4, 'client_label' => str_repeat('L', 41), 'superseded_at' => now()] + $ok))->toContain('value too long');
});

it('client_ad_drafts: the decision word, the note length, a note only with changes', function (): void {
    $w = p8SchemaWorld();
    $items = P::items($w['batch']->ulid);
    $ok = static fn (int $n): array => ['agency_id' => $items[$n]->agency_id, 'item_id' => $items[$n]->id, 'decision' => 'changes_requested', 'note' => 'n', 'client_person_id' => $w['zelda']->id, 'decided_at' => now()];
    expect(p8Insert('client_ad_drafts', $ok(0)))->toBeNull();   // control
    expect(p8Insert('client_ad_drafts', ['decision' => 'maybe'] + $ok(1)))->toBe('chk_cad_decision')
        ->and(p8Insert('client_ad_drafts', ['note' => str_repeat('n', 2001)] + $ok(1)))->toBe('chk_cad_note')
        ->and(p8Insert('client_ad_drafts', ['note' => ''] + $ok(1)))->toBe('chk_cad_note')
        ->and(p8Insert('client_ad_drafts', ['decision' => 'approved'] + $ok(1)))->toBe('chk_cad_note_kind');
});

it('editing_comments (PL-8 columns): the audience word, a client author only in the client conversation, the refs of each audience', function (): void {
    $w = p8SchemaWorld();
    $i = $w['item'];
    $base = ['agency_id' => $i->agency_id, 'job_id' => $i->job_id, 'ad_id' => $i->ad_id, 'ad_version_id' => $i->ad_version_id, 'at_ms' => 10, 'body' => 'x'];
    $client = $base + ['author_kind' => 'client', 'author_client_person_id' => $w['zelda']->id, 'audience' => 'client', 'batch_item_id' => $i->id];
    $internal = $base + ['author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'audience' => 'internal'];
    expect(p8Insert('editing_comments', $client + ['request_id' => 'req-p8-schema-01']))->toBeNull()   // controls
        ->and(p8Insert('editing_comments', $internal + ['request_id' => 'req-p8-schema-02']))->toBeNull();
    expect(p8Insert('editing_comments', ['audience' => 'public', 'request_id' => 'req-p8-schema-03'] + $internal))->toBe('chk_ec_audience')
        ->and(p8Insert('editing_comments', ['audience' => 'internal', 'batch_item_id' => null, 'request_id' => 'req-p8-schema-04'] + $client))->toBe('chk_ec_client_author')
        ->and(p8Insert('editing_comments', ['batch_item_id' => null, 'request_id' => 'req-p8-schema-05'] + $client))->toBe('chk_ec_audience_refs')
        ->and(p8Insert('editing_comments', ['batch_item_id' => $i->id, 'request_id' => 'req-p8-schema-06'] + $internal))->toBe('chk_ec_audience_refs');
    // R.6.2: only an internal comment can be held for a submission.
    $sub = DB::table('client_ad_submissions')->insertGetId(['ulid' => (string) Str::ulid(), 'agency_id' => $i->agency_id, 'batch_id' => $i->batch_id, 'send_number' => 1, 'client_person_id' => $w['zelda']->id, 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    expect(p8Insert('editing_comments', ['held_submission_id' => $sub, 'request_id' => 'req-p8-schema-07'] + $internal))->toBeNull()   // control
        ->and(p8Insert('editing_comments', ['held_submission_id' => $sub, 'request_id' => 'req-p8-schema-08'] + $client))->toBe('chk_ec_held')
        ->and(p8Insert('editing_comments', ['held_submission_id' => $sub + 999, 'request_id' => 'req-p8-schema-09'] + $internal))->toContain('fk_editing_comments_held');
});

it('editing_rounds and client_ad_submissions: a client round only with its Submit; one Submit per sending; the send number from 1', function (): void {
    $w = p8SchemaWorld();
    $b = $w['batch'];
    $sub = ['agency_id' => $b->agency_id, 'batch_id' => $b->id, 'send_number' => 1, 'client_person_id' => $w['zelda']->id, 'submitted_at' => now()];
    expect(p8Insert('client_ad_submissions', $sub))->toBeNull();   // control
    expect(p8Insert('client_ad_submissions', $sub))->toContain('client_ad_submissions')   // the unique (batch, send number)
        ->and(p8Insert('client_ad_submissions', ['send_number' => 0] + $sub))->toBe('chk_cas_send_number');
    $round = ['agency_id' => $b->agency_id, 'job_id' => $w['item']->job_id, 'number' => 7, 'state' => 'resubmitted', 'opened_by_kind' => 'agency',
        'opened_by_user_id' => $w['manager']->id, 'opened_at' => now(), 'resubmitted_at' => now()];
    expect(p8Insert('editing_rounds', ['reason' => 'client_feedback'] + $round))->toBe('chk_er_client_submission')
        ->and(p8Insert('editing_rounds', ['reason' => 'changes_requested', 'number' => 8, 'client_submission_id' => DB::table('client_ad_submissions')->value('id')] + $round))->toBe('chk_er_client_submission')
        ->and(p8Insert('editing_rounds', ['reason' => 'client_feedback', 'number' => 9, 'client_submission_id' => DB::table('client_ad_submissions')->value('id')] + $round))->toBeNull();   // control
});
