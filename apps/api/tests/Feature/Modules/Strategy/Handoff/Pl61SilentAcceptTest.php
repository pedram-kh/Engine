<?php

declare(strict_types=1);

use App\Modules\Boards\Models\BoardCard;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Enums\CampaignApplicationStatus;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Messaging\Models\MessageThread;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 S4 (R-A, R-B, R-C, R-G, R-E for applicants): accepting an application on a for-a-wave campaign (flag on) makes the
 * creator a candidate directly, with no offer and no notice, hidden from the creator until PL-6.2 reveals it.
 */

it('accepts with an EMPTY body: candidate assignment, marker, no offer, no notice, no thread, no block', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::applicant($w);

    $this->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();

    $application = $a['application']->refresh();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail();

    expect($application->status)->toBe(CampaignApplicationStatus::Accepted)
        ->and($assignment->status)->toBe(AssignmentStatus::Contracted)
        // R-G: nothing an offer carries was created.
        ->and($assignment->agreed_fee_minor_units)->toBeNull()
        ->and($assignment->agreed_fee_currency)->toBeNull()
        ->and($assignment->fee_per)->toBeNull()
        ->and($assignment->offer_description)->toBeNull()
        ->and($assignment->offer_attachment_path)->toBeNull()
        ->and($assignment->deliverables)->toBeNull()
        ->and($assignment->posting_due_at)->toBeNull()
        ->and($assignment->draft_due_at)->toBeNull()
        ->and($assignment->contract_id)->toBeNull()
        ->and(AssignmentCandidateMarker::query()->where('assignment_id', $assignment->id)->whereNull('revealed_at')->count())->toBe(1);

    // R-A: nothing creator-visible was written.
    expect(Notification::query()->count())->toBe(0)
        ->and(MessageThread::query()->count())->toBe(0);
    Mail::assertNothingQueued();
    Mail::assertNothingSent();
    // R-E: no calendar block at application acceptance.
    expect(CreatorAvailabilityBlock::query()->count())->toBe(0);
    // The agency side counts them as accepted: a board card exists.
    expect(BoardCard::query()->count())->toBe(1);
});

it('R-C: the creator\'s application keeps reading pending on the jobs board, and the assignment is not reachable', function (): void {
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::applicant($w);
    $b = Pl61Fixtures::applicant($w, 'Petra');
    $this->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail();

    $job = fn ($user) => $this->actingAs($user)->getJson("/api/v1/creators/me/jobs/{$w['campaign']->ulid}")->assertOk()->json('data.attributes');
    $accepted = $job($a['user']);
    $pending = $job($b['user']);

    // The brand logo is a signed link whose signature carries the second it was made in: two requests a second apart (a slow CI
    // runner) differ only there, so compare the link without its query.
    $unsigned = function (array $row): array {
        if (isset($row['brand']['logo_url']) && is_string($row['brand']['logo_url'])) {
            $row['brand']['logo_url'] = strtok($row['brand']['logo_url'], '?');
        }

        return $row;
    };

    expect($accepted['application_status'])->toBe('pending')
        ->and($unsigned($accepted))->toEqual($unsigned(array_merge($pending, array_intersect_key($accepted, ['applicant_count' => 1]))))
        ->and(json_encode($accepted))->not->toContain($assignment->ulid);

    $this->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->assertOk()->assertExactJson(['data' => []]);
    $this->actingAs($a['user'])->getJson("/api/v1/creators/me/assignments/{$assignment->ulid}")->assertNotFound();
    $this->actingAs($a['user'])->postJson("/api/v1/creators/me/assignments/{$assignment->ulid}/accept")->assertNotFound();
});

it('a normal campaign (and a wave campaign with the flag off) still needs the offer and creates an invited assignment', function (bool $wave): void {
    Mail::fake();
    if ($wave) {
        // flag off: every other flag on, handoff_enabled stays off
        foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME] as $n) {
            Feature::activate($n);
        }
    } else {
        Pl61Fixtures::allFlags();
    }
    $w = Pl61Fixtures::world($wave);
    $a = Pl61Fixtures::applicant($w);

    $this->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertUnprocessable();
    $this->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), ['agreed_fee_minor_units' => 500_000, 'agreed_fee_currency' => 'EUR'])
        ->assertCreated()->assertJsonPath('data.attributes.status', 'invited');

    expect(AssignmentCandidateMarker::query()->count())->toBe(0)
        ->and(Notification::query()->where('recipient_user_id', $a['user']->id)->count())->toBeGreaterThan(0);
    $this->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->assertOk()->assertJsonCount(1, 'data');
})->with(['wave campaign, flag off' => [true], 'normal campaign, all on' => [false]]);
