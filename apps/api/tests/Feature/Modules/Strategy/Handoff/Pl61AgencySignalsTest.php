<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 Stage 2 — the two things the agency web needs from the server:
 *  (a) `features.handoff` on `/me` for an agency user, true only with all five flags (the key already exists for everyone);
 *  (b) `not_told_yet: true` on a wave slot whose creator has not been told (an applicant the agency accepted), served only on the
 *      agency's Creators step, only with all five flags, and on no other row.
 */

/** The keys of `features` at the pushed tip 15e742e3 plus `handoff` (added in Stage 1 and unchanged by Stage 2). */
const FEATURE_KEYS_61 = [
    'account_deletion', 'campaign_region_restriction', 'campaign_brand_exclusivity', 'assignment_offer_edit', 'messages_v2_inbox',
    'messages_v2_creator_inbox', 'waves', 'strategy', 'creators_scripts', 'portal', 'client_onboarding', 'handoff', 'messages_v2_edit_search', 'editing',
    // PL-8 Stage 1 Part 1: the client ad review flag's key (agency side only).
    'client_ad_review',
    // PL-9.1: the AI drafts flag's key (agency side only).
    'ai',
];

it('features.handoff for an agency user is true only with all five flags; the key set of /me is the pushed one for every user', function (): void {
    $admin = User::factory()->agencyAdmin()->createOne();
    $creator = User::factory()->creator()->createOne();
    $platform = User::factory()->platformAdmin()->createOne();
    $read = fn (User $u): array => Pl61Current::test()->actingAs($u, 'web')->getJson('/api/v1/me')->assertOk()->json('data.attributes.features');

    foreach ([$admin, $creator, $platform] as $user) {
        expect(array_keys($read($user)))->toBe(FEATURE_KEYS_61);
        expect($read($user)['handoff'])->toBeFalse();
    }

    Pl61Fixtures::allFlags();
    expect($read($admin)['handoff'])->toBeTrue()
        ->and($read($creator)['handoff'])->toBeTrue()
        ->and($read($platform)['handoff'])->toBeFalse();

    Pl61Fixtures::allFlags();
    Feature::deactivate(PortalEnabled::NAME);
    expect($read($admin)['handoff'])->toBeFalse();
});

it('not_told_yet is on the silent applicant\'s slot only, and only with all five flags', function (): void {
    Mail::fake();
    $w = F::world();
    Pl61Fixtures::allFlags();
    $w['campaign']->forceFill(['status' => 'active'])->save();
    $silent = Pl61Fixtures::applicant($w, 'Maria');
    $pending = Pl61Fixtures::applicant($w, 'Petra');
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $silent['application']), [])->assertCreated();
    F::slot($w, $silent['creator']);
    F::slot($w, $pending['creator']);
    $slots = fn (): array => agencySlots($w);

    Pl61Fixtures::allFlags();
    $rows = $slots();
    $told = array_values(array_filter($rows, static fn (array $r): bool => array_key_exists('not_told_yet', $r)));
    expect($told)->toHaveCount(1)->and($told[0]['not_told_yet'])->toBeTrue()->and($told[0]['detail'])->toBe('contracted');

    // The pending applicant's slot (no assignment yet) and every other row carry no such key.
    expect(count($rows))->toBe(2);

    // With any of the five flags off the key is not served at all.
    Feature::deactivate(PortalEnabled::NAME);
    $off = $slots();
    expect(array_filter($off, static fn (array $r): bool => array_key_exists('not_told_yet', $r)))->toBe([]);
    expect($pending['creator'])->not->toBeNull();
});

it('not_told_yet ends when the creator is told (not selected)', function (): void {
    Mail::fake();
    $w = F::world();
    Pl61Fixtures::allFlags();
    $w['campaign']->forceFill(['status' => 'active'])->save();
    $a = Pl61Fixtures::applicant($w, 'Maria');
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    $slot = F::slot($w, $a['creator']);

    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($w['admin'])->postJson(F::url($w, "{$slot->ulid}/not-selected"), [])->assertOk();
    Pl61Fixtures::allFlags();
    $rows = agencySlots($w);
    expect(array_filter($rows, static fn (array $r): bool => array_key_exists('not_told_yet', $r)))->toBe([]);
});

/**
 * @param  array<string, mixed>  $w
 * @return list<array<string, mixed>>
 */
function agencySlots(array $w): array
{
    $markets = Pl61Current::test()->actingAs($w['admin'])->getJson(F::url($w))->assertOk()->json('data.markets');
    $rows = [];
    foreach (is_array($markets) ? $markets : [] as $market) {
        foreach (is_array($market) ? ($market['slots'] ?? []) : [] as $slot) {
            if (is_array($slot)) {
                $rows[] = $slot;
            }
        }
    }

    return $rows;
}
