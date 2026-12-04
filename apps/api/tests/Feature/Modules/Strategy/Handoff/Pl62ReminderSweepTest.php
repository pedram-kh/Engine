<?php

declare(strict_types=1);

use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Handoff\Mail\HandoffBriefMail;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefReminder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 S8 (Q6, Q9, H7): the sweeper. One reminder the day before each of the three dates; "date passed" for the acknowledge date
 * ONLY; the day is the creator's; reminders have no mail path; the overdue notice does and the preference applies; every reminder
 * once.
 */

function sweepWorld(): array
{
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    Mail::fake();   // the "brief received" mail of the send is not what these tests count

    return $w + ['brief' => $brief, 'ack' => CarbonImmutable::parse($brief->ack_due_on->toDateString()), 'film' => CarbonImmutable::parse($brief->film_due_on->toDateString()), 'upload' => CarbonImmutable::parse($brief->upload_due_on->toDateString())];
}

function sweepAt(CarbonImmutable $now, array $options = []): string
{
    F::allFlags();
    Artisan::call('handoff:sweep', ['--now' => $now->toIso8601String()] + $options);

    return trim(Artisan::output());
}

function told(string $type): int
{
    return Notification::query()->where('type', $type)->count();
}

it('sends the reminder the day before each date, each once, and says which date it is for', function (): void {
    $w = sweepWorld();
    $at = static fn ($date, string $time = '09:00:00') => CarbonImmutable::parse($date->toDateString().' '.$time, 'UTC');

    sweepAt($at($w['ack']->subDay()));
    sweepAt($at($w['ack']->subDay(), '18:00:00'));
    expect(told('handoff.reminder_sent'))->toBe(1)
        ->and(data_get(Notification::query()->where('type', 'handoff.reminder_sent')->firstOrFail()->data, 'kind'))->toBe('ack');

    sweepAt($at($w['film']->subDay()));
    sweepAt($at($w['upload']->subDay()));
    $kinds = Notification::query()->where('type', 'handoff.reminder_sent')->get()->map(fn ($n) => data_get($n->data, 'kind'))->sort()->values()->all();
    expect($kinds)->toBe(['ack', 'film', 'upload'])
        ->and(HandoffBriefReminder::query()->where('kind', 'like', '%_before')->count())->toBe(3);
    // A reminder has no mail path: the only mail these sweeps sent is the overdue notice (the brief was never acknowledged).
    expect(Mail::queued(HandoffBriefMail::class)->every(fn (HandoffBriefMail $m): bool => $m->kind === HandoffBriefMail::OVERDUE))->toBeTrue();
});

it('does not remind about the acknowledge date once acknowledged, and not for a brief sent the same day', function (): void {
    $w = sweepWorld();
    $at = CarbonImmutable::parse($w['ack']->subDay()->toDateString().' 09:00:00', 'UTC');
    F::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/acknowledge")->assertOk();

    sweepAt($at);
    expect(told('handoff.reminder_sent'))->toBe(0);

    // Sent today, a date tomorrow: she has just been told about everything.
    HandoffBrief::query()->withoutGlobalScopes()->update(['acknowledged_at' => null, 'ack_due_on' => CarbonImmutable::today()->addDay()->toDateString()]);
    sweepAt(CarbonImmutable::now());
    expect(told('handoff.reminder_sent'))->toBe(0);
});

it('"date passed" for the acknowledge date: the creator and the agency are told once (PL-6.3 adds film-by and upload-by, only while no footage is submitted)', function (): void {
    $w = sweepWorld();

    sweepAt(CarbonImmutable::parse($w['ack']->addDay()->toDateString().' 00:30:00', 'UTC'));
    sweepAt(CarbonImmutable::parse($w['ack']->addDays(2)->toDateString().' 09:00:00', 'UTC'));
    expect(told('handoff.ack_overdue'))->toBe(1)->and(told('handoff.agency_alert'))->toBe(1);
    Mail::assertQueued(HandoffBriefMail::class, fn (HandoffBriefMail $m): bool => $m->kind === HandoffBriefMail::OVERDUE);

    // PL-6.3 (ruling): a passed film-by or upload-by date IS told now (once each), because no footage was submitted. The old PL-6.2
    // expectation that these said nothing was the PL-6.2 scope, not a rule; the new behaviour is proved in Pl63DatePassedTest.
    sweepAt(CarbonImmutable::parse($w['upload']->addDays(3)->toDateString().' 09:00:00', 'UTC'));
    expect(told('handoff.footage_creator'))->toBe(2)->and(told('handoff.reminder_sent'))->toBe(0);
});

