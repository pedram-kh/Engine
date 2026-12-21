<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\PortalWorld;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk B4 (2026-12-21): the step bar never ticked USPs, Personas and the Messaging matrix. The header now says the client's current
 * decision on each whole section. Shown only: it opens and locks nothing.
 */

function b4Answer(array $w, string $path, string $status): void
{
    $body = ['status' => $status, 'request_id' => (string) Str::uuid()] + ($status === 'changes_requested' ? ['reason' => 'Please change the second one'] : []);
    $w['anna']->post("waves/{$w['wave']->ulid}/{$path}/answer", $body)->assertOk();
}

/** @return array<string, string|null> section key (`usps`, or market code + section) => decision */
function b4Decisions(array $w): array
{
    $header = $w['anna']->get("waves/{$w['wave']->ulid}")->assertOk()->json('data');
    $out = ['usps' => $header['usps']['decision']];
    foreach ($header['markets'] as $market) {
        foreach ($market['sections'] as $section) {
            $out[$market['id'].'/'.$section['section']] = $section['decision'];
        }
    }

    return $out;
}

it('shows approved, changes requested and undone for USPs, Personas and the Matrix, each on its own', function (string $section): void {
    $w = PortalWorld::build();
    $key = $section === 'usps' ? 'usps' : $w['sk'].'/'.$section;
    $path = $section === 'usps' ? 'usps' : "markets/{$w['sk']}/{$section}";
    $others = static fn (array $d): array => array_filter($d, static fn (string $k): bool => $k !== $key, ARRAY_FILTER_USE_KEY);
    $before = b4Decisions($w);
    expect($before)->toHaveKey($key)->and($before[$key])->toBeNull();

    foreach (['approved' => 'approved', 'changes_requested' => 'changes_requested', 'withdrawn' => null] as $status => $shown) {
        b4Answer($w, $path, $status);
        $now = b4Decisions($w);
        expect($now[$key])->toBe($shown)
            ->and($others($now))->toBe($others($before));   // no other section and no other market moved
    }
})->with(['usps', 'personas', 'matrix']);

it('a section answered item by item carries no section decision', function (): void {
    $w = PortalWorld::build();
    $all = b4Decisions($w);
    foreach (['concepts', 'creators', 'scripts'] as $section) {
        expect($all)->toHaveKey($w['sk'].'/'.$section)->and($all[$w['sk'].'/'.$section])->toBeNull();
    }
});
