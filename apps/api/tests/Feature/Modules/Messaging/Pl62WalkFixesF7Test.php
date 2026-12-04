<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Messaging\Features\MessagesV2InboxEnabled;
use App\Modules\Messaging\Models\Message;
use App\Modules\Messaging\Models\MessageThread;
use App\Modules\Messaging\Models\RelationshipMessage;
use App\Modules\Messaging\Models\RelationshipThread;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 walk fix F7 (a)(b): the campaign Messages tab (the roll-up).
 *   a) an accepted applicant who was not told yet has no assignment thread, so she was never listed; now she has a row.
 *   b) a thread opens with system lines that the row never draws; counting them gave a "1" beside "No messages yet".
 */

function f7Rollup(array $w, $user): array
{
    Pl61Fixtures::allFlags();

    return Pl61Current::test()->actingAs($user)
        ->getJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/message-threads")
        ->assertOk()->json('data');
}

function f7Thread(array $w, string $name, bool $withHuman = false): MessageThread
{
    $one = Pl61Fixtures::creatorOnly($w, $name);
    $assignment = CampaignAssignment::factory()->createOne([
        'campaign_id' => $w['campaign']->id, 'agency_id' => $w['agency']->id, 'creator_id' => $one['creator']->id,
    ]);
    $thread = MessageThread::factory()->forAssignment($assignment)->createOne();
    Message::factory()->system('campaign_assignment.invited')->createOne(['thread_id' => $thread->id]);
    if ($withHuman) {
        Message::factory()->fromCreator()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $one['user']->id, 'body' => 'Hello']);
    }

    return $thread;
}

it('F7a: an accepted applicant who was not told yet is listed on the Messages tab', function (): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $astrid = Pl61Fixtures::applicant($w, 'Astrid');
    $pending = Pl61Fixtures::applicant($w, 'Petra');
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $astrid['application']), [])->assertCreated();

    $rows = f7Rollup($w, $w['admin']);
    $names = array_map(fn ($r) => $r['attributes']['creator']['display_name'], $rows);

    expect($names)->toContain('Astrid Lopez')->and($names)->not->toContain('Petra Lopez');
    $row = collect($rows)->firstWhere('attributes.creator.display_name', 'Astrid Lopez');
    expect($row['attributes']['assignment_id'])->not->toBeNull()
        ->and($row['attributes']['creator']['id'])->toBe($astrid['creator']->ulid)
        ->and($row['attributes']['last_message_preview'])->toBeNull()
        ->and($row['attributes']['unread_count'])->toBe(0);
});

it('F7a: a normal campaign never gains such a row', function (): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world(wave: false);
    f7Thread($w, 'Nora');

    expect(f7Rollup($w, $w['admin']))->toHaveCount(1);
});

it('F7b: on a wave campaign, system lines are not counted as unread; a message from a person is', function (): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    f7Thread($w, 'Sys');
    f7Thread($w, 'Human', withHuman: true);

    $by = collect(f7Rollup($w, $w['admin']))->keyBy('attributes.creator.display_name');

    expect($by['Sys Lopez']['attributes']['unread_count'])->toBe(0)
        ->and($by['Human Lopez']['attributes']['unread_count'])->toBe(1)
        ->and($by['Human Lopez']['attributes']['last_message_preview'])->toBe('Hello');
});

it('F7b: a normal campaign keeps counting system lines exactly as before', function (): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world(wave: false);
    f7Thread($w, 'Sys');

    expect(f7Rollup($w, $w['admin'])[0]['attributes']['unread_count'])->toBe(1);
});

/*
 * F7c: the main Messages page's brand and campaign filters. Their options came from existing assignment threads only, so a wave
 * campaign nobody had written on was not offered. With the hand-off on the agency's wave campaigns are always offered.
 */
function f7Facets(array $w): array
{
    Pl61Fixtures::allFlags();
    Feature::activate(MessagesV2InboxEnabled::NAME);

    return Pl61Current::test()->actingAs($w['admin'])
        ->getJson("/api/v1/agencies/{$w['agency']->ulid}/message-inbox")
        ->assertOk()->json('meta.facets');
}

it('F7c: a wave campaign with no thread is offered in both filters', function (): void {
    $w = Pl61Fixtures::world();

    $facets = f7Facets($w);

    expect(array_column($facets['campaigns'], 'id'))->toBe([$w['campaign']->ulid])
        ->and(array_column($facets['brands'], 'id'))->toBe([$w['brand']->ulid]);
});

it('F7c: a normal campaign with no thread is not offered, and neither is a wave one with the hand-off off', function (): void {
    $w = Pl61Fixtures::world(wave: false);
    expect(f7Facets($w)['campaigns'])->toBe([]);

    $v = Pl61Fixtures::world();
    f7Facets($v);
    Feature::deactivate(HandoffEnabled::NAME);
    $facets = Pl61Current::test()->actingAs($v['admin'])
        ->getJson("/api/v1/agencies/{$v['agency']->ulid}/message-inbox")->assertOk()->json('meta.facets');
    expect($facets['campaigns'])->toBe([]);
});

