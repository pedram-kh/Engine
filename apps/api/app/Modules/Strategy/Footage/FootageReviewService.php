<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Handoff\HandoffNotifier;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.3: the agency's side: the review (script text beside the clips, slot by slot), a link to PLAY a clip, a link to DOWNLOAD it,
 * Approve, and Ask to re-film (with a required note). Open to admin, manager and staff (the `reviewFootage` ability).
 *
 * Every id is resolved THROUGH the wave and the slot the route names, then through that brief's submission: a clip of another creator,
 * another wave or another agency is the same 404 as one that does not exist, and no link is made before the row is found. A link is made
 * for a clip that is the CURRENT clip of a visible slot, only once the creator has submitted, and is returned in the response body of
 * a POST (so a GET never writes and never carries one): it is not stored, not logged and not put in an audit row or a notification.
 *
 * LOCKS: approve and re-film take the brief, then the submission, then the slot (no wave: they move no card). They carry the clip the
 * reviewer SAW; if the slot's clip changed meanwhile the answer is 409 `footage.clip_changed` and nothing is written.
 */
final class FootageReviewService
{
    /**
     * The locked rows of an approve or a re-film: brief, submission, slot, clip.
     *
     * @return array{0: HandoffBrief, 1: FootageSubmission, 2: FootageSlot, 3: FootageClip}
     *
     * @throws FootageRefused
     */
    /** The stages of the creator's card from which footage is being edited. */
    private const array EDITING_STAGES = ['in_edits', 'client_review', 'approved'];

