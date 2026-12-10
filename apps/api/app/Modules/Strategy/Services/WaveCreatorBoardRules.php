<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Models\BoardCardMovement;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Boards\Services\BoardCardMoveService;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;

/**
 * THE one place a creator step moves a wave board's card (PL-3.1 plan 1.6, P8; PL-6's hand-off to Filming joins here as one
 * more row of the same table). Called with the WAVE LOCK held, from the decision service, from Remove and Replace, and from the
 * accept listener (after the accept has committed). Whatever it needs it reads UNDER the lock from the database, so whichever
 * of "the client approved" and "the creator accepted" commits second sees the first and moves the card.
 *
 * It never writes `board_cards` itself: it calls {@see BoardCardMoveService::moveByRule()}. Events, not a schedule: a card the
 * agency moved by hand stays where they put it until the next event of this table.
 */
final class WaveCreatorBoardRules
{
    public const TRIGGER_DECISION = 'decision';

    public const TRIGGER_ACCEPT = 'accept';

    public const TRIGGER_REMOVE = 'remove';

    public const TRIGGER_NOT_SELECTED = 'not_selected';

    public const TRIGGER_BRIEF_SENT = 'brief_sent';

    public const TRIGGER_DECLINED = 'declined';

    public const TRIGGER_FOOTAGE_SUBMITTED = 'footage_submitted';

    /** PL-7.1 (plan Q4, Q23): an editor started on one of the creator's jobs (assigned or claimed). */
    public const TRIGGER_EDITING_STARTED = 'editing_started';

    /** PL-7.1 walk fix A7 (ruling 2): no editor is on any of the creator's jobs any more: the card goes back from In edits. */
    public const TRIGGER_EDITING_RETURNED = 'editing_returned';

    /** PL-8 Part 2 (plan §10): a client batch with the creator's ads was sent (or sent again). */
    public const TRIGGER_CLIENT_SENT = 'client_sent';

    /** PL-8 Part 2: the agency sent the client's feedback on the creator's job to the editor. */
    public const TRIGGER_CLIENT_FEEDBACK = 'client_feedback';

    /** PL-8 Part 2: every ad of every job of the creator in this wave is client-approved. */
    public const TRIGGER_CLIENT_APPROVED = 'client_approved';

    /** PL-8 Part 2: the batch that moved the card to Client review was withdrawn. */
    public const TRIGGER_CLIENT_WITHDRAWN = 'client_withdrawn';

    /** PL-8 Part 2: a batch was sent but the card is not in In edits (moved by hand elsewhere): it stays, the agency is told. */
    public const CARD_NOT_MOVED_NOT_IN_EDITS = 'not_in_edits';

    public const CARD_NOT_MOVED_BEYOND_SELECTED = 'beyond_selected';

    /** PL-7.1: the stages a card leaves for In edits; from In edits on (or a manual move past it, or Dropped) the rule never moves it back. */
    private const array BEFORE_EDITS = ['selected', 'filming', 'submitted'];

    /**
     * Rows 2 to 14 of the plan's table. Returns what the caller should tell the person.
     *
     * @return array{moved: bool, card_not_moved: string|null}
     */
    public static function reconcile(Wave $locked, WaveCreator $slot, string $trigger, ?User $actor = null): array
    {
        $none = ['moved' => false, 'card_not_moved' => null];
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return $none;
        }
        [$assignment, $card] = $found;
        $stage = $card->column?->stage_key;

        $latest = ClientAnswers::creatorNewest($slot->id);
        if ($latest === null) {
            return $none;
        }

        if ($latest->status === CreatorDecisionStatus::Approved) {
            // Rows 3 and 7: approved AND accepted, still in Invited. Every other column is left alone (rows 4 to 6, 9).
            if ($stage === 'invited' && $assignment->status->countsAsSelected()) {
                return self::move($locked, $slot, $assignment, $card, 'selected', 'wave_creator.selected', $trigger, $actor);
            }

            return $none;
        }

        // Suggest another changes the card only on a DECISION (row 8: an accept over it does nothing).
        if ($trigger !== self::TRIGGER_DECISION) {
            return $none;
        }
        if ($stage === 'selected') {
            return self::move($locked, $slot, $assignment, $card, 'invited', $latest->status === CreatorDecisionStatus::SuggestAnother ? 'wave_creator.suggested_another' : 'wave_creator.reverted', $trigger, $actor);
        }
        if ($stage !== null && in_array($stage, ['filming', 'submitted', 'in_edits', 'client_review', 'approved'], true)) {
            return ['moved' => false, 'card_not_moved' => self::CARD_NOT_MOVED_BEYOND_SELECTED];
        }

