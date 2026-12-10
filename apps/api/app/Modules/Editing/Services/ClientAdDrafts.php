<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdDraft;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-8 (plan §3.1, §4.2, §6): the brand's DRAFT decision on one sent item: `approved`, `changes_requested` (with a note, or with a comment
 * of the brand on that item: `decision.needs_note_or_comment` otherwise), or `clear` (the row is deleted: "not reviewed"). Any person of the
 * brand may set, change or clear it (R3); the row keeps the last person. A draft is not a record: it is never audited, never shown to the
 * agency, and becomes a decision only at Submit (PL-8 Part 2).
 *
 * Race (plan §6): the batch row FOR UPDATE (the same lock Submit takes), then the draft row; the caller's `revision` must be the draft's
 * (0 when there is none), so of two people deciding one ad at once the second gets `stale`. Refused once the current sending was submitted
 * (`decision.submitted`), on an item sent again (`item.superseded`), and on a withdrawn batch (the fixed 404).
 */
final class ClientAdDrafts
{
    public const string CLEAR = 'clear';

    /**
     * @return array{draft: array<string, mixed>|null}
     *
     * @throws EditingRefused
     */
    public function decide(ClientPerson $person, ClientAdBatchItem $found, string $decision, ?string $note, int $revision): array
    {
        if (! in_array($decision, [ClientAdDraft::APPROVED, ClientAdDraft::CHANGES_REQUESTED, self::CLEAR], true)) {
            throw new EditingRefused(EditingRefused::INVALID, 'Pick approve, ask for changes, or clear.', 422, ['field' => 'decision']);
        }
        $text = $note === null || trim($note) === '' ? null : EditingAssignments::plain($note);
        if ($text !== null && mb_strlen($text) > EditingComments::MAX_LENGTH) {
            throw new EditingRefused(EditingRefused::INVALID, 'A note is 1 to 2000 characters.', 422, ['field' => 'note']);
        }
        if ($decision !== ClientAdDraft::CHANGES_REQUESTED) {
            $text = null;   // a note goes with "changes" only (the CHECK)
        }

        return DB::transaction(function () use ($person, $found, $decision, $text, $revision): array {
            $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($found->batch_id)->lockForUpdate()->first();
            if ($batch === null || $batch->state !== ClientAdBatch::SENT || $batch->brand_id !== $person->brand_id || $batch->agency_id !== $person->agency_id) {
                throw EditingRefused::notFound();
            }
            $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail();
            if ($item->superseded_at !== null) {
                throw new EditingRefused(EditingRefused::ITEM_SUPERSEDED, 'A newer version of this ad was sent. Decide on that one.', 409);
            }
            if (ClientAdWall::submitted($batch)) {
                throw new EditingRefused(EditingRefused::DECISION_SUBMITTED, 'Your feedback on this batch was already sent.', 409);
            }
            if (! ClientAdWall::inSending($batch, $item)) {
                // PL-8 Part 2: an unchanged ad carried over by "send again" keeps the decision the brand already sent.
                throw new EditingRefused(EditingRefused::ITEM_NOT_IN_SENDING, 'You already sent your decision on this ad.', 409);
            }
            $draft = ClientAdDraft::query()->withoutGlobalScopes()->where('item_id', $item->id)->lockForUpdate()->first();
            $current = $draft === null ? 0 : $draft->revision;
            if ($current !== $revision) {
                throw new EditingRefused(EditingRefused::CLIENT_STALE, 'Someone at your company changed this decision. Look again.', 409, ['revision' => $current]);
            }
            if ($decision === self::CLEAR) {
                $draft?->delete();

                return ['draft' => null];
            }
            if ($decision === ClientAdDraft::CHANGES_REQUESTED && $text === null && ! $this->hasBrandComment($person, $item)) {
                throw new EditingRefused(EditingRefused::DECISION_NEEDS_NOTE_OR_COMMENT, 'Add a note or a comment on the video to say what to change.', 422);
            }
            $values = ['decision' => $decision, 'note' => $text, 'client_person_id' => $person->id, 'decided_at' => Carbon::now()];
            if ($draft === null) {
                $draft = ClientAdDraft::query()->create($values + ['agency_id' => $item->agency_id, 'item_id' => $item->id, 'revision' => 1]);
            } else {
                $draft->forceFill($values + ['revision' => $draft->revision + 1])->save();
            }

            return ['draft' => [
                'decision' => $draft->decision, 'note' => $draft->note, 'revision' => $draft->revision, 'decided_at' => $draft->decided_at->toIso8601String(),
                'by' => ['name' => $person->name],
            ]];
        });
    }

    /** A live top-level comment of the brand (any person of it) on this item. */
    private function hasBrandComment(ClientPerson $person, ClientAdBatchItem $item): bool
    {
        return EditingCommentScope::clientOf(Viewer::client($person), $item->id)->where('author_kind', EditingComment::BY_CLIENT)
            ->whereNull('parent_id')->whereNull('deleted_at')->exists();
    }
}
