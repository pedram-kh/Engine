<?php

declare(strict_types=1);

use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Handoff\Mail\HandoffBriefMail;
use App\Modules\Strategy\Models\HandoffBrief;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 walk fix F9. Walk finding: "Overdue sent no e-mail". The cause found: a brief is overdue only when its acknowledge date has
 * ENDED; the walk ran the sweep for the acknowledge date itself ("2026-12-08" is midnight, the START of that day), so the creator
 * had a whole day left and the sweep rightly said nothing. These tests pin both halves with the walk's own date (Hana: 8 December):
 * the date itself says nothing; the next morning queues exactly one "please acknowledge" mail to her address, and tells the sender.
 */

function f9Sweep(string $now): void
{
    F::allFlags();
    Artisan::call('handoff:sweep', ['--now' => CarbonImmutable::parse($now, 'UTC')->toIso8601String()]);
}

it('F9: on the acknowledge date itself nothing is overdue; the next morning the creator is mailed once and the sender is told', function (): void {
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    HandoffBrief::query()->withoutGlobalScopes()->update(['ack_due_on' => '2026-12-08']);
    Mail::fake();

    f9Sweep('2026-12-08 00:00:00');
    f9Sweep('2026-12-08 12:00:00');
    Mail::assertNotQueued(HandoffBriefMail::class);

    f9Sweep('2026-12-09 09:00:00');
    f9Sweep('2026-12-10 09:00:00');
    Mail::assertQueued(HandoffBriefMail::class, 1);
    Mail::assertQueued(
        HandoffBriefMail::class,
        fn (HandoffBriefMail $m): bool => $m->kind === HandoffBriefMail::OVERDUE && $m->hasTo($w['creator']->user->email),
    );
    expect(Notification::query()->where('type', 'handoff.ack_overdue')->count())->toBe(1)
        ->and(Notification::query()->where('type', 'handoff.agency_alert')->where('recipient_user_id', $w['admin']->id)->count())->toBe(1);
});

it('F9: the agency alert is in-app only and follows the sender\'s own in-app preference', function (): void {
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    HandoffBrief::query()->withoutGlobalScopes()->update(['ack_due_on' => '2026-12-08']);
    Mail::fake();
    DB::table('user_notification_preferences')->insert([
        'user_id' => $w['admin']->id, 'type' => 'handoff.agency_alert', 'channel' => 'in_app', 'is_enabled' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    f9Sweep('2026-12-09 09:00:00');

    expect(Notification::query()->where('type', 'handoff.agency_alert')->count())->toBe(0);
    Mail::assertQueued(HandoffBriefMail::class, 1);   // the creator's mail is not the agency's preference
    Mail::assertNotSent(Mailable::class, fn ($m) => $m->hasTo($w['admin']->email));
});
