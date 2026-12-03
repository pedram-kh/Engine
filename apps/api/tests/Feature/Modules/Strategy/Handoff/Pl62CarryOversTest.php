<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\CampaignAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 S0: the carry-overs that touch no schema. C1 (the roll-up row carries the creator's id), C2 (a creator who applied and was then
 * invited reads the wave words on her job page, and a silent applicant still reads nothing).
 */

it('C1: the Messages roll-up row carries the creator id', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::applicant($w);
    Pl61Current::test()->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", [
        'creator_id' => $a['creator']->ulid, 'agreed_fee_minor_units' => 500_000, 'agreed_fee_currency' => 'EUR',
    ])->assertCreated();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail();
    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments/{$assignment->ulid}/messages", ['body' => 'Hello'])->assertCreated();

    Pl61Fixtures::allFlags();
    $rows = Pl61Current::test()->actingAs($w['admin'])->getJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/message-threads")->assertOk()->json('data');

    expect($rows)->toHaveCount(1)->and($rows[0]['attributes']['creator']['id'])->toBe($a['creator']->ulid);
});

it('C2: applied, then invited: the job page serves the wave words (invited, then candidate); a silent applicant has none', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::applicant($w);
    $b = Pl61Fixtures::applicant($w, 'Petra');
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $b['application']), [])->assertCreated();
    Pl61Current::test()->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", [
        'creator_id' => $a['creator']->ulid, 'agreed_fee_minor_units' => 500_000, 'agreed_fee_currency' => 'EUR',
    ])->assertCreated();

    $job = function ($user) use ($w): array {
        Pl61Fixtures::allFlags();

        return Pl61Current::test()->actingAs($user)->getJson("/api/v1/creators/me/jobs/{$w['campaign']->ulid}")->assertOk()->json('data.attributes');
    };

    $invited = $job($a['user']);
    expect($invited['wave_wording'])->toBeTrue()->and($invited['wave_status'])->toBe('invited')->and($invited['application_status'])->toBe('accepted');

    $silent = $job($b['user']);
    expect($silent)->not->toHaveKey('wave_status')->and($silent)->not->toHaveKey('wave_wording')->and($silent['application_status'])->toBe('pending');
});

it('C2: a normal campaign\'s job page gains no key', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world(false);
    $a = Pl61Fixtures::applicant($w);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), ['agreed_fee_minor_units' => 100_00, 'agreed_fee_currency' => 'EUR', 'fee_per' => 'video'])->assertCreated();

    Pl61Fixtures::allFlags();
    $job = Pl61Current::test()->actingAs($a['user'])->getJson("/api/v1/creators/me/jobs/{$w['campaign']->ulid}")->assertOk()->json('data.attributes');

    expect($job)->not->toHaveKey('wave_status')->and($job)->not->toHaveKey('wave_wording');
});
