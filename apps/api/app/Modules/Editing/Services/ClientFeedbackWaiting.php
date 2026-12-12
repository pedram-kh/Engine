<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingJob;

/**
 * PL-8 walk ruling R.6.2 (F2): is client feedback on this ad waiting for "Send to editor"? Then, and only then, the agency may write
 * internal comments for the editor on the SENT version although the ad is approved and locked; they are held until the round opens
 * ({@see EditingCommentScope::forwardToRound()}).
 *
 * Waiting means: client ad review is on; the job and the ad are agency-approved; the version is the ad's current one AND the live sent
 * item's one, in a batch that is with the client; the batch's current sending was submitted and not yet sent to the editor; and the
 * brand asked for CHANGES on this ad. An ad the brand approved goes to no editor, so a comment on it would reach nobody: it stays locked.
 *
 * A write asks this with the job row locked. "Send to editor" locks the same row before it marks the submission, so a comment either
 * goes with the round or is refused.
 */
final class ClientFeedbackWaiting
{
    /** The id of the submission that waits, or null when nothing waits (with the flag off no batch table is read). */
    public static function submissionId(EditingJob $job, EditingAd $ad, int $versionId): ?int
    {
        if (! ClientAdReviewEnabled::active() || $job->state !== EditingJob::APPROVED || $ad->state !== EditingAd::APPROVED || $ad->current_version_id !== $versionId) {
            return null;
        }
        $batchId = ClientAdBatchItem::query()->withoutGlobalScopes()->where('ad_id', $ad->id)->where('ad_version_id', $versionId)->whereNull('superseded_at')
            ->whereIn('batch_id', ClientAdBatch::query()->withoutGlobalScopes()->select('id')->where('state', ClientAdBatch::SENT))->orderByDesc('id')->value('batch_id');
        if ($batchId === null) {
            return null;
        }
        $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($batchId)->firstOrFail();
        $s = ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->where('send_number', $batch->send_count)->whereNull('forwarded_at')->first();
        if ($s === null) {
            return null;
        }
        $asked = EditingAdDecision::query()->withoutGlobalScopes()->where('client_submission_id', $s->id)->where('ad_id', $ad->id)
            ->where('decision', EditingAdDecision::CHANGES_REQUESTED)->exists();

        return $asked ? $s->id : null;
    }
}
