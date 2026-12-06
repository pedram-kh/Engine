<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Handoff\HandoffNotifier;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Strategy\Services\WaveCreatorGuard;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;

/**
 * PL-6.3: "Submit footage" and "Resubmit", the creator's two ways to hand her clips to the agency.
 *
 * LOCKS: this one MOVES THE CARD, and a rule-driven card move needs the wave lock, so it takes the same direction as a send and a
 * decline: the WAVE (through {@see WaveCreatorGuard}), the slot, the assignment, the brief, then the submission and its slots. Two
 * writers that take the wave first cannot deadlock with the creator's upload routes (which take only the brief and below).
 *
 * Submit refuses while ANY clip is still being sent (`uploading` or `completing`), so a clip is never half in a submission.
 */
final class FootageSubmitService
{
    public function __construct(private readonly HandoffNotifier $notifier, private readonly FootageCreatorService $reader) {}

    /**
     * @return array<string, mixed> the creator's footage after the change
     *
     * @throws FootageRefused
     */
    public function submit(Creator $creator, User $actor, string $assignmentUlid, bool $brollAcknowledged): array
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $wave = Wave::query()->withoutGlobalScope(BelongsToAgencyScope::class)->findOrFail($found->wave_id);

        /** @var array{resubmit: bool, approved: bool} $done */
        $done = WaveCreatorGuard::transaction($wave, function (Wave $locked) use ($found, $actor, $brollAcknowledged): array {
            $slot = WaveCreator::query()->withoutGlobalScope(BelongsToAgencyScope::class)->whereKey($found->wave_creator_id)->lockForUpdate()->firstOrFail();
            CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)->whereKey($found->assignment_id)->lockForUpdate()->firstOrFail();
            $brief = FootageContext::lockedBrief($found);
            $submission = FootageSubmissions::ensureLocked($brief);
            $slots = FootageSubmissions::visibleSlots($submission, lock: true);

            if ($submission->state === FootageSubmission::SUBMITTED || $submission->state === FootageSubmission::APPROVED) {
                throw new FootageRefused(FootageRefused::ALREADY_SUBMITTED, 'Your footage is already submitted.', 409);
            }
            if (FootageSubmissions::hasOpenUpload($submission)) {
                throw new FootageRefused(FootageRefused::UPLOAD_IN_PROGRESS, 'A video is still being sent. Wait until it says uploaded.', 409);
            }
            $resubmit = $submission->state === FootageSubmission::REFILM_ASKED;
            $p = FootageSubmissions::progress($slots);

            if ($resubmit && $p['refilm_asked'] > 0) {
                $pending = $slots->where('state', FootageSlot::REFILM_ASKED)->pluck('ulid')->values()->all();
                throw new FootageRefused(FootageRefused::REFILM_PENDING, 'Some clips the agency asked you to re-film are still missing.', 422, ['slots' => $pending]);
            }
            if ($p['required_missing'] > 0) {
                // A hook or a line needs at least ONE file, a video or a voice file; the block is named by its video row.
                $missing = [];
                foreach (FootageSlots::blocks($slots) as $block) {
                    if ($block['video']->isRequired() && FootageSubmissions::blockState($block['rows']) === FootageSlot::EMPTY) {
                        $missing[] = $block['video']->ulid;
                    }
                }
                throw new FootageRefused(FootageRefused::INCOMPLETE, 'Every hook and every line needs a video or a voice file.', 422, ['slots' => $missing]);
            }
            if ($p['broll_missing'] > 0 && ! $brollAcknowledged) {
                throw new FootageRefused(FootageRefused::BROLL_WARNING, 'Some B-roll shots have no clip. Confirm that you want to submit anyway.', 422, ['missing' => $p['broll_missing']]);
            }

            $now = Carbon::now();
            if ($resubmit) {
                $submission->state = FootageSubmission::SUBMITTED;
                $submission->resubmitted_at = $now;
                $submission->refilm_round++;
                // The re-filmed clips wait for review again; the note and the mark of this round are done with.
                foreach ($slots as $s) {
                    if ($s->refilm_at !== null) {
                        $s->refilm_at = null;
                        $s->refilm_note = null;
                        $s->refilm_by_user_id = null;
                        $s->save();
                    }
                }
            } else {
                $submission->state = FootageSubmission::SUBMITTED;
                $submission->submitted_at = $now;
            }
            $submission->broll_warning_acknowledged = $p['broll_missing'] > 0;
            $submission->save();

            if (! $resubmit) {
                WaveCreatorBoardRules::toSubmitted($locked, $slot, $actor);
            }
            $approved = FootageSubmissions::settle($submission, FootageSubmissions::visibleSlots($submission), $brief, $actor);

            Audit::log(
                action: $resubmit ? AuditAction::HandoffFootageResubmitted : AuditAction::HandoffFootageSubmitted,
                actor: $actor,
                subject: $submission,
                // Literal keys: ids and counts. Never a file name or the creator's text.
                metadata: ['wave_id' => $locked->id, 'assignment_id' => $brief->assignment_id, 'footage_submission_id' => $submission->id, 'clip_count' => $p['files'], 'slot_count' => $p['total'], 'refilm_round' => $submission->refilm_round],
                agencyId: $locked->agency_id,
            );

            return ['resubmit' => $resubmit, 'approved' => $approved];
        });

        $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail();
        $this->notifier->agencyAlert($brief, $done['resubmit'] ? 'footage_resubmitted' : 'footage_submitted');
        if ($done['approved']) {
            $this->notifier->footageToCreator($brief, 'approved');
        }

        return $this->reader->view($creator, $assignmentUlid);
    }
}
