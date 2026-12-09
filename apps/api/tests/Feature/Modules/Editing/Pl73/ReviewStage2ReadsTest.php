<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\WaveCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 Stage 2: the one read field the screens added. A job row names its wave creator (`slot`, the same id the board card drawer's
 * `wave_handoff.review.slot` carries), so the drawer finds this creator's job. An id only: no name, no e-mail address.
 */

it('a job row names its wave creator by id, the same id as the board drawer\'s slot; the editor sees it on their own job', function (): void {
    $w = F::approved();
    $slot = (string) WaveCreator::query()->withoutGlobalScopes()->whereKey($w['brief']->wave_creator_id)->value('ulid');
    expect($slot)->not->toBe('');

    $rows = F::as($w['manager'])->getJson(F::url($w, "/jobs?scope=all&wave={$w['wave']->ulid}"))->assertOk()->json('data');
    expect($rows)->toHaveCount(1)->and($rows[0]['slot'])->toBe($slot);

    // The editor's own list (after a claim) carries the same id; the field is a 26-character ulid and nothing else.
    F::claim($w, $w['job'])->assertOk();
    $mine = F::as($w['editor'])->getJson(F::url($w, '/jobs?scope=mine'))->assertOk()->json('data');
    expect($mine[0]['slot'])->toBe($slot)->and(strlen((string) $mine[0]['slot']))->toBe(26);
});
