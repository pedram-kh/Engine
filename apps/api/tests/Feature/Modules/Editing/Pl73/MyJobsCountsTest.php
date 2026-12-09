<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 walk, ruling C6 — My jobs shows the active jobs by default (not approved, script not removed); the "Assigned to me" tile
 * counts exactly that list. Pinned against the server's own list at two points: a job in review (counted, the control) and the same
 * job approved (finished: listed under "Show finished", not counted).
 */

/**
 * @param  array<string, mixed>  $w
 * @return array{tile: int, active: int, all: int}
 */
function pl73MyJobs(array $w): array
{
    $rows = F::as($w['editor'])->getJson(F::url($w, '/jobs?scope=mine'))->assertOk()->json('data');
    $counts = F::as($w['editor'])->getJson(F::url($w, '/jobs/counts'))->assertOk()->json('data');
    $active = array_filter($rows, static fn (array $r): bool => $r['state'] !== 'approved' && $r['script_removed'] !== true);

    return ['tile' => (int) $counts['assigned_to_me'], 'active' => count($active), 'all' => count($rows)];
}

it('the "Assigned to me" tile equals the active rows of the list: a job in review counts, the same job approved does not', function (): void {
    $w = R::inReview();
    expect(pl73MyJobs($w))->toBe(['tile' => 1, 'active' => 1, 'all' => 1]);

    R::approveAll($w);
    expect(pl73MyJobs($w))->toBe(['tile' => 0, 'active' => 0, 'all' => 1]);
});
