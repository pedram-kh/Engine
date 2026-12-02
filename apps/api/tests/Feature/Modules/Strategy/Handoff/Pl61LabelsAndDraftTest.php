<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Messaging\Models\Message;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 S5 (rulings 4, 11) and S9 (ruling 12): the words a creator is served on a wave campaign, "contracted" never, and
 * no draft form. A normal campaign's rows carry no wave keys and the same status words as before.
 */

function inviteAndAccept61(array $w, array $a, bool $accept = true): CampaignAssignment
{
    Pl61Current::test()->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", [
        'creator_id' => $a['creator']->ulid,
        'agreed_fee_minor_units' => 500_000,
        'agreed_fee_currency' => 'EUR',
    ])->assertCreated();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail();
    if ($accept) {
        Pl61Current::test()->actingAs($a['user'])->postJson("/api/v1/creators/me/assignments/{$assignment->ulid}/accept")->assertOk();
    }

    return $assignment->refresh();
}

it('wave campaign: invited creator is Invited, then Candidate; "contracted" is served as accepted, never as contracted', function (): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::creatorOnly($w, 'Maria');

    $assignment = inviteAndAccept61($w, $a, accept: false);
    $row = $this->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->assertOk()->json('data.0.attributes');
    expect($row['wave_wording'])->toBeTrue()->and($row['wave_status'])->toBe('invited')->and($row['status'])->toBe('invited');

    $this->actingAs($a['user'])->postJson("/api/v1/creators/me/assignments/{$assignment->ulid}/accept")->assertOk();
    expect($assignment->refresh()->status)->toBe(AssignmentStatus::Contracted); // the machine's own state (agency side)

    $list = $this->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->json('data.0.attributes');
    $show = $this->actingAs($a['user'])->getJson("/api/v1/creators/me/assignments/{$assignment->ulid}")->assertOk()->json('data.attributes');
    foreach ([$list, $show] as $attributes) {
        expect($attributes['wave_status'])->toBe('candidate')->and($attributes['status'])->toBe('accepted');
    }
    expect(json_encode([$list, $show]))->not->toContain('contracted');
});

it('wave campaign: the draft form is refused (S9)', function (): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::creatorOnly($w, 'Maria');
    $assignment = inviteAndAccept61($w, $a);

    $this->actingAs($a['user'])->postJson("/api/v1/creators/me/assignments/{$assignment->ulid}/drafts", ['caption' => 'x', 'links' => [['url' => 'https://example.com/v']]])
        ->assertUnprocessable()->assertJsonPath('errors.0.code', 'assignment.draft_not_for_wave');
});

it('normal campaign and wave campaign with the flag off: no wave keys, "contracted" served as before, draft form allowed', function (bool $wave): void {
    if ($wave) {
        foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME] as $n) {
            Feature::activate($n);
        }
    } else {
        Pl61Fixtures::allFlags();
    }
    $w = Pl61Fixtures::world($wave);
    $a = Pl61Fixtures::creatorOnly($w, 'Maria');
    $assignment = inviteAndAccept61($w, $a);

    $list = $this->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->json('data.0.attributes');
    $show = $this->actingAs($a['user'])->getJson("/api/v1/creators/me/assignments/{$assignment->ulid}")->json('data.attributes');
    foreach ([$list, $show] as $attributes) {
        expect($attributes)->not->toHaveKey('wave_wording')->and($attributes)->not->toHaveKey('wave_status')->and($attributes['status'])->toBe($assignment->status->value);
    }

    $this->actingAs($a['user'])->postJson("/api/v1/creators/me/assignments/{$assignment->ulid}/drafts", ['caption' => 'x', 'links' => [['url' => 'https://example.com/v']]])
        ->assertStatus(201);
})->with(['wave campaign, flag off' => [true], 'normal campaign, all on' => [false]]);

it('chat line: an invited creator\'s accept on a wave campaign writes the candidate line; a normal campaign keeps today\'s line', function (bool $wave): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world($wave);
    $a = Pl61Fixtures::creatorOnly($w, 'Maria');
    inviteAndAccept61($w, $a);

    $keys = Message::query()->whereNotNull('system_event_key')->pluck('system_event_key')->all();

    expect($keys)->toContain($wave ? 'assignment.contracted_as_candidate' : 'assignment.contracted_without_contract')
        ->and($keys)->not->toContain($wave ? 'assignment.contracted_without_contract' : 'assignment.contracted_as_candidate');
})->with(['wave campaign' => [true], 'normal campaign' => [false]]);
