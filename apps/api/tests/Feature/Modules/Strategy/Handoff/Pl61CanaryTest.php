<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\CampaignAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 R-D — THE CANARY. A creator whose application the agency accepted on a for-a-wave campaign (the assignment is
 * hidden) calls EVERY creator-facing route in the router, and the responses are compared with those of a creator whose
 * application is still pending: no id, timestamp or "accepted" signal of the assignment appears, and every list length and
 * count is equal.
 *
 * Creator-facing = `api/v1/creators/me/*` and the signed-in-user routes `api/v1/me*`. A route that is neither read-only nor
 * assignment-scoped is NOT called (account deletion, wizard writes, uploads...): it must be listed in NOT_CALLED with the
 * reason, so a NEW creator route fails this test until someone decides (the list is the canary's own tripwire).
 */

afterEach(fn () => Carbon::setTestNow());

const NOT_CALLED = [
    'POST api/v1/me/account-deletion' => 'deletes the account under test; reads no assignment',
    'PATCH api/v1/me' => 'profile write; reads no assignment',
    'PATCH api/v1/me/notification-preferences' => 'preferences write',
    'POST api/v1/me/notifications/read-all' => 'marks the caller\'s own rows read',
    'PATCH api/v1/me/notifications/{notification}/read' => 'own notification id only',
    'POST api/v1/me/push-tokens' => 'device token write',
    'DELETE api/v1/me/push-tokens' => 'device token write',
    'POST api/v1/creators/me/jobs/{campaign}/apply' => 'creates an application; no assignment read',
    'POST api/v1/creators/me/reopen' => 'wizard',
    'POST api/v1/creators/me/avatar' => 'upload',
    'DELETE api/v1/creators/me/avatar' => 'upload',
];

/** Non-GET routes that touch no assignment, by URI prefix. A new prefix is a new decision. */
const NOT_CALLED_PREFIXES = [
    'api/v1/creators/me/wizard' => 'onboarding wizard writes; no assignment',
    'api/v1/creators/me/portfolio' => 'portfolio writes; no assignment',
    'api/v1/creators/me/availability' => 'the calendar write; the read IS called (and must show no block, R-E)',
    'api/v1/creators/me/connection-requests' => 'agency connection requests; no assignment',
    'api/v1/creators/me/relationship-threads' => 'agency-level threads; no assignment',
];

/** @return list<array{method: string, uri: string}> */
function creatorRoutes(): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        $creatorFacing = str_starts_with($uri, 'api/v1/creators/me') || $uri === 'api/v1/me' || str_starts_with($uri, 'api/v1/me/');
        if (! $creatorFacing) {
            continue;
        }
        foreach ($route->methods() as $method) {
            if ($method === 'HEAD') {
                continue;
            }
            $out[] = ['method' => $method, 'uri' => $uri];
        }
    }
    usort($out, static fn (array $a, array $b): int => [$a['uri'], $a['method']] <=> [$b['uri'], $b['method']]);

    return $out;
}

function fill(string $uri, array $values): string
{
    return preg_replace_callback('/\{(\w+)\??\}/', static fn (array $m): string => $values[$m[1]] ?? '01JZZZZZZZZZZZZZZZZZZZZZZZ', $uri) ?? $uri;
}

/** Keys + list lengths + count-like numbers; every other scalar only by type. */
function signature(mixed $v, string $key = ''): mixed
{
    if (is_array($v)) {
        $isList = array_is_list($v);
        $out = [];
        foreach ($v as $k => $item) {
            $out[$k] = signature($item, (string) $k);
        }

        return $isList ? ['__list' => count($v), 'items' => array_map(null, $out)] : $out;
    }
    if (is_int($v) && preg_match('/count|total|unread|badge|per_page|last_page|page/i', $key) === 1) {
        return $v;
    }

    // null and string are the same "scalar": two factory creators differ in which profile fields are filled in.
    return $v === null || is_string($v) ? 'scalar' : get_debug_type($v);
}

/** @return array<string, array{status: int, body: string, json: mixed}> */
function sweep(TestCase $t, $user, array $values): array
{
    $results = [];
    foreach (creatorRoutes() as $r) {
        $label = $r['method'].' '.$r['uri'];
        if (array_key_exists($label, NOT_CALLED)) {
            continue;
        }
        if ($r['method'] !== 'GET' && ! str_contains($r['uri'], '{assignment}')) {
            foreach (NOT_CALLED_PREFIXES as $prefix => $why) {
                if (str_starts_with($r['uri'], $prefix)) {
                    continue 2;
                }
            }
        }
        $isRead = $r['method'] === 'GET';
        if (! $isRead && ! str_contains($r['uri'], '{assignment}')) {
            throw new RuntimeException("Unclassified creator route (decide: call it or list it in NOT_CALLED): {$label}");
        }
        $url = '/'.fill($r['uri'], $values);
        $response = $t->actingAs($user)->json($r['method'], $url, []);
        $results[$label] = ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'json' => $response->json()];
    }

    return $results;
}