/*
 * A2: a direct conversation with an accepted-but-not-told applicant is listed on the main Messages page when the wave campaign is
 * chosen in the filter (and under Direct, where it always was). It stays out of a normal campaign's filter and of a flag-off wave.
 */
function a2Inbox(array $w, string $query): array
{
    Pl61Fixtures::allFlags();
    Feature::activate(MessagesV2InboxEnabled::NAME);

    $rows = Pl61Current::test()->actingAs($w['admin'])
        ->getJson("/api/v1/agencies/{$w['agency']->ulid}/message-inbox?{$query}")->assertOk()->json('data');

    return array_map(fn ($r) => $r['attributes']['creator']['display_name'], (array) $rows);
}

function a2Untold(array $w, string $name): void
{
    Pl61Fixtures::allFlags();
    $applicant = Pl61Fixtures::applicant($w, $name);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $applicant['application']), [])->assertCreated();
    $thread = RelationshipThread::factory()->createOne(['agency_id' => $w['agency']->id, 'creator_id' => $applicant['creator']->id]);
    RelationshipMessage::factory()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $w['admin']->id, 'body' => 'Hello Astrid']);
}

it('A2: the untold applicant is listed under the wave campaign filter, under Direct, and with no filter', function (): void {
    $w = Pl61Fixtures::world();
    a2Untold($w, 'Astrid');

    expect(a2Inbox($w, 'campaign[]='.$w['campaign']->ulid))->toBe(['Astrid Lopez'])
        ->and(a2Inbox($w, 'direct=1'))->toBe(['Astrid Lopez'])
        ->and(a2Inbox($w, ''))->toBe(['Astrid Lopez']);
});

it('A2: a pending applicant (not accepted) is not listed under the campaign filter', function (): void {
    $w = Pl61Fixtures::world();
    $pending = Pl61Fixtures::applicant($w, 'Petra');
    $thread = RelationshipThread::factory()->createOne(['agency_id' => $w['agency']->id, 'creator_id' => $pending['creator']->id]);
    RelationshipMessage::factory()->createOne(['thread_id' => $thread->id, 'sender_user_id' => $w['admin']->id, 'body' => 'Hi']);

    expect(a2Inbox($w, 'campaign[]='.$w['campaign']->ulid))->toBe([]);
});

it('A2: with the hand-off flag off the direct thread stays out of the campaign filter', function (): void {
    $w = Pl61Fixtures::world();
    a2Untold($w, 'Astrid');
    Feature::activate(MessagesV2InboxEnabled::NAME);
    Feature::deactivate(HandoffEnabled::NAME);

    $res = Pl61Current::test()->actingAs($w['admin'])
        ->getJson("/api/v1/agencies/{$w['agency']->ulid}/message-inbox?campaign[]=".$w['campaign']->ulid)->assertOk()->json('data');
    expect($res)->toBe([]);
});

it('A2: once the creator has been told, her direct thread leaves the campaign filter (her assignment thread takes over)', function (): void {
    $w = Pl61Fixtures::world();
    a2Untold($w, 'Astrid');
    expect(a2Inbox($w, 'campaign[]='.$w['campaign']->ulid))->toBe(['Astrid Lopez']);

    DB::table('assignment_candidate_markers')->update(['revealed_at' => now(), 'reveal_reason' => 'brief_sent']);

    expect(a2Inbox($w, 'campaign[]='.$w['campaign']->ulid))->toBe([])
        ->and(a2Inbox($w, 'direct=1'))->toBe(['Astrid Lopez']);
});

/*
 * A3: the agency's own read of the direct thread says `not_told` (only when true) for a creator accepted on a wave campaign and not told.
 */
function a3Meta(array $w, $creator): array
{
    return Pl61Current::test()->actingAs($w['admin'])
        ->getJson("/api/v1/agencies/{$w['agency']->ulid}/creators/{$creator->ulid}/relationship-messages")
        ->assertOk()->json('meta.thread');
}

it('A3: the direct thread says not_told for an untold applicant, and says nothing once she is told or with the flag off', function (): void {
    $w = Pl61Fixtures::world();
    a2Untold($w, 'Astrid');
    $astrid = Creator::query()->where('display_name', 'Astrid Lopez')->firstOrFail();

    expect(a3Meta($w, $astrid))->toHaveKey('not_told', true);

    Feature::deactivate(HandoffEnabled::NAME);
    expect(a3Meta($w, $astrid))->not->toHaveKey('not_told');
    Feature::activate(HandoffEnabled::NAME);

    DB::table('assignment_candidate_markers')->update(['revealed_at' => now(), 'reveal_reason' => 'brief_sent']);
    expect(a3Meta($w, $astrid))->not->toHaveKey('not_told');
});

it('A3: a pending applicant who was never accepted carries no not_told', function (): void {
    $w = Pl61Fixtures::world();
    Pl61Fixtures::allFlags();
    $pending = Pl61Fixtures::applicant($w, 'Petra');

    expect(a3Meta($w, $pending['creator']))->not->toHaveKey('not_told');
});
