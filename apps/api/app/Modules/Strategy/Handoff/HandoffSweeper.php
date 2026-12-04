<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.2 H7 / Q6: the one sweeper of the hand-off. Reminders the day before each of the three dates, "date passed" for the
 * acknowledge date, and (PL-6.3) "date passed" for the film-by and upload-by dates: sent only while the creator's footage is NOT
 * submitted (the same claim rows, so once each; a creator who submitted is never told a date passed).
 *
 * ONCE: each reminder first INSERTS its claim row, unique on `(brief_id, kind, due_on)`; only the process whose insert took effect
 * sends. Two sweepers at the same moment, on one server or two, send it once. At most once: a send that then fails is not retried
 * (a reminder is never worth a duplicate). A moved date is a new `due_on` and so a new reminder.
 *
 * The day is the creator's (`users.timezone`, else UTC): a reminder goes out on the creator's day before the date, and a date has
 * passed when that day has ended there. The clock is a parameter, so a test or the walk can say "now".
 */
final class HandoffSweeper
{
    private const array BEFORE = [
        'ack_due_on' => [HandoffBriefReminder::ACK_BEFORE, 'ack'],
        'film_due_on' => [HandoffBriefReminder::FILM_BEFORE, 'film'],
        'upload_due_on' => [HandoffBriefReminder::UPLOAD_BEFORE, 'upload'],
    ];

    /** PL-6.3: the date field, the claim kind of the creator's notice, its word, and the claim kind of the agency's alert (upload only). */
    private const array PASSED = [
        'film_due_on' => [HandoffBriefReminder::FILM_PASSED, 'film_passed', null],
        'upload_due_on' => [HandoffBriefReminder::UPLOAD_PASSED, 'upload_passed', HandoffBriefReminder::AGENCY_UPLOAD_PASSED],
    ];

    public function __construct(private readonly HandoffNotifier $notifier) {}

    /**
     * @return array{reminders: int, overdue: int, alerts: int, examined: int, passed: int}
     */
    public function run(CarbonImmutable $now, bool $dryRun = false, int $limit = 500): array
    {
        $out = ['reminders' => 0, 'overdue' => 0, 'alerts' => 0, 'examined' => 0, 'passed' => 0];
        if (! HandoffEnabled::active()) {
            return $out;
        }

        $briefs = HandoffBrief::query()->withoutGlobalScopes()->whereNull('declined_at')
            ->where(static fn ($q) => $q->where('upload_due_on', '>=', $now->subDays(2)->toDateString())->orWhereNull('acknowledged_at'))
            ->orderBy('id')->limit($limit)->get();

        foreach ($briefs as $brief) {
            $out['examined']++;
            $creator = $brief->creator()->first();
            if ($creator === null || $creator->isUnavailableToAgencies()) {
                continue;
            }
            $today = HandoffClock::dayAt($now, $creator);
            $sentDay = HandoffClock::dayAt(CarbonImmutable::instance($brief->sent_at), $creator);

            foreach (self::BEFORE as $field => [$kind, $word]) {
                $due = $brief->{$field}->toDateString();
                if ($word === 'ack' && $brief->acknowledged_at !== null) {
                    continue;
                }
                $dayBefore = CarbonImmutable::parse($due)->subDay()->toDateString();
                // From the day before until the date ends; not on the day the brief was sent (it was just told about everything).
                if ($today < $dayBefore || $today > $due || $sentDay === $today) {
                    continue;
                }
                if ($this->claim($brief, $kind, $due, $now, $dryRun)) {
                    $out['reminders']++;
                    if (! $dryRun) {
                        $this->notifier->reminder($brief, $word);
                    }
                }
            }

            // PL-6.3: the film-by or upload-by date has ended and the footage was never submitted.
            if (! $this->footageSubmitted($brief)) {
                foreach (self::PASSED as $field => [$kind, $word, $agencyKind]) {
                    $due = $brief->{$field}->toDateString();
                    if (! $now->greaterThan(HandoffClock::endOf($due, $creator))) {
                        continue;
                    }
                    if ($this->claim($brief, $kind, $due, $now, $dryRun)) {
                        $out['passed']++;
                        if (! $dryRun) {
                            $this->notifier->footageToCreator($brief, $word);
                        }
                    }
                    if ($agencyKind !== null && $this->claim($brief, $agencyKind, $due, $now, $dryRun) && ! $dryRun) {
                        $out['alerts'] += $this->notifier->agencyAlert($brief, 'upload_passed');
                    }
                }
            }

            if ($brief->acknowledged_at === null && $now->greaterThan(HandoffClock::endOf($brief->ack_due_on->toDateString(), $creator))) {
                $due = $brief->ack_due_on->toDateString();
                if ($this->claim($brief, HandoffBriefReminder::ACK_OVERDUE, $due, $now, $dryRun)) {
                    $out['overdue']++;
                    if (! $dryRun) {
                        $this->notifier->ackOverdue($brief);
                    }
                }
                if ($this->claim($brief, HandoffBriefReminder::AGENCY_ACK_OVERDUE, $due, $now, $dryRun)) {
                    if (! $dryRun) {
                        $out['alerts'] += $this->notifier->agencyAlert($brief, 'ack_overdue');
                    }
                }
            }
        }

        return $out;
    }

    private function footageSubmitted(HandoffBrief $brief): bool
    {
        return FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->whereIn('state', FootageSubmission::SUBMITTED_STATES)->exists();
    }

    /** True for the one process that took the claim. A dry run only looks. */
    private function claim(HandoffBrief $brief, string $kind, string $due, CarbonImmutable $now, bool $dryRun): bool
    {
        $exists = HandoffBriefReminder::query()->where('brief_id', $brief->id)->where('kind', $kind)->where('due_on', $due)->exists();
        if ($dryRun) {
            return ! $exists;
        }

        return DB::table('handoff_brief_reminders')->insertOrIgnore([
            'brief_id' => $brief->id, 'kind' => $kind, 'due_on' => $due, 'sent_at' => $now,
        ]) === 1;
    }
}
