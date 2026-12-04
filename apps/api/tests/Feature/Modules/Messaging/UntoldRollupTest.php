<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Messaging\Models\RelationshipMessage;
use App\Modules\Messaging\Models\RelationshipThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-6.3 carry-over (tech-debt row 109): the campaign Messages tab shows the direct conversation's last message for an accepted-but-not-told applicant. */

function untoldRow(array $w, string $name): array
{
    Pl61Fixtures::allFlags();
    $rows = Pl61Current::test()->actingAs($w['admin'])->getJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/message-threads")->assertOk()->json('data');

    foreach ((array) $rows as $row) {
        if ($row['attributes']['creator']['display_name'] === $name) {
            return $row['attributes'];
        }
    }

    throw new RuntimeException("No row for {$name}.");
}

function untoldWorld(string $name = 'Astrid'): array
{
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $applicant = Pl61Fixtures::applicant($w, $name);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $applicant['application']), [])->assertCreated();

    return $w + ['creator' => $applicant['creator']];
}

it('row 109: the row of an untold applicant shows the last message of her direct conversation', function (): void {
    $w = untoldWorld();
    $thread = RelationshipThread::factory()->createOne(['agency_id' => $w['agency']->id, 'creator_id' => $w['creator']->id]);
    RelationshipMessage::factory()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $w['admin']->id, 'body' => 'Hello Astrid, first line']);
    RelationshipMessage::factory()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $w['admin']->id, 'body' => 'Hello Astrid, newest line']);

    $row = untoldRow($w, 'Astrid Lopez');
    expect($row['last_message_preview'])->toBe('Hello Astrid, newest line')->and($row['last_message_at'])->not->toBeNull()->and($row['last_message_is_deleted'])->toBeFalse()->and($row['unread_count'])->toBe(0);
});

it('row 109: nothing written means the row stays quiet; a deleted last message reads as deleted, never as text', function (): void {
    $w = untoldWorld();
    expect(untoldRow($w, 'Astrid Lopez')['last_message_preview'])->toBeNull();

    $thread = RelationshipThread::factory()->createOne(['agency_id' => $w['agency']->id, 'creator_id' => $w['creator']->id]);
    $m = RelationshipMessage::factory()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $w['admin']->id, 'body' => 'Secret words']);
    $m->delete();
    $row = untoldRow($w, 'Astrid Lopez');
    expect($row['last_message_preview'])->toBeNull()->and($row['last_message_is_deleted'])->toBeTrue();
});

it('row 109: another agency\'s direct conversation with the same creator is never shown', function (): void {
    $w = untoldWorld();
    $other = Agency::factory()->create();
    $thread = RelationshipThread::factory()->createOne(['agency_id' => $other->id, 'creator_id' => $w['creator']->id]);
    RelationshipMessage::factory()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $w['admin']->id, 'body' => 'From the other agency']);

    $row = untoldRow($w, 'Astrid Lopez');
    expect($row['last_message_preview'])->toBeNull()->and(json_encode($row))->not->toContain('other agency');
});
