<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 walk fix F8: what the creator's brief page is given.
 *   - "The overall setting of the video" travels with the SENT version (the snapshot made when the script was approved);
 *   - the time zone is named only when the creator has stored one ('UTC' is the column's default, so it names none).
 */

function f8Brief(array $w): array
{
    return F::as(User::query()->whereKey($w['creator']->user_id)->firstOrFail())->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief")->assertOk()->json('data');
}

it('F8: a setting written on the script before the version is approved reaches the sent brief', function (): void {
    Mail::fake();
    $w = F::ready();
    $w['script']->forceFill(['setting' => 'A kitchen at lunchtime.'])->save();
    F::newApprovedVersion($w, $w['script'], 'With a setting');
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    expect(f8Brief($w)['scripts'][0]['brief']['setting'])->toBe('A kitchen at lunchtime.');
});

it('F8: a creator with no stored zone is given none; one with a zone is given it, and her dates end in it', function (): void {
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    expect(f8Brief($w)['dates']['time_zone'])->toBeNull();

    User::query()->whereKey($w['creator']->user_id)->update(['timezone' => 'Europe/Lisbon']);
    expect(f8Brief($w)['dates']['time_zone'])->toBe('Europe/Lisbon');
});
