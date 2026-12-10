<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdDraft;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-8 Part 2 (plan §3.5 step 1, §4.2, §6): the brand's SUBMIT of one sending of a batch. One Submit per sending (the unique
 * `(batch_id, send_number)`); retry-safe by the caller's request id (the same id answers the first result, `created: false`).
 *
 * Under the WAVE lock (the board rule needs it) and then the BATCH row FOR UPDATE (draft decisions take the same lock; client comments
 * take it FOR SHARE and re-read `submitted`, so a colleague's comment lands either before, inside the submission, or after, refused):
 *  - the caller's `send_number` must be the batch's current one (`submit.stale`); a second Submit of the sending is `submit.already`;
 *  - RQ7: every item of the CURRENT sending has a draft (`submit.incomplete`, with the number missing), and a "changes" draft still has
 *    a note or a live comment of the brand (`decision.needs_note_or_comment`);
 *  - each draft becomes an `editing_ad_decisions` row (`client`, the person who set the draft, the SENT version, the submission); these
 *    rows change no ad state and open no round (the agency's own decisions are unchanged); the drafts are deleted;
 *  - every client draft comment of those items gets the submission;
 *  - one submission row with its counts; an audit row with the person as actor (ids and counts only);
 *  - a creator whose ads are now all client-approved moves Client review → Approved (plan §10);
 *  - after the commit: the agency's bell and mail.
 */
final class ClientAdSubmit
{
    /**
     * @return array<string, mixed> the submission, plus `created`
     *
     * @throws EditingRefused
     */
    public function submit(ClientPerson $person, ClientAdBatch $found, int $sendNumber, string $requestId): array
    {
        try {
            return DB::transaction(function () use ($person, $found, $sendNumber, $requestId): array {
                Wave::query()->withoutGlobalScopes()->whereKey($found->wave_id)->lockForUpdate()->firstOrFail();
                $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->first();
                if ($batch === null || $batch->state !== ClientAdBatch::SENT || $batch->brand_id !== $person->brand_id || $batch->agency_id !== $person->agency_id) {
                    throw EditingRefused::notFound();
                }
                $same = ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->where('request_id', $requestId)->first();
                if ($same !== null) {
                    return self::present($same) + ['created' => false];
                }
                if ($sendNumber !== $batch->send_count) {
                    throw new EditingRefused(EditingRefused::SUBMIT_STALE, 'Your agency sent newer versions. Look at them before you send your feedback.', 409, ['send_number' => $batch->send_count]);
                }
                if (ClientAdWall::submitted($batch)) {
                    throw new EditingRefused(EditingRefused::SUBMIT_ALREADY, 'Someone at your company already sent the feedback on this batch.', 409);
                }

                return $this->write($person, $batch, $requestId) + ['created' => true];
            });
        } catch (UniqueConstraintViolationException) {
            // Two Submits of one sending at once: the unique index decides; the loser hears what the check says.
            throw new EditingRefused(EditingRefused::SUBMIT_ALREADY, 'Someone at your company already sent the feedback on this batch.', 409);
        }
    }

    /** @return array<string, mixed> */
    public static function present(ClientAdSubmission $s): array
    {
        return ['submission' => [
            'id' => $s->ulid,
            'send_number' => $s->send_number,
            'submitted_at' => $s->submitted_at->toIso8601String(),
            'counts' => ['approved' => $s->approved_count, 'changes_requested' => $s->changes_count, 'comments' => $s->comment_count],
        ]];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    private function write(ClientPerson $person, ClientAdBatch $batch, string $requestId): array
    {
        $items = ClientAdWall::currentItems($batch);
        $drafts = ClientAdDraft::query()->withoutGlobalScopes()->whereIn('item_id', $items->pluck('id')->all())->lockForUpdate()->get()->keyBy('item_id');
        $missing = $items->filter(static fn (ClientAdBatchItem $i): bool => ! $drafts->has($i->id))->count();
        if ($items->isEmpty() || $missing > 0) {
            throw new EditingRefused(EditingRefused::SUBMIT_INCOMPLETE, 'Decide on every ad before you send your feedback.', 422, ['missing' => $missing]);
        }
        $viewer = Viewer::client($person);
        foreach ($items as $i) {
            $d = $drafts->get($i->id);
            if ($d !== null && $d->decision === ClientAdDraft::CHANGES_REQUESTED && $d->note === null
                && ! EditingCommentScope::clientOf($viewer, $i->id)->where('author_kind', EditingComment::BY_CLIENT)->whereNull('parent_id')->whereNull('deleted_at')->exists()) {
                throw new EditingRefused(EditingRefused::DECISION_NEEDS_NOTE_OR_COMMENT, 'Add a note or a comment on the video to say what to change.', 422, ['item' => $i->ulid]);
            }
        }

        $now = Carbon::now();
        $approved = $drafts->filter(static fn (ClientAdDraft $d): bool => $d->decision === ClientAdDraft::APPROVED)->count();
        $changes = $drafts->count() - $approved;
        $s = ClientAdSubmission::query()->create([
            'agency_id' => $batch->agency_id, 'batch_id' => $batch->id, 'send_number' => $batch->send_count, 'client_person_id' => $person->id,
            'submitted_at' => $now, 'approved_count' => $approved, 'changes_count' => $changes, 'comment_count' => 0, 'request_id' => $requestId,
        ]);
        foreach ($items as $i) {
            $d = $drafts->get($i->id);
            if ($d === null) {
                continue;
            }
            EditingAdDecision::query()->create([
                'agency_id' => $batch->agency_id, 'job_id' => $i->job_id, 'ad_id' => $i->ad_id, 'ad_version_id' => $i->ad_version_id, 'round_id' => null,
                'decision' => $d->decision, 'note' => $d->note, 'decided_by_kind' => EditingAdDecision::BY_CLIENT, 'decided_by_user_id' => null,
                'decided_by_client_person_id' => $d->client_person_id, 'client_submission_id' => $s->id,
            ]);
        }
        $comments = EditingCommentScope::submitDrafts($s->id, array_values(array_map('intval', $items->pluck('id')->all())));
        $s->forceFill(['comment_count' => $comments])->save();
        ClientAdDraft::query()->withoutGlobalScopes()->whereIn('id', $drafts->pluck('id')->all())->delete();

        Audit::log(
            action: AuditAction::ClientAdBatchSubmitted,
            actor: $person,
            actorType: 'client_person',
            subject: $batch,
            metadata: ['batch_id' => $batch->id, 'submission_id' => $s->id, 'send_number' => $s->send_number, 'approved_count' => $approved, 'changes_count' => $changes, 'comment_count' => $comments],
            agencyId: $batch->agency_id,
        );
        $wave = Wave::query()->withoutGlobalScopes()->whereKey($batch->wave_id)->firstOrFail();
        ClientAdBoard::approvedCheck($wave, EditingJob::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('job_id')->unique()->all())->get(), null);
        $id = $s->id;
        DB::afterCommit(static fn () => app(ClientAdNotifier::class)->submitted($id));

        return self::present($s->refresh());
    }
}
