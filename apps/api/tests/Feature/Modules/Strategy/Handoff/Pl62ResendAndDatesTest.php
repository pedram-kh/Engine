<?php

declare(strict_types=1);

use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Models\HandoffBrief;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-6.2 S6 (Q8): Send again, Send update (nothing pending), Change dates. */

function resendWorld(): array
{
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    return $w;
}

it('Send again tells the creator again, writes no new version, and is refused when asked twice within minutes', function (): void {
    $w = resendWorld();
    Cache::flush();
    $before = Notification::query()->where('type', 'handoff.brief_sent')->count();

    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/resend'), [])->assertOk();
    $again = F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/resend'), []);

    expect(Notification::query()->where('type', 'handoff.brief_sent')->count())->toBe($before + 1)
        ->and(HandoffBrief::query()->withoutGlobalScopes()->firstOrFail()->current_version)->toBe(1)
        ->and($again->getStatusCode())->toBe(429)
        ->and($again->json('errors.0.code'))->toBe('handoff.resend_too_soon');
});

it('Send update with nothing new is refused plainly', function (): void {
    $w = resendWorld();

    $r = F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/update'), []);

    expect($r->getStatusCode())->toBe(409)->and($r->json('errors.0.code'))->toBe('handoff.no_update_pending');
});

it('Change dates: the calendar entry follows the upload-by date, the creator is told, order and the past are refused, an unchanged date is a no-op', function (): void {
    $w = resendWorld();
    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    $newUpload = CarbonImmutable::parse($brief->upload_due_on->toDateString())->addDays(5)->toDateString();
    $told = Notification::query()->where('type', 'handoff.brief_updated')->count();

    F::as($w['admin'])->patchJson(F::url($w, $w['slot'], '/dates'), ['upload_due_on' => $newUpload])->assertOk();

    $entry = CreatorAvailabilityBlock::query()->withoutGlobalScopes()->where('assignment_id', $w['assignment']->id)->firstOrFail();
    expect($entry->ends_at->toDateString())->toBe($newUpload)
        ->and(Notification::query()->where('type', 'handoff.brief_updated')->count())->toBe($told + 1);

    $r = F::as($w['admin'])->patchJson(F::url($w, $w['slot'], '/dates'), ['upload_due_on' => $newUpload]);
    $r->assertOk();
    expect(Notification::query()->where('type', 'handoff.brief_updated')->count())->toBe($told + 1);

    expect(F::as($w['admin'])->patchJson(F::url($w, $w['slot'], '/dates'), ['upload_due_on' => CarbonImmutable::today()->subDay()->toDateString()])->json('errors.0.code'))->toBe('handoff.date_in_the_past')
        ->and(F::as($w['admin'])->patchJson(F::url($w, $w['slot'], '/dates'), ['ack_due_on' => CarbonImmutable::parse($newUpload)->addDay()->toDateString()])->json('errors.0.code'))->toBe('handoff.dates_out_of_order');
});

it('Change dates before any send says "not sent"', function (): void {
    Mail::fake();
    $w = F::ready();

    $r = F::as($w['admin'])->patchJson(F::url($w, $w['slot'], '/dates'), ['upload_due_on' => CarbonImmutable::today()->addDays(50)->toDateString()]);

    expect($r->getStatusCode())->toBeIn([404, 409, 422])->and($r->json('errors.0.code'))->toBe('handoff.not_sent');
});
