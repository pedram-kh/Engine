<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\BrandExclusivity;
use App\Modules\Creators\Models\Creator;
use App\Modules\Creators\Services\Availability\AvailabilityConflictService;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageSlots;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use App\Modules\Strategy\Footage\FootageSubmissions;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersion;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Strategy\Services\WaveCreatorGuard;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Strategy\Services\WaveCreatorSource;
use App\Modules\Waves\Models\Wave;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * PL-6.2: the agency side of the hand-off for ONE creator: preview, send, send again, send update, change dates.
 *
 * LOCK ORDER (always this order; the proofs are `Pl62LockProofsTest`): the WAVE row (the first statement of the transaction, through
 * {@see WaveCreatorGuard}), the slot row, the CREATOR row (H9: two brands can send to the same creator at the same instant, each under
 * its own wave lock, so the exclusivity check needs a lock they share), the creator's USER row (an account deletion or an erasure takes
 * the user row first, then the assignments: the send takes them in the same direction), the assignment row, the brief row.
 * The creator's own routes (acknowledge, decline) never take a lock EARLIER than the wave in this list: acknowledge takes only the brief
 * row, decline takes the wave, then the assignment, then the brief.
 *
 * What a SEND does, in one transaction: checks (ready, exclusivity, dates), then writes the brief and its first version, sets
 * `confirmed_at` on the candidate marker (creating it if the creator never had one) and lifts it, places the calendar entry, moves the
 * card to Filming, and audits. After the commit: the creator is told. From this moment the client's answers on this creator and on these
 * script versions are locked ({@see HandoffLock}).
 */
final class HandoffSendService
{
    public const int RESEND_WINDOW_SECONDS = 600;

    public function __construct(
        private readonly WaveCreatorService $creators,
        private readonly BrandExclusivity $exclusivity,
        private readonly AvailabilityConflictService $availability,
        private readonly HandoffNotifier $notifier,
        private readonly FootageStorage $footageStorage,
    ) {}

