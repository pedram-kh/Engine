<?php

declare(strict_types=1);

use App\Core\Enums\Locale;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Campaigns\Mail\InviteReceivedMail;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Database\Factories\CreatorFactory;
use App\Modules\Creators\Features\MissingCreatorMailsEnabled;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Push\PushMessageFactory;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\WaveFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 S3 (ruling 2) — the wording for an INVITED creator on a for-a-wave campaign (flag on): mail, in-app data bag, push
 * copy, chat line key, and the 24 locales. A normal campaign and a wave campaign with the flag off keep today's strings.
 */

function allHandoffFlags(): void
{
    foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME, HandoffEnabled::NAME, MissingCreatorMailsEnabled::NAME] as $name) {
        Feature::activate($name);
    }
}

/** @return array{w: array<string, mixed>, agency: Agency, admin: User, creator: Creator, creatorUser: User} */
function wording61World(): array
{
    $w = WaveFixtures::world();
    $creatorUser = User::factory()->creator()->createOne(['name' => 'Maria', 'preferred_language' => 'de']);
    $creator = CreatorFactory::new()->approved()->createOne(['user_id' => $creatorUser->id, 'display_name' => 'Maria Lopez']);

    return ['w' => $w, 'agency' => $w['agency'], 'admin' => $w['admin'], 'creator' => $creator, 'creatorUser' => $creatorUser];
}

function invite61(array $s, Campaign $campaign): void
{
    Pl61Current::test()->actingAs($s['admin'])
        ->postJson("/api/v1/agencies/{$s['agency']->ulid}/campaigns/{$campaign->ulid}/assignments", [
            'creator_id' => $s['creator']->ulid,
            'agreed_fee_minor_units' => 500_000,
            'agreed_fee_currency' => 'EUR',
        ])->assertCreated();
}

it('wave campaign, flag on: the invite mail is the candidate wording, the in-app bag carries wave, push copy is the candidate variant', function (): void {
    Mail::fake();
    allHandoffFlags();
    $s = wording61World();
    $campaign = WaveFixtures::waveCampaign($s['agency'], $s['w']['brand'], 'active', 'Spring wave');

    invite61($s, $campaign);

    Mail::assertQueued(InviteReceivedMail::class, fn (InviteReceivedMail $m): bool => $m->outcome === 'candidate' && $m->envelope()->subject !== 'campaigns.assignment_notifications.invite_received.email.subject_candidate' && str_contains((string) $m->envelope()->subject, 'Spring wave'));
    $row = Notification::query()->where('type', NotificationType::AssignmentInvited->value)->firstOrFail();
    expect($row->data)->toHaveKey('wave', true);

    $push = app(PushMessageFactory::class)->make(NotificationType::AssignmentInvited, $s['creatorUser'], $row->data ?? []);
    expect($push?->title)->toBe(trans('push.assignment_invited_candidate.title', [], 'de'))
        ->and($push?->data)->not->toHaveKey('wave');
});

it('normal campaign with everything on, and wave campaign with the flag off: today\'s wording and today\'s bag', function (bool $wave): void {
    Mail::fake();
    if ($wave) {
        foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME, MissingCreatorMailsEnabled::NAME] as $n) {
            Feature::activate($n); // handoff_enabled stays OFF
        }
    } else {
        allHandoffFlags();
    }
    $s = wording61World();
    $campaign = $wave
        ? WaveFixtures::waveCampaign($s['agency'], $s['w']['brand'], 'active')
        : WaveFixtures::campaign($s['agency'], $s['w']['brand'], 'active');

    invite61($s, $campaign);

    Mail::assertQueued(InviteReceivedMail::class, fn (InviteReceivedMail $m): bool => $m->outcome === 'fresh');
    $assignment = CampaignAssignment::query()->firstOrFail();
    $row = Notification::query()->where('type', NotificationType::AssignmentInvited->value)->firstOrFail();
    expect($row->data)->toEqual([
        'campaign_name' => $campaign->name,
        'creator_name' => 'Maria Lopez',
        'assignment_ulid' => $assignment->ulid,
    ]);

    $push = app(PushMessageFactory::class)->make(NotificationType::AssignmentInvited, $s['creatorUser'], $row->data ?? []);
    expect($push?->title)->toBe(trans('push.assignment_invited.title', [], 'de'));
})->with(['wave campaign, flag off' => [true], 'normal campaign, all on' => [false]]);

it('candidate copy exists and differs from English in all 23 other locales (mail, push, chat line)', function (string $locale): void {
    foreach (['subject_candidate', 'body_candidate', 'subject_re_offer_candidate', 'body_re_offer_candidate', 'cta_candidate'] as $k) {
        $key = "campaigns.assignment_notifications.invite_received.email.{$k}";
        expect(trans($key, [], $locale))->not->toBe($key);
        expect(trans($key, [], $locale))->not->toBe(trans($key, [], 'en'), "{$locale} {$k}");
    }
    foreach (['push.assignment_invited_candidate.title', 'push.assignment_invited_candidate.body', 'messages.system.assignment.contracted_as_candidate'] as $key) {
        expect(trans($key, [], $locale))->not->toBe($key);
        expect(trans($key, [], $locale))->not->toBe(trans($key, [], 'en'), "{$locale} {$key}");
    }
    // placeholders survive translation
    expect(trans('campaigns.assignment_notifications.invite_received.email.body_candidate', ['campaign' => 'ZZZ'], $locale))->toContain('ZZZ')
        ->and(trans('push.assignment_invited_candidate.body', ['campaign_name' => 'ZZZ'], $locale))->toContain('ZZZ');

    $previous = App::getLocale();
    App::setLocale($locale);
    try {
        $html = (string) (new InviteReceivedMail('Maria', 'ZZZ', 'candidate', '01JASSIGNMENTULID'))->render();
    } finally {
        App::setLocale($previous);
    }
    expect($html)->toContain('ZZZ')->toContain(trans('campaigns.assignment_notifications.invite_received.email.cta_candidate', [], $locale));
})->with(array_values(array_diff(array_map(static fn (Locale $l): string => $l->value, Locale::cases()), ['en'])));

it('English candidate wording is exactly the ruled text', function (): void {
    expect(trans('campaigns.assignment_notifications.invite_received.email.body_candidate', ['campaign' => 'X'], 'en'))
        ->toContain('subject to the brand\'s approval')
        ->and(trans('messages.system.assignment.contracted_as_candidate', [], 'en'))->toBe('Accepted as a candidate, subject to the brand\'s approval.');
});