function canaryWorld(): array
{
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::applicant($w, 'Maria');   // accepted by the agency, hidden
    $b = Pl61Fixtures::applicant($w, 'Petra');   // still pending
    // The accept happens days after the creators were made, so no timestamp of the assignment can equal one of a creator's own rows.
    Carbon::setTestNow(now()->addDays(3)->addMinutes(7));
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail();

    return [$w, $a, $b, $assignment];
}

/**
 * @param  array<string, array{status: int, body: string, json: mixed}>  $hidden
 * @param  array<string, array{status: int, body: string, json: mixed}>  $pending
 */
function canaryCompare(array $hidden, array $pending, CampaignAssignment $assignment, array $a): void
{
    $needles = array_filter([
        $assignment->ulid,
        $assignment->accepted_at?->toIso8601String(),
        $assignment->invited_at?->toIso8601String(),
        $assignment->created_at->toIso8601String(),
        $a['application']->refresh()->responded_at?->toIso8601String(),
    ]);

    expect(count($needles))->toBeGreaterThanOrEqual(3);

    foreach ($hidden as $label => $result) {
        foreach ($needles as $needle) {
            expect(str_contains($result['body'], $needle))->toBeFalse("{$label} leaks {$needle}");
        }
        expect(str_contains($result['body'], '"accepted"'))->toBeFalse("{$label} serves an accepted signal");
        expect(str_contains($result['body'], 'not_told_yet'))->toBeFalse("{$label} serves the agency-only not-told-yet signal");
        expect($result['status'])->toBe($pending[$label]['status'], "{$label}: status differs from the pending creator's");
        expect(signature($result['json']))->toEqual(signature($pending[$label]['json']), "{$label}: shape or count differs from the pending creator's");
    }
}

it('R-D: every creator-facing route, called as the accepted-but-hidden creator, reveals nothing and equals the pending creator\'s', function (): void {
    [$w, $a, $b, $assignment] = canaryWorld();
    $base = ['agency' => $w['agency']->ulid, 'campaign' => $w['campaign']->ulid];

    $hidden = sweep(Pl61Current::test(), $a['user'], $base + ['assignment' => $assignment->ulid]);
    $pending = sweep(Pl61Current::test(), $b['user'], $base + ['assignment' => $assignment->ulid]);

    expect(count($hidden))->toBeGreaterThan(20)->and(array_keys($hidden))->toBe(array_keys($pending));

    canaryCompare($hidden, $pending, $assignment, $a);

    // Every assignment-scoped route answers the hidden assignment as it answers one that does not exist (404, or the body
    // validation that runs first, 422): the equality with the pending creator above is the leak check, this is the floor.
    foreach ($hidden as $label => $result) {
        if (str_contains($label, '{assignment}')) {
            expect($result['status'])->toBeIn([404, 422], $label);
        }
    }
});

it('R-D (Stage 2): the agency-only `not_told_yet` signal is on no creator route, for the hidden creator or the pending one', function (): void {
    [$w, $a, $b, $assignment] = canaryWorld();
    $base = ['agency' => $w['agency']->ulid, 'campaign' => $w['campaign']->ulid, 'assignment' => $assignment->ulid];

    foreach ([$a, $b] as $who) {
        Pl61Fixtures::allFlags();
        $swept = sweep(Pl61Current::test(), $who['user'], $base);
        expect(count($swept))->toBeGreaterThan(20);
        foreach ($swept as $label => $result) {
            expect(str_contains($result['body'], 'not_told_yet'))->toBeFalse($label);
        }
    }
});

it('R-D (A4): after the agency has written to both creators in the direct thread, the accepted-but-hidden creator still equals the pending one', function (): void {
    [$w, $a, $b, $assignment] = canaryWorld();
    $base = ['agency' => $w['agency']->ulid, 'campaign' => $w['campaign']->ulid, 'assignment' => $assignment->ulid];

    // The messages are written hours after the accept, so no message timestamp can equal one of the assignment's.
    Carbon::setTestNow(now()->addHours(5)->addMinutes(13));
    foreach ([$a, $b] as $who) {
        Pl61Fixtures::allFlags();
        Pl61Current::test()->actingAs($w['admin'])
            ->postJson("/api/v1/agencies/{$w['agency']->ulid}/creators/{$who['creator']->ulid}/relationship-messages", ['body' => 'Hello, a question about your application.'])
            ->assertCreated();
    }

    Pl61Fixtures::allFlags();
    $hidden = sweep(Pl61Current::test(), $a['user'], $base);
    Pl61Fixtures::allFlags();
    $pending = sweep(Pl61Current::test(), $b['user'], $base);

    expect(array_keys($hidden))->toBe(array_keys($pending));
    expect($hidden['GET api/v1/creators/me/relationship-threads/{agency}/messages']['body'])->toContain('a question about your application');

    canaryCompare($hidden, $pending, $assignment, $a);
});
