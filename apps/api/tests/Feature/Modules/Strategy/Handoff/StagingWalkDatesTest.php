<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveHandoffSetting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk B3 (2026-12-21): "Dates for creators" opened with dates that had already passed (go-live 1 January minus 18 and 16 days, on
 * 20 December). A usual date that has passed comes back empty and is never stored; a date somebody chose is served as it is.
 * The agency rule is the shipped one: film 18 days before go-live, upload 16.
 */

/** @return array<string, mixed> a ready world whose wave goes live in `$days` days */
function b3World(int $days): array
{
    Mail::fake();
    $w = F::ready();
    $w['wave']->forceFill(['go_live_on' => CarbonImmutable::today()->addDays($days)->toDateString()])->save();

    return $w;
}

function b3Url(array $w): string
{
    return '/api/v1/agencies/'.$w['agency']->ulid.'/brands/'.$w['brand']->ulid.'/waves/'.$w['wave']->ulid.'/strategy/handoff';
}

function b3Day(int $days): string
{
    return CarbonImmutable::today()->addDays($days)->toDateString();
}

it('offers a usual date up to and including today, and nothing once it has passed', function (int $goLive, ?int $film, ?int $upload, bool $passed): void {
    $w = b3World($goLive);

    $data = F::as($w['admin'])->getJson(b3Url($w))->assertOk()->json('data');

    expect($data['film_by_on'])->toBe($film === null ? null : b3Day($film))
        ->and($data['upload_by_on'])->toBe($upload === null ? null : b3Day($upload))
        ->and($data['usual_dates_passed'])->toBe($passed)
        ->and($data['stored'])->toBeFalse()
        ->and(WaveHandoffSetting::query()->count())->toBe(0);
})->with([
    'both ahead' => [19, 1, 3, false],
    'film by is today' => [18, 0, 2, false],
    'film by was yesterday' => [17, null, 1, true],
    'upload by is today' => [16, null, 0, true],
    'both passed (the walk)' => [12, null, null, true],
]);

it('saving only the notes stores no passed date, and stores the usual dates that are still ahead', function (): void {
    $w = b3World(17);

    F::as($w['admin'])->patchJson(b3Url($w), ['creator_notes' => 'Bring good light.'])->assertOk()
        ->assertJsonPath('data.film_by_on', null)->assertJsonPath('data.upload_by_on', b3Day(1))->assertJsonPath('data.creator_notes', 'Bring good light.');

    $row = WaveHandoffSetting::query()->firstOrFail();
    expect($row->film_by_on)->toBeNull()->and($row->upload_by_on?->toDateString())->toBe(b3Day(1));
});

it('new dates can be chosen when the usual ones have passed; the order and the go-live date still hold', function (): void {
    $w = b3World(12);

    F::as($w['admin'])->patchJson(b3Url($w), ['film_by_on' => b3Day(6), 'upload_by_on' => b3Day(4)])->assertStatus(422)->assertJsonPath('errors.0.code', 'handoff.dates_out_of_order');
    F::as($w['admin'])->patchJson(b3Url($w), ['film_by_on' => b3Day(6), 'upload_by_on' => b3Day(13)])->assertStatus(422)->assertJsonPath('errors.0.code', 'handoff.dates_out_of_order');
    F::as($w['admin'])->patchJson(b3Url($w), ['film_by_on' => b3Day(4), 'upload_by_on' => b3Day(6)])->assertOk()
        ->assertJsonPath('data.film_by_on', b3Day(4))->assertJsonPath('data.usual_dates_passed', false);
});

it('a date that was stored and has passed since is still served, so the screen can mark it', function (): void {
    $w = b3World(40);
    WaveHandoffSetting::query()->create(['agency_id' => $w['wave']->agency_id, 'wave_id' => $w['wave']->id, 'ack_by_on' => null, 'film_by_on' => b3Day(-6), 'upload_by_on' => b3Day(-4)]);

    F::as($w['admin'])->getJson(b3Url($w))->assertOk()
        ->assertJsonPath('data.film_by_on', b3Day(-6))->assertJsonPath('data.upload_by_on', b3Day(-4))->assertJsonPath('data.usual_dates_passed', false);
});

it('the Send dialog opens with empty dates, a send without them is refused, and a send with chosen dates goes out', function (): void {
    $w = b3World(12);

    F::as($w['admin'])->getJson(F::url($w, $w['slot'], '/preview'))->assertOk()
        ->assertJsonPath('data.dates.film_due_on', '')->assertJsonPath('data.dates.upload_due_on', '')
        ->assertJsonPath('data.blocked', null)->assertJsonPath('data.warnings', []);

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertStatus(422)->assertJsonPath('errors.0.code', 'handoff.date_in_the_past')
        ->assertJsonPath('errors.0.title', 'The usual dates have passed for this go-live. Please choose new ones.');
    expect(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(0);

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), ['ack_due_on' => b3Day(1), 'film_due_on' => b3Day(4), 'upload_due_on' => b3Day(6)])->assertCreated();
    $row = WaveHandoffSetting::query()->firstOrFail();   // the send creates the wave's row: no passed date in it
    expect(HandoffBrief::query()->withoutGlobalScopes()->firstOrFail()->upload_due_on->toDateString())->toBe(b3Day(6))
        ->and($row->film_by_on)->toBeNull()->and($row->upload_by_on)->toBeNull();
});