    /**
     * What the Send dialog shows. Reads only (no lock, no write): the creator, the scripts that WILL be sent with the languages each is
     * missing, the three dates, and the checks.
     *
     * @return array<string, mixed>
     */
    public function preview(Wave $wave, Agency $agency, string $slotUlid): array
    {
        $slot = $this->creators->find($wave, $slotUlid);
        $campaign = WaveCreatorSource::campaign($wave);
        $assignment = $campaign === null ? null : $this->assignmentOf($wave, $campaign, $slot);
        $brief = HandoffBrief::query()->where('wave_creator_id', $slot->id)->first();
        $ready = HandoffReadiness::assess($slot, $assignment, $brief);

        $set = ApprovedScriptSet::of($slot);
        $scripts = [];
        foreach ($set as $row) {
            $gaps = $row['version'] === null ? ['missing' => [], 'has_text' => false] : ApprovedScriptSet::languageGaps($row['version']);
            $scripts[] = [
                'number' => $row['script']->number,
                'version' => $row['version']?->number,
                'approved' => $row['version'] !== null,
                'has_text' => $gaps['has_text'],
                // Q10: the languages of the market with no text in this script; the dialog says "the creator receives English only".
                'languages_missing' => $gaps['missing'],
            ];
        }

        $dates = $brief === null ? $this->sendDates($wave, $agency, [], CarbonImmutable::today()) : $this->datesOf($brief);
        $checks = ['blocked' => null, 'warnings' => []];
        if ($brief === null && $campaign !== null) {
            try {
                $checks = $this->checks($campaign, $slot->creator, $dates);
            } catch (HandoffRefused $e) {
                $checks = ['blocked' => $e->errorCode, 'warnings' => []];
            }
        }

        return [
            'slot' => $slot->ulid,
            'creator' => ['name' => $slot->creator->display_name],
            'ready' => $ready['ready'],
            'reasons' => $ready['reasons'],
            'scripts' => $scripts,
            'dates' => $dates,
            'notes' => HandoffSettings::of($wave, $agency)['creator_notes'],
            'blocked' => $checks['blocked'],
            'warnings' => $checks['warnings'],
            // F2 (information only, no name): the dates this creator already works on another campaign. The dialog shows those that touch the dates.
            'other_work' => $campaign === null ? [] : (CampaignWorkEntry::othersByCreator([(int) $slot->creator_id], (int) $campaign->id)[$slot->creator_id] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $input  `ack_due_on`, `film_due_on`, `upload_due_on` (each optional), `acknowledge_warnings`
     *
     * @throws HandoffRefused
     */
    public function send(Brand $brand, Wave $wave, Agency $agency, User $actor, string $slotUlid, array $input): HandoffBrief
    {
        StrategyGuard::assertBrandWritable($brand);

        /** @var HandoffBrief $brief */
        $brief = WaveCreatorGuard::transaction($wave, function (Wave $locked) use ($agency, $actor, $slotUlid, $input): HandoffBrief {
            $slot = $this->creators->lockedSlot($locked, $slotUlid);
            $campaign = WaveCreatorSource::campaign($locked) ?? throw new HandoffRefused(HandoffRefused::NOT_FOUND, 'This wave has no campaign.', 404);

            // H9: the creator row, then the creator's user row (deletion and erasure lock the user first, then the assignments).
            $creator = Creator::query()->whereKey($slot->creator_id)->lockForUpdate()->firstOrFail();
            if ($creator->user_id !== null) {
                User::query()->whereKey($creator->user_id)->lockForUpdate()->first();
            }
            if ($creator->isUnavailableToAgencies()) {
                throw new HandoffRefused(HandoffRefused::NOT_READY, 'This creator is not available.', 422, ['reasons' => ['creator_unavailable']]);
            }

            $assignment = $this->lockedAssignment($locked, $campaign, $slot);
            $existing = HandoffBrief::query()->where('wave_creator_id', $slot->id)->lockForUpdate()->first();
            if ($existing !== null) {
                throw new HandoffRefused(HandoffRefused::ALREADY_SENT, 'The brief was already sent to this creator.', 409);
            }

            $ready = HandoffReadiness::assess($slot, $assignment, null);
            if (! $ready['ready']) {
                throw new HandoffRefused(HandoffRefused::NOT_READY, 'This creator is not ready: the brand must approve the creator and every script.', 422, ['reasons' => $ready['reasons']]);
            }

            $set = $this->approvedOrRefuse($slot);
            $now = CarbonImmutable::now();
            $dates = $this->validatedDates($this->sendDates($locked, $agency, $input, $now), $now);

            $checks = $this->checks($campaign, $creator, $dates);
            if ($checks['warnings'] !== [] && ! (bool) ($input['acknowledge_warnings'] ?? false)) {
                throw new HandoffRefused(HandoffRefused::WARNINGS_UNACKNOWLEDGED, 'Please confirm you want to send despite the warnings.', 409, ['warnings' => $checks['warnings']]);
            }

            $notes = HandoffSettings::lockedRow($locked, $agency)->creator_notes;

            $brief = HandoffBrief::query()->create([
                'agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'wave_creator_id' => $slot->id, 'assignment_id' => $assignment->id,
                'creator_id' => $slot->creator_id, 'current_version' => 1, 'sent_at' => $now, 'sent_by_user_id' => $actor->id,
                'ack_due_on' => $dates['ack_due_on'], 'film_due_on' => $dates['film_due_on'], 'upload_due_on' => $dates['upload_due_on'],
            ]);
            $this->writeVersion($brief, 1, HandoffBriefVersion::KIND_SEND, $notes, $actor, $set, []);

            $this->confirmMarker($assignment);
            CampaignWorkEntry::place($slot->creator_id, $assignment->id, $now, CarbonImmutable::parse($dates['upload_due_on']));
            WaveCreatorBoardRules::toFilming($locked, $slot, $actor);

            Audit::log(
                action: AuditAction::HandoffBriefSent,
                actor: $actor,
                subject: $brief,
                // Literal keys: ids, a version number, a count, a flag. No name, no date value, no note.
                metadata: ['wave' => $locked->ulid, 'slot' => $slot->slot, 'assignment_id' => $assignment->id, 'creator_id' => $slot->creator_id, 'version' => 1, 'scripts' => count($set), 'warnings_acknowledged' => $checks['warnings'] !== []],
                agencyId: $locked->agency_id,
            );

            return $brief;
        });

        $this->notifier->briefSent($brief, $actor);

        return $brief;
    }

    /**
     * "Send again": the creator gets the same notice once more. No new version, no state change; at most once in ten minutes.
     *
     * @throws HandoffRefused
     */
    public function resend(Brand $brand, Wave $wave, User $actor, string $slotUlid): HandoffBrief
    {
        StrategyGuard::assertBrandWritable($brand);

        /** @var HandoffBrief $brief */
        $brief = WaveCreatorGuard::transaction($wave, function (Wave $locked) use ($actor, $slotUlid): HandoffBrief {
            $slot = $this->creators->lockedSlot($locked, $slotUlid);
            $brief = $this->lockedBrief($slot);
            if (! Cache::add('handoff:resend:'.$brief->id, 1, self::RESEND_WINDOW_SECONDS)) {
                throw new HandoffRefused(HandoffRefused::RESEND_TOO_SOON, 'The brief was sent a moment ago. Please wait a few minutes before sending it again.', 429);
            }
            Audit::log(
                action: AuditAction::HandoffBriefResent,
                actor: $actor,
                subject: $brief,
                metadata: ['wave' => $locked->ulid, 'slot' => $slot->slot, 'assignment_id' => $brief->assignment_id, 'version' => $brief->current_version],
                agencyId: $locked->agency_id,
            );

            return $brief;
        });

        $this->notifier->briefSent($brief, $actor);

        return $brief;
    }

    /**
     * "Send update": the scripts changed after sending (a NEW version was sent to the client and approved). A new brief version; the
     * creator is told and sees it marked "updated"; there is no second acknowledgement.
     *
     * @throws HandoffRefused
     */
    public function update(Brand $brand, Wave $wave, Agency $agency, User $actor, string $slotUlid): HandoffBrief
    {
        StrategyGuard::assertBrandWritable($brand);

        /** @var list<array{key: string, upload_id: string}> $abort */
        $abort = [];
        $settled = false;
        /** @var HandoffBrief $brief */
        $brief = WaveCreatorGuard::transaction($wave, function (Wave $locked) use ($agency, $actor, $slotUlid, &$abort, &$settled): HandoffBrief {
            $slot = $this->creators->lockedSlot($locked, $slotUlid);
            $brief = $this->lockedBrief($slot);

            $set = $this->approvedOrRefuse($slot);
            $sent = ApprovedScriptSet::sentIds($brief);
            $current = [];
            $changed = [];
            foreach ($set as $row) {
                $current[$row['script']->id] = $row['version']->id;
                $changed[$row['script']->id] = ($sent[$row['script']->id] ?? null) !== $row['version']->id;
            }
            if ($current === $sent) {
                throw new HandoffRefused(HandoffRefused::NO_UPDATE_PENDING, 'There is nothing new to send: the scripts are the ones the creator already has.', 409);
            }

            $number = $brief->current_version + 1;
            $notes = HandoffSettings::lockedRow($locked, $agency)->creator_notes;
            $this->writeVersion($brief, $number, HandoffBriefVersion::KIND_UPDATE, $notes, $actor, $set, $changed);
            $brief->current_version = $number;
            $brief->save();

            // PL-6.3 (ruling Q2): the footage slots follow the new version; nothing is ever refused or deleted because of an update.
            $settled = $this->reconcileFootage($brief, $actor, $abort);

            Audit::log(
                action: AuditAction::HandoffBriefUpdated,
                actor: $actor,
                subject: $brief,
                metadata: ['wave' => $locked->ulid, 'slot' => $slot->slot, 'assignment_id' => $brief->assignment_id, 'version' => $number, 'scripts' => count($set)],
                agencyId: $locked->agency_id,
            );

            return $brief;
        });

        foreach ($abort as $one) {
            try {
                $this->footageStorage->abort($one['key'], $one['upload_id']);
            } catch (FootageStorageFailed) {
                // the footage sweeper retries (the row is aborted with `purge_after`)
            }
        }
        $this->notifier->briefUpdated($brief, $actor);
        if ($settled) {
            $this->notifier->footageToCreator($brief, 'approved', $actor);
        }

        return $brief;
    }

    /**
     * "Change dates" for one creator, after sending (level 3). The calendar entry follows the upload-by date. No new version.
     *
     * @param  array<string, mixed>  $input  any of `ack_due_on`, `film_due_on`, `upload_due_on`
     *
     * @throws HandoffRefused
     */
    public function changeDates(Brand $brand, Wave $wave, User $actor, string $slotUlid, array $input): HandoffBrief
    {
        StrategyGuard::assertBrandWritable($brand);

        $moved = false;
        /** @var HandoffBrief $brief */
        $brief = WaveCreatorGuard::transaction($wave, function (Wave $locked) use ($actor, $slotUlid, $input, &$moved): HandoffBrief {
            $slot = $this->creators->lockedSlot($locked, $slotUlid);
            $brief = $this->lockedBrief($slot);

            $before = $this->datesOf($brief);
            $after = $before;
            $changed = [];
            foreach (['ack_due_on' => 'ack', 'film_due_on' => 'film', 'upload_due_on' => 'upload'] as $field => $word) {
                if (isset($input[$field]) && is_string($input[$field])) {
                    $value = CarbonImmutable::parse($input[$field])->toDateString();
                    if ($value !== $before[$field]) {
                        if ($value < CarbonImmutable::today()->toDateString()) {
                            throw new HandoffRefused(HandoffRefused::DATE_IN_THE_PAST, 'A date cannot be moved into the past.');
                        }
                        $after[$field] = $value;
                        $changed[] = $word;
                    }
                }
            }
            if ($changed === []) {
                return $brief;
            }
            HandoffSettings::assertOrder($after['ack_due_on'], $after['film_due_on'], $after['upload_due_on']);

            $brief->ack_due_on = Carbon::parse($after['ack_due_on']);
            $brief->film_due_on = Carbon::parse($after['film_due_on']);
            $brief->upload_due_on = Carbon::parse($after['upload_due_on']);
            $brief->dates_changed_at = now();
            $brief->save();
            $moved = true;
            CampaignWorkEntry::moveEnd($brief->assignment_id, CarbonImmutable::parse($after['upload_due_on']));

            Audit::log(
                action: AuditAction::HandoffDatesChanged,
                actor: $actor,
                subject: $brief,
                // The NAMES of the dates that moved (ack, film, upload), never the dates.
                metadata: ['wave' => $locked->ulid, 'slot' => $slot->slot, 'assignment_id' => $brief->assignment_id, 'changed' => $changed],
                agencyId: $locked->agency_id,
            );

            return $brief;
        });

        // An unchanged date is a no-op: nobody is told.
        if ($moved) {
            $this->notifier->briefUpdated($brief, $actor);
        }

        return $brief;
    }

    /**
     * @return array{ack_due_on: string, film_due_on: string, upload_due_on: string}
     */
    public function datesOf(HandoffBrief $brief): array
    {
        return [
            'ack_due_on' => $brief->ack_due_on->toDateString(),
            'film_due_on' => $brief->film_due_on->toDateString(),
            'upload_due_on' => $brief->upload_due_on->toDateString(),
        ];
    }

    /**
     * Keeps the footage slots equal to the new brief version, in the update's own transaction (the brief row is locked). A creator who
     * never opened the footage has no rows and nothing happens. New slots open empty and a submitted creator needs to submit again; a
     * removed slot is retired with its clip kept (an upload still open on it is aborted); a changed slot keeps its clip and an approved
     * clip on it goes back to "to review".
     *
     * @param  list<array{key: string, upload_id: string}>  $abort  filled with the uploads to abort once the transaction has committed
     * @return bool true when the footage became approved by this change (the creator is told after the commit)
     */
    private function reconcileFootage(HandoffBrief $brief, User $actor, array &$abort): bool
    {
        $submission = FootageSubmissions::lockedFor($brief);
        if ($submission === null) {
            return false;
        }
        $r = FootageSlots::reconcile($brief, $submission);
        $abort = [...$abort, ...$r['abort']];
        $submitted = $submission->isSubmitted();

        if ($submitted && $r['added'] > 0) {
            // New places for clips: she needs to fill them and submit again. (The one state in which she may upload after submitting.)
            $submission->state = FootageSubmission::REFILM_ASKED;
            $submission->approved_at = null;
            $submission->save();
        } elseif ($submission->state === FootageSubmission::APPROVED && $r['changed'] > 0) {
            $submission->state = FootageSubmission::SUBMITTED;
            $submission->approved_at = null;
            $submission->save();
        }
        $settled = FootageSubmissions::settle($submission, FootageSubmissions::visibleSlots($submission), $brief, $actor);
        // PL-7.1 (plan §1.4): the editing jobs follow the new version (on hold, script changed, script removed). No query with the flag off.
        EditingJobs::follow($brief, $submission, EditingJobs::CAUSE_UPDATE, $actor);

        if ($r['added'] + $r['retired'] + $r['changed'] > 0) {
            Audit::log(
                action: AuditAction::HandoffFootageSlotsChanged,
                actor: $actor,
                subject: $submission,
                metadata: ['wave_id' => $brief->wave_id, 'assignment_id' => $brief->assignment_id, 'footage_submission_id' => $submission->id, 'version' => $brief->current_version, 'slots_added' => $r['added'], 'slots_retired' => $r['retired'], 'slots_changed' => $r['changed']],
                agencyId: $brief->agency_id,
            );
        }

        return $settled;
    }

    /**
     * The three dates a send would use: what the agent typed, else what the wave holds, else the agency rule applied today (level 1 and 2).
     * A film-by or upload-by date nobody chose, whose usual date has passed, is '' (staging walk B3): the dialog asks for it.
     *
     * @param  array<string, mixed>  $input
     * @return array{ack_due_on: string, film_due_on: string, upload_due_on: string}
     */
    private function sendDates(Wave $wave, Agency $agency, array $input, CarbonImmutable $today): array
    {
        $held = HandoffSettings::of($wave, $agency);
        $rule = HandoffDates::fromRule($agency, $wave->go_live_on, $today);

        $pick = static fn (string $field, ?string $fromWave, ?string $fromRule): string => isset($input[$field]) && is_string($input[$field])
            ? CarbonImmutable::parse($input[$field])->toDateString()
            : ($fromWave ?? $fromRule ?? '');

        return [
            'ack_due_on' => $pick('ack_due_on', $held['ack_by_on'], $rule['ack']->toDateString()),
            'film_due_on' => $pick('film_due_on', $held['film_by_on'], null),
            'upload_due_on' => $pick('upload_due_on', $held['upload_by_on'], null),
        ];
    }

    /**
     * @param  array{ack_due_on: string, film_due_on: string, upload_due_on: string}  $dates
     * @return array{ack_due_on: string, film_due_on: string, upload_due_on: string}
     */
    private function validatedDates(array $dates, CarbonImmutable $now): array
    {
        $today = $now->toDateString();
        if (in_array('', $dates, true)) {
            throw new HandoffRefused(HandoffRefused::DATE_IN_THE_PAST, 'The usual dates have passed for this go-live. Please choose new ones.');
        }
        foreach ($dates as $date) {
            if ($date < $today) {
                throw new HandoffRefused(HandoffRefused::DATE_IN_THE_PAST, 'A date for the creator cannot be in the past. Please change the dates.');
            }
        }
        HandoffSettings::assertOrder($dates['ack_due_on'], $dates['film_due_on'], $dates['upload_due_on']);

        return $dates;
    }

    /**
     * Q3 (brand exclusivity, BLOCKS) and Q2 (the creator's own blocked dates, WARN). Nothing here reads the `campaign_work` entry: it is a
     * soft block and the availability conflict looks at hard blocks only.
     *
     * @param  array{ack_due_on: string, film_due_on: string, upload_due_on: string}  $dates
     * @return array{blocked: string|null, warnings: list<array<string, mixed>>}
     *
     * @throws HandoffRefused
     */
    private function checks(Campaign $campaign, ?Creator $creator, array $dates): array
    {
        if ($creator === null) {
            return ['blocked' => null, 'warnings' => []];
        }

        $warnings = [];
        foreach ($this->exclusivity->holdEndsFor($campaign, $creator->id) as $endsOn) {
            // No film-by date yet (B3): only a hold without an end blocks for certain; the send checks again with the chosen dates.
            if ($endsOn === null || ($dates['film_due_on'] !== '' && $endsOn >= $dates['film_due_on'])) {
                throw new HandoffRefused(
                    HandoffRefused::EXCLUSIVE_ELSEWHERE,
                    'This creator is held exclusively by another brand for these dates, so the brief cannot be sent.',
                );
            }
            if ($dates['film_due_on'] !== '') {
                $warnings[] = ['code' => 'exclusive_hold_ends_before_film'];
            }
        }
        if ($dates['film_due_on'] === '' || $dates['upload_due_on'] === '') {
            return ['blocked' => null, 'warnings' => $warnings];
        }

        $conflict = $this->availability->detect($creator, CarbonImmutable::parse($dates['film_due_on'])->startOfDay(), CarbonImmutable::parse($dates['upload_due_on'])->endOfDay());
        if ($conflict->hasConflict) {
            // Dates only. The creator's own reason for a block is private to them and is never served here.
            $warnings[] = ['code' => 'blocked_dates', 'blocks' => array_map(static fn ($o): array => [
                'starts_at' => $o->startsAt->toIso8601String(), 'ends_at' => $o->endsAt->toIso8601String(),
            ], $conflict->conflicts)];
        }

        return ['blocked' => null, 'warnings' => $warnings];
    }

    /**
     * Every live script approved at a frozen version, each with text in at least one language (Q10: a missing LANGUAGE does not stop the
     * send; a script with no text at all does, and is named by its number).
     *
     * @return list<array{script: WaveScript, version: WaveScriptVersion}>
     *
     * @throws HandoffRefused
     */
    private function approvedOrRefuse(WaveCreator $slot): array
    {
        $set = ApprovedScriptSet::of($slot);
        foreach ($set as $row) {
            if ($row['version'] === null) {
                throw new HandoffRefused(HandoffRefused::NOT_READY, 'Every script of this creator must be approved first.', 422, ['reasons' => [HandoffReadiness::SCRIPTS_NOT_APPROVED]]);
            }
        }
        $out = [];
        foreach ($set as $row) {
            $version = $row['version'];
            if ($version === null) {
                continue;
            }
            if (! ApprovedScriptSet::languageGaps($version)['has_text']) {
                throw new HandoffRefused(HandoffRefused::SCRIPT_HAS_NO_TEXT, 'Script '.$row['script']->number.' has no text in any language, so it cannot be sent.', 422, ['script' => $row['script']->number]);
            }
            $out[] = ['script' => $row['script'], 'version' => $version];
        }

        return $out;
    }

    /**
     * @param  list<array{script: WaveScript, version: WaveScriptVersion}>  $set
     * @param  array<int, bool>  $changed  script id => differs from the previous brief version (empty for the first send)
     */
    private function writeVersion(HandoffBrief $brief, int $number, string $kind, ?string $notes, User $actor, array $set, array $changed): void
    {
        $version = HandoffBriefVersion::query()->create([
            'brief_id' => $brief->id, 'number' => $number, 'kind' => $kind, 'creator_notes' => $notes, 'sent_at' => now(), 'sent_by_user_id' => $actor->id,
        ]);
        foreach (array_values($set) as $position => $row) {
            HandoffBriefVersionScript::query()->create([
                'version_id' => $version->id, 'script_id' => $row['script']->id, 'script_version_id' => $row['version']->id,
                'position' => $position + 1, 'changed' => $changed[$row['script']->id] ?? false,
            ]);
        }
    }

    /** Sets `confirmed_at`, lifts the candidate marker, and creates the marker when the creator never had one (an invited creator who applied). */
    private function confirmMarker(CampaignAssignment $assignment): void
    {
        $marker = AssignmentCandidateMarker::query()->where('assignment_id', $assignment->id)->lockForUpdate()->first()
            ?? AssignmentCandidateMarker::query()->create([
                'agency_id' => $assignment->agency_id, 'assignment_id' => $assignment->id, 'creator_id' => $assignment->creator_id, 'hidden' => false,
            ]);

        $marker->confirmed_at = now();
        if ($marker->hidden && $marker->revealed_at === null) {
            $marker->revealed_at = now();
            $marker->reveal_reason = AssignmentCandidateMarker::REASON_BRIEF_SENT;
        }
        $marker->save();
    }

    private function lockedBrief(WaveCreator $slot): HandoffBrief
    {
        $brief = HandoffBrief::query()->where('wave_creator_id', $slot->id)->lockForUpdate()->first();
        if ($brief === null) {
            throw new HandoffRefused(HandoffRefused::NOT_SENT, 'The brief has not been sent to this creator yet.', 409);
        }
        if ($brief->declined_at !== null) {
            throw new HandoffRefused(HandoffRefused::DECLINED, 'This creator declined. Use Replace to bring in someone else.', 409);
        }

        return $brief;
    }

    private function lockedAssignment(Wave $locked, Campaign $campaign, WaveCreator $slot): CampaignAssignment
    {
        return CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $locked->agency_id)->where('campaign_id', $campaign->id)->where('creator_id', $slot->creator_id)
            ->orderByDesc('id')->lockForUpdate()->first()
            ?? throw new HandoffRefused(HandoffRefused::NOT_READY, 'This creator has no assignment on the campaign.', 422, ['reasons' => [HandoffReadiness::CREATOR_NOT_ACCEPTED]]);
    }

    private function assignmentOf(Wave $wave, Campaign $campaign, WaveCreator $slot): ?CampaignAssignment
    {
        return CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $wave->agency_id)->where('campaign_id', $campaign->id)->where('creator_id', $slot->creator_id)->orderByDesc('id')->first();
    }
}