        return $none;
    }

    /** Rows 15 and 18 (before the slot is deleted): Selected goes back to Invited, Filming and later REFUSES. */
    public static function release(Wave $locked, WaveCreator $slot, ?User $actor): void
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return;
        }
        [$assignment, $card] = $found;
        $stage = $card->column?->stage_key;

        if ($stage === 'selected') {
            self::move($locked, $slot, $assignment, $card, 'invited', 'wave_creator.removed', self::TRIGGER_REMOVE, $actor);
        }
    }

    /** Row 17: refused BEFORE anything is written. */
    /** The stage key of the creator's card in this wave's campaign, or null when there is no card (PL-6.1). */
    public static function stageOf(Wave $locked, WaveCreator $slot): ?string
    {
        $found = self::cardOf($locked, $slot);

        return $found === null ? null : $found[1]->column?->stage_key;
    }

    /** PL-6.1 "not selected": the card goes to Dropped (the card face reads the assignment's reason, not a column name). */
    public static function drop(Wave $locked, WaveCreator $slot, ?User $actor): void
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return;
        }
        [$assignment, $card] = $found;
        self::move($locked, $slot, $assignment, $card, 'dropped', 'wave_creator.not_selected', self::TRIGGER_NOT_SELECTED, $actor);
    }

    /** PL-6.2 Q4: the brief was sent: the card goes to Filming (from then on Remove and Replace are refused, as for any working card). */
    public static function toFilming(Wave $locked, WaveCreator $slot, ?User $actor): void
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return;
        }
        [$assignment, $card] = $found;
        self::move($locked, $slot, $assignment, $card, 'filming', 'wave_creator.brief_sent', self::TRIGGER_BRIEF_SENT, $actor);
    }

    /** PL-6.3: the creator submitted her footage: the card goes to "Submitted / in review". It stays there; "Footage approved" is a mark, not a column. */
    public static function toSubmitted(Wave $locked, WaveCreator $slot, ?User $actor): void
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return;
        }
        [$assignment, $card] = $found;
        self::move($locked, $slot, $assignment, $card, 'submitted', 'wave_creator.footage_submitted', self::TRIGGER_FOOTAGE_SUBMITTED, $actor);
    }

    /**
     * PL-7.1 (plan Q4, Q23): the first editor is on a job of this creator: the card goes to "In edits" and stays there through PL-7. From
     * then on the agency's "Ask to re-film" is refused (`footage.editing_started`, PL-6.3 A8). Only from Selected, Filming or Submitted:
     * a card already in edits, moved further by hand, or dropped is left where it is.
     */
    public static function toInEdits(Wave $locked, WaveCreator $slot, ?User $actor): void
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return;
        }
        [$assignment, $card] = $found;
        if (! in_array($card->column?->stage_key, self::BEFORE_EDITS, true)) {
            return;
        }
        self::move($locked, $slot, $assignment, $card, 'in_edits', 'wave_creator.editing_started', self::TRIGGER_EDITING_STARTED, $actor);
    }

    /**
     * PL-7.1 walk fix A7 (Pedram's ruling 2, tech-debt 140): the creator's jobs are all back in the pool (given back, or the editor removed)
     * and none has a cut uploaded: the card returns to the column it came from, which its own "editing started" move recorded
     * (`board_card_movements.from_column_id`). The caller decides that the jobs allow it ({@see EditingJobs::cardBackIfIdle()})
     * and holds the WAVE LOCK. Only a card still in In edits moves: one the agency moved by hand, or that a rule moved on, stays. The
     * column it goes back to must still be on the board and be one of the columns a card leaves for In edits; otherwise it stays.
     */
    public static function backFromEdits(Wave $locked, WaveCreator $slot, ?User $actor): bool
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return false;
        }
        [$assignment, $card] = $found;
        if ($card->column?->stage_key !== 'in_edits') {
            return false;
        }
        $from = BoardCardMovement::query()
            ->where('card_id', $card->id)
            ->where('to_column_id', $card->column_id)
            ->where('triggered_event_key', 'wave_creator.editing_started')
            ->orderByDesc('id')
            ->value('from_column_id');
        if ($from === null) {
            return false;
        }
        $target = BoardColumn::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('board_id', $card->board_id)->whereKey($from)->first();
        if ($target === null || ! in_array($target->stage_key, self::BEFORE_EDITS, true)) {
            return false;
        }

        return self::move($locked, $slot, $assignment, $card, (string) $target->stage_key, 'wave_creator.editing_returned', self::TRIGGER_EDITING_RETURNED, $actor)['moved'];
    }

    /**
     * PL-8 Part 2 (plan §10): a client batch holding the creator's ads was sent or sent again: In edits → Client review. A card already
     * in Client review stays without a word; a card anywhere else (moved by hand) stays and the caller tells the agency
     * (`card_not_moved` = `not_in_edits`). No card: nothing.
     *
     * @return array{moved: bool, card_not_moved: string|null}
     */
    public static function toClientReview(Wave $locked, WaveCreator $slot, ?User $actor): array
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return ['moved' => false, 'card_not_moved' => null];
        }
        [$assignment, $card] = $found;
        $stage = $card->column?->stage_key;
        if ($stage === 'client_review') {
            return ['moved' => false, 'card_not_moved' => null];
        }
        if ($stage !== 'in_edits') {
            return ['moved' => false, 'card_not_moved' => self::CARD_NOT_MOVED_NOT_IN_EDITS];
        }

        return self::move($locked, $slot, $assignment, $card, 'client_review', 'client_ad_batch.sent', self::TRIGGER_CLIENT_SENT, $actor);
    }

    /** PL-8 Part 2: the agency sent the client's feedback to the editor: Client review → In edits. Any other column: left alone. */
    public static function clientFeedbackToEdits(Wave $locked, WaveCreator $slot, ?User $actor): bool
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null || $found[1]->column?->stage_key !== 'client_review') {
            return false;
        }

        return self::move($locked, $slot, $found[0], $found[1], 'in_edits', 'client_ad_submission.forwarded', self::TRIGGER_CLIENT_FEEDBACK, $actor)['moved'];
    }

    /** PL-8 Part 2: every ad of the creator's jobs is client-approved (the caller decides that): Client review → Approved. */
    public static function clientApproved(Wave $locked, WaveCreator $slot, ?User $actor): bool
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null || $found[1]->column?->stage_key !== 'client_review') {
            return false;
        }

        return self::move($locked, $slot, $found[0], $found[1], 'approved', 'client_ad_batch.client_approved', self::TRIGGER_CLIENT_APPROVED, $actor)['moved'];
    }

    /**
     * PL-8 Part 2 (plan §10): the batch was withdrawn: a card still in Client review that a batch moved there (its movement row says
     * so, as {@see backFromEdits()} reads it) goes back to the column it came from, when that is In edits. The caller decides that no
     * other batch with the creator's ads is still with the client.
     */
    public static function backFromClientReview(Wave $locked, WaveCreator $slot, ?User $actor): bool
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return false;
        }
        [$assignment, $card] = $found;
        if ($card->column?->stage_key !== 'client_review') {
            return false;
        }
        $from = BoardCardMovement::query()->where('card_id', $card->id)->where('to_column_id', $card->column_id)
            ->where('triggered_event_key', 'client_ad_batch.sent')->orderByDesc('id')->value('from_column_id');
        $target = $from === null ? null : BoardColumn::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('board_id', $card->board_id)->whereKey($from)->first();
        if ($target === null || $target->stage_key !== 'in_edits') {
            return false;
        }

        return self::move($locked, $slot, $assignment, $card, 'in_edits', 'client_ad_batch.withdrawn', self::TRIGGER_CLIENT_WITHDRAWN, $actor)['moved'];
    }

    /** PL-6.2 Q4: a Confirmed creator declined: the card goes to Dropped (not a working stage), so Replace can be used. */
    public static function dropDeclined(Wave $locked, WaveCreator $slot, ?User $actor): void
    {
        $found = self::cardOf($locked, $slot);
        if ($found === null) {
            return;
        }
        [$assignment, $card] = $found;
        self::move($locked, $slot, $assignment, $card, 'dropped', 'wave_creator.declined', self::TRIGGER_DECLINED, $actor);
    }

    public static function assertRemovable(Wave $locked, WaveCreator $slot): void
    {
        $found = self::cardOf($locked, $slot);
        $stage = $found === null ? null : $found[1]->column?->stage_key;
        if ($stage !== null && in_array($stage, ['filming', 'submitted', 'in_edits', 'client_review', 'approved'], true)) {
            throw StrategyRuleViolation::creatorRemoveBlockedInWork();
        }
    }

    /**
     * @return array{0: CampaignAssignment, 1: BoardCard}|null
     */
    private static function cardOf(Wave $locked, WaveCreator $slot): ?array
    {
        if ($locked->campaign_id === null) {
            return null;
        }
        $assignment = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $locked->agency_id)->where('campaign_id', $locked->campaign_id)
            ->where('creator_id', $slot->creator_id)->orderByDesc('id')->first();
        if ($assignment === null) {
            return null;
        }
        $card = BoardCard::query()->withoutGlobalScope(BelongsToAgencyScope::class)->with('column')
            ->where('assignment_id', $assignment->id)->first();
        if ($card === null) {
            return null;
        }
        $card->setRelation('assignment', $assignment);

        return [$assignment, $card];
    }

    /**
     * @return array{moved: bool, card_not_moved: string|null}
     */
    private static function move(Wave $locked, WaveCreator $slot, CampaignAssignment $assignment, BoardCard $card, string $stageKey, string $eventKey, string $trigger, ?User $actor): array
    {
        $target = BoardColumn::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('board_id', $card->board_id)->where('stage_key', $stageKey)->first();
        if ($target === null) {
            return ['moved' => false, 'card_not_moved' => null];
        }

        $from = $card->column_id;
        app(BoardCardMoveService::class)->moveByRule($card, $target, $eventKey, $actor?->id);

        if ($from !== $target->id) {
            Audit::log(
                action: AuditAction::WaveCreatorCardMoved,
                actor: $actor,
                subject: $card,
                // Literal keys: ids, the slot number, and the trigger. No name, no text.
                metadata: ['wave' => $locked->ulid, 'market' => DB::table('wave_markets')->where('id', $slot->market_id)->value('ulid'), 'slot' => $slot->slot, 'assignment_id' => $assignment->id, 'from_column_id' => $from, 'to_column_id' => $target->id, 'trigger' => $trigger],
                agencyId: $locked->agency_id,
            );
        }

        return ['moved' => true, 'card_not_moved' => null];
    }
}
