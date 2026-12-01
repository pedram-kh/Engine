<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;

/**
 * The client's decision on a creator, recorded by an admin or manager on the client's behalf (PL-3.1, S4, P7). Append-only: a
 * new decision is a new row and the newest is current. Approved needs the client's name (a note is optional, no comment);
 * Suggest another needs the name and the client's comment. The audit row says that a decision was made, its status and two
 * flags; never the name, the note or the comment.
 *
 * After the row is written, in the same transaction and under the same wave lock, {@see WaveCreatorBoardRules::reconcile()}
 * moves the card when the table says so.
 */
final class WaveCreatorDecisionService
{
    public function __construct(private readonly WaveCreatorService $creators) {}

    /**
     * @param  array{status: string, client_name?: string|null, note?: string|null, comment?: string|null, reason?: string|null}  $data  cleaned
     * @return array{decision: WaveCreatorDecision, slot: WaveCreator, board: array{moved: bool, card_not_moved: string|null}}
     */
    public function record(Brand $brand, Wave $wave, User $actor, string $slotUlid, array $data): array
    {
        StrategyGuard::assertBrandWritable($brand);

        $status = CreatorDecisionStatus::tryFrom($data['status']);
        if ($status === null) {
            throw StrategyRuleViolation::creatorDecisionInvalid('A decision is Approved or Suggest another.');
        }
        $name = $data['client_name'] ?? '';
        $note = $data['note'] ?? null;
        $comment = $data['comment'] ?? null;
        if ($status === CreatorDecisionStatus::Approved && $comment !== null) {
            throw StrategyRuleViolation::creatorDecisionInvalid('An approval carries a note, not a comment.');
        }
        if ($status === CreatorDecisionStatus::SuggestAnother && ($comment === null || $comment === '')) {
            throw StrategyRuleViolation::creatorDecisionInvalid("The client's comment is required when another creator is suggested.");
        }
        if ($status === CreatorDecisionStatus::SuggestAnother) {
            $note = null;
        }

        // PL-5.1 S5: written to the answers table as an on-behalf record; the board rule runs inside the answer service.
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw StrategyRuleViolation::creatorDecisionInvalid('A reason is required to record an answer on the client\'s behalf.');
        }
        $out = app(ClientAnswerService::class)->creator($brand, $wave, $slotUlid, $status->value, ClientActor::agency($actor, $reason, $name === '' ? null : $name), $comment ?? $note);
        $slot = $this->creators->find($wave, $slotUlid);

        return ['decision' => ClientAnswers::creatorNewest($slot->id) ?? throw StrategyRuleViolation::conflict404(), 'slot' => $slot, 'board' => $out['board']];
    }

    /**
     * Every decision of a slot, newest first.
     *
     * @return Collection<int, WaveCreatorDecision>
     */
    public function history(Wave $wave, string $slotUlid): Collection
    {
        $slot = $this->creators->find($wave, $slotUlid);

        return ClientAnswers::creatorHistory($slot->id);
    }
}