    public function __construct(
        private readonly FootageStorage $storage,
        private readonly HandoffNotifier $notifier,
        private readonly FootageExtras $extras,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function view(Wave $wave, string $slotUlid): array
    {
        $brief = $this->briefOf($wave, $slotUlid);
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->first();
        if ($submission === null || ! $submission->isSubmitted()) {
            // Before she submits the agency sees where she is (a count) and no clip, no note she wrote.
            $slots = $submission === null ? collect() : FootageSubmissions::visibleSlots($submission);

            return ['state' => $submission->state ?? FootageSubmission::NOT_STARTED, 'progress' => FootageSubmissions::progress($slots), 'slots' => []];
        }

        return FootagePresenter::forAgency($brief, $submission);
    }

    /**
     * @return array{url: string, expires_in: int}
     *
     * @throws FootageRefused
     */
    public function play(Wave $wave, string $slotUlid, string $clipUlid): array
    {
        $clip = $this->earlierClip($wave, $slotUlid, $clipUlid) ?? $this->currentClip($wave, $slotUlid, $clipUlid)[1];

        return $this->link($clip, FootageLimits::PLAY_URL_MINUTES, null);
    }

    /**
     * @return array{url: string, expires_in: int}
     *
     * @throws FootageRefused
     */
    public function download(Wave $wave, User $actor, string $slotUlid, string $clipUlid): array
    {
        [$slot, $clip, $brief, $submission] = $this->currentClip($wave, $slotUlid, $clipUlid);
        $code = preg_replace('/[^A-Za-z0-9]+/', '', (string) $slot->code) ?: 'x';
        $script = DB::table('wave_scripts')->where('id', $slot->script_id)->value('number');
        // Built from numbers and codes: never the file name the creator's device gave.
        $name = sprintf('footage-script%d-%s-%s.%s', (int) $script, $slot->kind, $code, $clip->container);
        $out = $this->link($clip, FootageLimits::DOWNLOAD_URL_MINUTES, 'attachment; filename="'.$name.'"');

        Audit::log(
            action: AuditAction::HandoffFootageClipDownloaded,
            actor: $actor,
            subject: $clip,
            metadata: ['wave_id' => $brief->wave_id, 'assignment_id' => $brief->assignment_id, 'footage_submission_id' => $submission->id, 'footage_slot_id' => $slot->id, 'footage_clip_id' => $clip->id],
            agencyId: $brief->agency_id,
        );

        return $out;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function approve(Wave $wave, User $actor, string $slotUlid, string $clipUlid): array
    {
        $found = $this->briefOf($wave, $slotUlid);
        $settled = false;
        $out = DB::transaction(function () use ($found, $actor, $clipUlid, &$settled): array {
            [$brief, $submission, $slot, $clip] = $this->lockedFor($found, $clipUlid);
            if ($slot->state === FootageSlot::APPROVED || $slot->state === FootageSlot::REFILM_ASKED) {
                throw new FootageRefused(FootageRefused::ALREADY_DECIDED, $slot->state === FootageSlot::APPROVED ? 'This clip is already approved.' : 'You asked for this clip to be re-filmed.', 409);
            }
            $slot->state = FootageSlot::APPROVED;
            $slot->approved_by_user_id = $actor->id;
            $slot->approved_at = Carbon::now();
            $slot->save();
            FootageKeptClips::release([$slot->id]);   // C9: the new clip is approved, so the earlier one is not needed any more

            Audit::log(
                action: AuditAction::HandoffFootageClipApproved,
                actor: $actor,
                subject: $clip,
                metadata: ['wave_id' => $brief->wave_id, 'assignment_id' => $brief->assignment_id, 'footage_submission_id' => $submission->id, 'footage_slot_id' => $slot->id, 'footage_clip_id' => $clip->id, 'slot_kind' => $slot->kind],
                agencyId: $brief->agency_id,
            );
            $settled = FootageSubmissions::settle($submission, FootageSubmissions::visibleSlots($submission, lock: true), $brief, $actor);

            return ['slot' => $slot->ulid, 'state' => $slot->state, 'block_state' => $this->blockStateOf($slot), 'footage_state' => $submission->state];
        });

        if ($settled) {
            $this->notifier->footageToCreator(HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail(), 'approved', $actor);
        }

        return $out;
    }

    /**
     * PL-6X.1: a short link to one of the creator's extra files (a POST, so a GET never carries one).
     *
     * @return array{url: string, expires_in: int}
     *
     * @throws FootageRefused
     */
    public function downloadExtra(Wave $wave, User $actor, string $slotUlid, string $extraUlid): array
    {
        return $this->extras->downloadForAgency($wave, $actor, $this->briefOf($wave, $slotUlid), $extraUlid);
    }

    /**
     * PL-6X.1: a short inline link to show one of the creator's extra files in the review.
     *
     * @return array{url: string, expires_in: int}
     *
     * @throws FootageRefused
     */
    public function playExtra(Wave $wave, string $slotUlid, string $extraUlid): array
    {
        return $this->extras->playForAgency($this->briefOf($wave, $slotUlid), $extraUlid);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function refilm(Wave $wave, User $actor, string $slotUlid, string $clipUlid, ?string $note): array
    {
        $note = $note === null ? null : trim($note);
        if ($note === null || $note === '') {
            throw new FootageRefused(FootageRefused::NOTE_REQUIRED, 'Tell the creator what to change.', 422);
        }
        if (mb_strlen($note) > FootageLimits::NOTE_MAX) {
            throw new FootageRefused(FootageRefused::NOTE_TOO_LONG, 'That note is too long.', 422);
        }
        $found = $this->briefOf($wave, $slotUlid);
        $tell = false;
        $out = DB::transaction(function () use ($found, $actor, $clipUlid, $note, $wave, &$tell): array {
            [$brief, $submission, $slot, $clip] = $this->lockedFor($found, $clipUlid);
            // A8: an approved clip may still go back to re-film, until editing starts (the creator's card is in edits or later).
            if (in_array($this->stageOf($wave, $brief), self::EDITING_STAGES, true)) {
                throw new FootageRefused(FootageRefused::EDITING_STARTED, 'Editing has started on this footage. A re-film can no longer be asked here.', 409);
            }
            if ($slot->state === FootageSlot::REFILM_ASKED) {
                throw new FootageRefused(FootageRefused::ALREADY_DECIDED, 'You already asked for this clip to be re-filmed.', 409);
            }
            $slot->state = FootageSlot::REFILM_ASKED;
            $slot->refilm_note = $note;
            $slot->refilm_by_user_id = $actor->id;
            $slot->refilm_at = Carbon::now();
            $slot->approved_by_user_id = null;
            $slot->approved_at = null;
            $slot->save();

            if ($submission->state !== FootageSubmission::REFILM_ASKED) {
                $submission->state = FootageSubmission::REFILM_ASKED;
                $submission->approved_at = null;
                $submission->save();
                $tell = true;   // the creator hears once, when the footage turns to "re-film asked"
            }
            // PL-7.1: under the job locks, an editor on any job of this brief refuses the re-film (a claim that committed first wins);
            // otherwise the brief's jobs wait (`on_hold`). No query with `editing_enabled` off.
            EditingJobs::follow($brief, $submission, EditingJobs::CAUSE_REFILM, $actor);

            Audit::log(
                action: AuditAction::HandoffFootageRefilmAsked,
                actor: $actor,
                subject: $clip,
                // Literal keys. Never the note.
                metadata: ['wave_id' => $brief->wave_id, 'assignment_id' => $brief->assignment_id, 'footage_submission_id' => $submission->id, 'footage_slot_id' => $slot->id, 'footage_clip_id' => $clip->id, 'slot_kind' => $slot->kind, 'refilm_round' => $submission->refilm_round],
                agencyId: $brief->agency_id,
            );

            return ['slot' => $slot->ulid, 'state' => $slot->state, 'block_state' => $this->blockStateOf($slot), 'footage_state' => $submission->state];
        });

        if ($tell) {
            $this->notifier->footageToCreator(HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail(), 'refilm', $actor);
        }

        return $out;
    }

    /** The state of the whole block this file belongs to, from all its files. */
    private function blockStateOf(FootageSlot $slot): string
    {
        $rows = FootageSlot::query()->withoutGlobalScopes()->where('submission_id', $slot->submission_id)->where('script_id', $slot->script_id)
            ->where('kind', $slot->kind)->where('ref', $slot->ref)->get()->all();

        return FootageSubmissions::blockState($rows);
    }

    private function stageOf(Wave $wave, HandoffBrief $brief): ?string
    {
        $slot = WaveCreator::query()->withoutGlobalScopes()->whereKey($brief->wave_creator_id)->first();

        return $slot === null ? null : WaveCreatorBoardRules::stageOf($wave, $slot);
    }

    private function lockedFor(HandoffBrief $found, string $clipUlid): array
    {
        $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
        $submission = FootageSubmissions::lockedFor($brief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        $probe = FootageContext::clipIn($submission, $clipUlid);
        $slot = FootageSlot::query()->withoutGlobalScopes()->whereKey($probe->slot_id)->lockForUpdate()->firstOrFail();
        $clip = FootageClip::query()->withoutGlobalScopes()->whereKey($probe->id)->lockForUpdate()->firstOrFail();

        if (! $submission->isSubmitted()) {
            throw new FootageRefused(FootageRefused::NOT_SUBMITTED, 'The creator has not submitted the footage yet.', 409);
        }
        if ($slot->retired_at !== null || $slot->current_clip_id !== $clip->id || $clip->status !== FootageClip::UPLOADED) {
            throw new FootageRefused(FootageRefused::CLIP_CHANGED, 'This clip was replaced. Look at the new one.', 409);
        }

        return [$brief, $submission, $slot, $clip];
    }

    /**
     * @return array{0: FootageSlot, 1: FootageClip, 2: HandoffBrief, 3: FootageSubmission}
     *
     * @throws FootageRefused
     */
    private function currentClip(Wave $wave, string $slotUlid, string $clipUlid): array
    {
        $brief = $this->briefOf($wave, $slotUlid);
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->first()
            ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        $clip = FootageContext::clipIn($submission, $clipUlid);
        $slot = FootageSlot::query()->withoutGlobalScopes()->whereKey($clip->slot_id)->firstOrFail();
        if ($slot->retired_at !== null || $slot->current_clip_id !== $clip->id || $clip->status !== FootageClip::UPLOADED || $clip->container === null) {
            throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        }
        if (! $submission->isSubmitted()) {
            throw new FootageRefused(FootageRefused::NOT_SUBMITTED, 'The creator has not submitted the footage yet.', 409);
        }

        return [$slot, $clip, $brief, $submission];
    }

    /** C9: the kept earlier clip of a re-filmed file, to PLAY only (never to download, approve or re-film). Null: not one of those. */
    private function earlierClip(Wave $wave, string $slotUlid, string $clipUlid): ?FootageClip
    {
        $brief = $this->briefOf($wave, $slotUlid);
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->first();
        if ($submission === null || ! $submission->isSubmitted()) {
            return null;
        }
        $clip = FootageContext::clipIn($submission, $clipUlid);
        $slot = FootageSlot::query()->withoutGlobalScopes()->whereKey($clip->slot_id)->firstOrFail();

        return FootageKeptClips::isLive($clip) && $slot->retired_at === null && $clip->container !== null ? $clip : null;
    }

    /** @return array{url: string, expires_in: int} */
    private function link(FootageClip $clip, int $minutes, ?string $disposition): array
    {
        try {
            $url = $this->storage->presignGet($clip->object_key, $minutes, $disposition, FootageLimits::mimeOf($clip->container));
        } catch (FootageStorageFailed) {
            throw new FootageRefused(FootageRefused::LINK_FAILED, 'The link could not be made right now. Try again in a moment.', 502);
        }

        return ['url' => $url, 'expires_in' => $minutes * 60];
    }

    /** The brief of the slot the route names, inside THIS wave: another wave's slot is a 404. */
    private function briefOf(Wave $wave, string $slotUlid): HandoffBrief
    {
        $slot = WaveCreator::query()->where('wave_id', $wave->id)->where('ulid', $slotUlid)->first();
        $brief = $slot === null ? null : HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->where('wave_id', $wave->id)->first();
        if ($brief === null || $brief->declined_at !== null) {
            throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        }

        return $brief;
    }
}
