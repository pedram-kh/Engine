<?php

declare(strict_types=1);

use App\Modules\Editing\Models\EditingRound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 walk, ruling C8 — "Round n" shows only while a round is open or after a resubmit. Every screen draws it from the job's
 * `round` (0 before any round; a round only ever closes by a resubmit), so the label follows the rounds exactly. Pinned here for the
 * walk's case: an APPROVED ad whose hook words change goes back to the agency's eye and opens NO round (no label); the label on
 * Dana's walk job comes from the earlier send-back of her ad 1 and Eli's resubmit (the positive control).
 */

/** @param  array<string, mixed>  $w */
function pl73ListRound(array $w): int
{
    return (int) F::as($w['manager'])->getJson(F::url($w, '/jobs'))->assertOk()->json('data.0.round');
}

it('an approved ad\'s hook words change: the ad is back in review, no round opens, the list says round 0 (no label)', function (): void {
    $w = R::inReview();
    R::approve($w, $w['ads'][0], $w['versions'][0])->assertOk();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
    R::review($w)->assertOk();   // the ads are brought in line on read, as on the walk

    expect(R::ad($w['ads'][0])->state)->toBe('in_review')
        ->and(R::job($w)->state)->toBe('in_review')
        ->and(EditingRound::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(pl73ListRound($w))->toBe(0);
});

it('control (Dana): an ad sent back, a new version, resubmit, then the hook change: round 1 stays, resubmitted, nothing open', function (): void {
    $w = R::inReview();
    R::approve($w, $w['ads'][1], $w['versions'][1])->assertOk();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    expect(pl73ListRound($w))->toBe(1);   // open: labelled
    R::reupload($w, $w['ads'][0]);
    R::resubmit($w)->assertOk();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
    R::review($w)->assertOk();

    expect(R::job($w)->state)->toBe('in_review')
        ->and(EditingRound::query()->withoutGlobalScopes()->pluck('state')->all())->toBe(['resubmitted'])
        ->and(pl73ListRound($w))->toBe(1);
});
