<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;

/**
 * PL-6.3: who may touch which footage, in the one place. Ownership is STRUCTURAL: the brief is found through the signed-in creator's own
 * assignment, a slot through that brief's submission, a clip through that slot; an id that is not hers is the same 404 as one that
 * does not exist, and no storage call is made before the row is found.
 */
final class FootageContext
{
    /** @throws FootageRefused */
    public static function briefOf(Creator $creator, string $assignmentUlid): HandoffBrief
    {
        $assignment = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('creator_id', $creator->id)->where('ulid', $assignmentUlid)->first();
        $brief = $assignment === null ? null : HandoffBrief::query()->withoutGlobalScopes()
            ->where('assignment_id', $assignment->id)->where('creator_id', $creator->id)->first();
        if ($brief === null) {
            throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        }

        return $brief;
    }

    /**
     * The brief row, locked. A declined brief takes no more footage.
     *
     * @throws FootageRefused
     */
    public static function lockedBrief(HandoffBrief $found): HandoffBrief
    {
        $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
        if ($brief->declined_at !== null) {
            throw new FootageRefused(FootageRefused::DECLINED, 'You declined this brief.', 409);
        }

        return $brief;
    }

    /** @throws FootageRefused */
    public static function slotIn(FootageSubmission $submission, string $slotUlid, bool $lock = false): FootageSlot
    {
        $q = FootageSlot::query()->withoutGlobalScopes()->where('submission_id', $submission->id)->where('ulid', $slotUlid);
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->first() ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
    }

    /** @throws FootageRefused */
    public static function clipIn(FootageSubmission $submission, string $clipUlid, bool $lock = false): FootageClip
    {
        $q = FootageClip::query()->withoutGlobalScopes()->where('ulid', $clipUlid)
            ->whereIn('slot_id', FootageSlot::query()->withoutGlobalScopes()->select('id')->where('submission_id', $submission->id));
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->first() ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
    }

    /**
     * May the creator send a clip to this slot now? Before she submits: any slot that is not approved. After: only a slot the agency
     * asked her to re-film (or re-filmed since and not resubmitted yet), or a NEW empty slot an update opened (the submission is then
     * `refilm_asked`). Approved clips are never replaced by her: the agency reopens one by asking to re-film.
     */
    public static function mayTouch(FootageSubmission $submission, FootageSlot $slot): bool
    {
        if ($slot->retired_at !== null || $slot->state === FootageSlot::APPROVED) {
            return false;
        }
        if (! $submission->isSubmitted()) {
            return true;
        }
        if ($submission->state !== FootageSubmission::REFILM_ASKED) {
            return false;
        }

        return $slot->state === FootageSlot::REFILM_ASKED
            || ($slot->state === FootageSlot::UPLOADED && $slot->refilm_at !== null)
            || $slot->state === FootageSlot::EMPTY;
    }

    /** @throws FootageRefused */
    public static function assertMayTouch(FootageSubmission $submission, FootageSlot $slot): void
    {
        if ($slot->retired_at !== null) {
            throw new FootageRefused(FootageRefused::SLOT_GONE, 'This part of the brief was removed.', 409);
        }
        if (! self::mayTouch($submission, $slot)) {
            throw new FootageRefused(FootageRefused::SLOT_LOCKED, $submission->isSubmitted() ? 'Your footage is submitted. You can change only the clips the agency asked you to re-film.' : 'This clip is approved and cannot be replaced.', 409);
        }
    }
}
