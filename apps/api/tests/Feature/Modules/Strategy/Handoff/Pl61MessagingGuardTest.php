<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Messaging\Models\Message;
use App\Modules\Messaging\Models\MessageThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 P2: the agency cannot write to, open or start a thread with a creator who has not been told yet (an applicant the agency
 * accepted). A normal campaign, and a wave campaign with the flag off, are untouched.
 */

function mg61Setup(bool $wave = true, bool $flags = true): array
{
    Mail::fake();
    $flags && Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world($wave);
    $a = Pl61Fixtures::applicant($w);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $a['creator']->id)->firstOrFail();
    $base = "/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments/{$assignment->ulid}/messages";

    return [$w, $a, $assignment, $base];
}

it('hidden applicant: send, open, attachments and read are refused with the explanation; no thread, no message', function (): void {
    [$w, , , $base] = mg61Setup();

    foreach ([['post', $base, ['body' => 'Hello']], ['get', $base, []], ['post', $base.'/attachments/init', []], ['post', $base.'/attachments/complete', []], ['post', $base.'/read', []]] as [$method, $url, $body]) {
        Pl61Fixtures::allFlags();
        $r = Pl61Current::test()->actingAs($w['admin'])->{$method.'Json'}($url, $body)->assertUnprocessable();
        $r->assertJsonPath('errors.0.code', 'message.creator_not_revealed');
        expect($r->json('errors.0.detail') ?? $r->json('errors.0.title'))->toContain('has not been told yet');
    }
    expect(MessageThread::query()->count())->toBe(0)->and(Message::query()->count())->toBe(0);
});

it('the system chat line is never written to a hidden thread (silent accept writes no thread at all)', function (): void {
    [, , $assignment] = mg61Setup();

    expect(MessageThread::query()->where('assignment_id', $assignment->id)->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('after the reveal (not selected) the agency can write again', function (): void {
    [$w, , $assignment, $base] = mg61Setup();
    AssignmentCandidateMarker::query()->where('assignment_id', $assignment->id)->update(['revealed_at' => now(), 'reveal_reason' => 'not_selected']);
    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($w['admin'])->postJson($base, ['body' => 'Hello'])->assertCreated();
});

it('a normal campaign: messaging is exactly as before (no marker is read)', function (): void {
    Mail::fake();
    $w = Pl61Fixtures::world(false);
    $a = Pl61Fixtures::applicant($w);
    $offer = ['agreed_fee_minor_units' => 100_00, 'agreed_fee_currency' => 'EUR', 'fee_per' => 'video'];
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), $offer)->assertCreated();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $a['creator']->id)->firstOrFail();
    $base = "/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments/{$assignment->ulid}/messages";

    $queries = [];
    DB::listen(function ($q) use (&$queries): void {
        $queries[] = $q->sql;
    });
    Pl61Current::test()->actingAs($w['admin'])->postJson($base, ['body' => 'Hello'])->assertCreated();

    expect(array_filter($queries, fn (string $q): bool => str_contains($q, 'assignment_candidate_markers')))->toBe([]);
});

it('A4: the agency CAN write to the hidden applicant in the direct thread; the creator reads it there; the assignment stays closed', function (): void {
    [$w, $a, $assignment, $base] = mg61Setup();
    $direct = "/api/v1/agencies/{$w['agency']->ulid}/creators/{$a['creator']->ulid}/relationship-messages";

    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($w['admin'])->postJson($direct, ['body' => 'Could you send a short intro?'])->assertCreated();
    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($a['user'])->getJson("/api/v1/creators/me/relationship-threads/{$w['agency']->ulid}/messages")
        ->assertOk()->assertJsonPath('data.0.attributes.body', 'Could you send a short intro?');
    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($w['admin'])->postJson($base, ['body' => 'Hello'])->assertUnprocessable()
        ->assertJsonPath('errors.0.code', 'message.creator_not_revealed');
    expect(MessageThread::query()->where('assignment_id', $assignment->id)->count())->toBe(0);
});
