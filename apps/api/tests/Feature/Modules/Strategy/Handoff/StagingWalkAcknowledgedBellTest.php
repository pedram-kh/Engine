<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Subject\SubjectSet;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Models\HandoffBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk B11 (2026-12-21): the agency was told nothing when the creator acknowledged her brief (the notice did not exist).
 * Now: one bell, once per brief, no mail, to the person who sent it.
 */

/** @return array<string, mixed> */
function b11Sent(): array
{
    Mail::fake();
    $w = F::ready(['display_name' => 'Mira Novak']);
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    Mail::fake();   // the send's own mail is not what is measured here

    return $w;
}

function b11Acknowledge(array $w): void
{
    F::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/acknowledge")->assertOk();
}

it('rings once, for the sender only, by name, with the ids that open the creator\'s card, and mails nobody', function (): void {
    $w = b11Sent();
    $rival = User::factory()->agencyAdmin(Agency::factory()->createOne())->createOne();
    expect(Notification::query()->where('type', 'handoff.agency_alert')->count())->toBe(0);

    b11Acknowledge($w);
    b11Acknowledge($w);

    $rows = Notification::query()->where('type', 'handoff.agency_alert')->get();
    expect($rows)->toHaveCount(1);
    $row = $rows->firstOrFail();
    expect($row->recipient_user_id)->toBe($w['admin']->id)
        ->and($row->recipient_user_id)->not->toBe($rival->id)
        ->and($row->data)->toEqual([
            'kind' => 'acknowledged', 'brand_ulid' => $w['brand']->ulid, 'wave_ulid' => $w['wave']->ulid,
            'item' => $w['slot']->ulid, 'market' => DB::table('wave_markets')->where('id', $w['slot']->market_id)->value('ulid'),
            'creator_name' => 'Mira Novak',
        ]);
    Mail::assertNothingOutgoing();
});

it('goes to the agency\'s admins when the sender has left, and never to staff', function (): void {
    $w = b11Sent();
    HandoffBrief::query()->withoutGlobalScopes()->update(['sent_by_user_id' => $w['staff']->id]);   // no longer an admin or a manager

    b11Acknowledge($w);

    $to = Notification::query()->where('type', 'handoff.agency_alert')->pluck('recipient_user_id')->all();
    expect($to)->toContain($w['admin']->id)->and($to)->not->toContain($w['staff']->id);
});

it('a creator\'s erasure takes her name out of the row; the row and its ids stay', function (): void {
    $w = b11Sent();
    b11Acknowledge($w);
    $before = Notification::query()->where('type', 'handoff.agency_alert')->firstOrFail();
    expect($before->data)->toHaveKey('creator_name', 'Mira Novak');

    (new ErasureEngine)->run(SubjectSet::resolve($w['creator']->user));

    $after = Notification::query()->findOrFail($before->id);
    $stored = (string) json_encode($after->data);
    expect($stored)->not->toContain('Mira');
    expect($stored)->not->toContain('Novak');
    expect($after->data['creator_name'] ?? null)->toBeNull()
        ->and($after->data)->toHaveKey('kind', 'acknowledged')->toHaveKey('item', $w['slot']->ulid);
});