it('the day is the creator\'s: a date has ended earlier for a creator ahead of UTC', function (): void {
    $w = sweepWorld();
    $w['creator']->user->forceFill(['timezone' => 'Pacific/Auckland'])->save();
    // Noon UTC on the acknowledge date is already the next morning in Auckland.
    sweepAt(CarbonImmutable::parse($w['ack']->toDateString().' 12:30:00', 'UTC'));
    expect(told('handoff.ack_overdue'))->toBe(1);
});

it('with UTC (no zone stored) the same moment is not overdue yet', function (): void {
    $w = sweepWorld();
    sweepAt(CarbonImmutable::parse($w['ack']->toDateString().' 12:30:00', 'UTC'));
    expect(told('handoff.ack_overdue'))->toBe(0);
});

it('Q9: the e-mail preference applies to "overdue" (the in-app notice still comes); a reminder never mails', function (): void {
    $w = sweepWorld();
    DB::table('user_notification_preferences')->insert([
        'user_id' => $w['creator']->user->id, 'type' => 'handoff.ack_overdue', 'channel' => 'email', 'is_enabled' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);

    sweepAt(CarbonImmutable::parse($w['ack']->addDay()->toDateString().' 09:00:00', 'UTC'));

    expect(told('handoff.ack_overdue'))->toBe(1);
    Mail::assertNothingQueued();
});

it('a moved date is a new reminder; a declined brief and a flag that is off send nothing; --dry-run only counts', function (): void {
    $w = sweepWorld();
    $day = CarbonImmutable::parse($w['ack']->subDay()->toDateString().' 09:00:00', 'UTC');

    expect(sweepAt($day, ['--dry-run' => true]))->toContain('reminders 1')->and(told('handoff.reminder_sent'))->toBe(0)->and(HandoffBriefReminder::query()->count())->toBe(0);

    sweepAt($day);
    F::as($w['admin'])->patchJson(F::url($w, $w['slot'], '/dates'), ['ack_due_on' => $w['ack']->addDays(2)->toDateString(), 'film_due_on' => $w['film']->toDateString()])->assertOk();
    sweepAt(CarbonImmutable::parse($w['ack']->addDay()->toDateString().' 09:00:00', 'UTC'));
    expect(told('handoff.reminder_sent'))->toBe(2);

    Feature::deactivate(HandoffEnabled::NAME);
    Artisan::call('handoff:sweep', ['--now' => CarbonImmutable::parse($w['upload']->subDay()->toDateString().' 09:00:00', 'UTC')->toIso8601String()]);
    expect(told('handoff.reminder_sent'))->toBe(2);

    F::allFlags();
    F::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'Not free.'])->assertOk();
    sweepAt(CarbonImmutable::parse($w['upload']->subDay()->toDateString().' 09:00:00', 'UTC'));
    expect(told('handoff.reminder_sent'))->toBe(2)->and(told('handoff.ack_overdue'))->toBe(0);
});

it('a reminder has no mail call anywhere in its code path (source pin)', function (): void {
    $source = (string) file_get_contents(base_path('app/Modules/Strategy/Handoff/HandoffNotifier.php'));
    $method = preg_match('/public function reminder\(.*?\n    }\n/s', $source, $m) === 1 ? $m[0] : '';

    expect($method)->not->toBe('')->and($method)->not->toContain('Mail::')->and($method)->toContain('null)');
});
