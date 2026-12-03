<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.2 H7 / Q6: the one sweeper of the hand-off. Reminders the day before each of the three dates, and "date passed" for the
 * acknowledge date ONLY (a passed film or upload date comes in PL-6.3).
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

    public function __construct(private readonly HandoffNotifier $notifier) {}

    /**
     * @return array{reminders: int, overdue: int, alerts: int, examined: int}
     */
    public function run(CarbonImmutable $now, bool $dryRun = false, int $limit = 500): array
    {
        $out = ['reminders' => 0, 'overdue' => 0, 'alerts' => 0, 'examined' => 0];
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
