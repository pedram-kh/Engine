<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ConceptStatus;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Handoff\HandoffLock;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveConceptVersion;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * PL-5.1 (S3, S5, S7): the ONE writer of client answers: a person of the brand answers, or an agency user records an answer on the
 * client's behalf (with a required reason). Every answer is a new row (append-only); the newest row of a subject stands (D8). An undo
 * is a `withdrawn` row. Nothing is ever locked and no status is forced back to Draft.
 *
 * What an answer changes, under the wave's row lock and inside `StrategyTrackerSync::transaction` (the choke point):
 * - concept: `wave_concepts.status` (approved, changes requested; undo = awaiting). Only an answer on the NEWEST copy counts (D1).
 * - script: `wave_scripts.status` through `ScriptStatusService::apply`, only for an answer on the NEWEST version (D4); undo = Client review.
 * - creator: nothing on the slot; the board rule reconciles the card (D9).
 * - section: nothing (D6): shown only, never marks a step done.
 *
 * A retry with the same request id returns the first answer and writes nothing; an answer equal to the newest one of the same person
 * kind writes nothing either. The audit payload is ids and words only. After commit the registered listeners run (notifications).
 */
final class ClientAnswerService
{
    public const array CONCEPT_STATUSES = ['approved', 'changes_requested', 'withdrawn'];

    public const array CREATOR_STATUSES = ['approved', 'suggest_another', 'withdrawn'];

    /** @var list<Closure(WaveClientAnswer, Wave, bool): void> run after commit with the answer, the wave and whether a row was written */
    private static array $afterCommit = [];

    /** @var list<Closure(WaveClientAnswer, Wave, string): void> run after commit when a creator answer could not move the card (the code) */
    private static array $afterCardNotMoved = [];

    public function __construct(private readonly ConceptService $concepts, private readonly WaveCreatorService $creators) {}

    /** @param Closure(WaveClientAnswer, Wave, bool): void $listener */
    public static function afterCommit(Closure $listener): void
    {
        self::$afterCommit[] = $listener;
    }

    /** @param Closure(WaveClientAnswer, Wave, string): void $listener */
    public static function afterCardNotMoved(Closure $listener): void
    {
        self::$afterCardNotMoved[] = $listener;
    }

    /** For tests: forget every listener. */
    public static function forgetListeners(): void
    {
        self::$afterCommit = [];
        self::$afterCardNotMoved = [];
    }

    /**
     * @return array{answer: ?WaveClientAnswer, written: bool}
     */
    public function concept(Brand $brand, Wave $wave, string $conceptUlid, ?int $versionNumber, string $status, ClientActor $actor, ?string $comment = null, ?string $requestId = null): array
    {
        StrategyGuard::assertBrandWritable($brand);
        $this->assertStatus($status, self::CONCEPT_STATUSES);
        $comment = $this->assertReason($status, 'changes_requested', $comment, $actor);

        return $this->run($wave, 'concepts', $actor, function (Wave $locked) use ($conceptUlid, $versionNumber, $status, $actor, $comment, $requestId): array {
            $concept = $this->concepts->lockedConcept($locked, $conceptUlid);
            if ($concept->wave_id !== $locked->id) {
                throw StrategyRuleViolation::conflict404();
            }
            if (($early = $this->retry($actor, $requestId)) !== null) {
                return ['answer' => $early, 'written' => false];
            }

            $latest = ConceptVersions::latest($concept);
            if ($actor->isClient()) {
                if ($latest === null || $versionNumber === null) {
                    throw StrategyRuleViolation::conflict404();
                }
                if ($versionNumber !== (int) $latest->number) {
                    throw StrategyRuleViolation::conceptVersionChanged((int) $latest->number);
                }
            } elseif ($latest === null) {
                // An answer recorded for the client on a concept that was never sent: the copy it belongs to is made now.
                $latest = ConceptVersions::make($locked, $concept, $actor->user, 'on_behalf');
            }

            $current = ClientAnswers::currentConceptAnswer($concept->id, $latest->id);
            if ($this->isNoOp($current, $status, $actor, $concept->status === ConceptStatus::Awaiting)) {
                return ['answer' => $current, 'written' => false];
            }

            $answer = $this->write($locked, $actor, 'concept', $status, $requestId, [
                'market_id' => $concept->market_id, 'concept_id' => $concept->id, 'concept_version_id' => $latest->id,
            ]);
            $this->attachReason($locked, $answer, $actor, $comment, ['anchor_kind' => 'concept', 'market_id' => $concept->market_id, 'concept_id' => $concept->id, 'concept_version_id' => $latest->id], $status === 'changes_requested');

            $concept->status = match ($status) {
                'approved' => ConceptStatus::Approved,
                'changes_requested' => ConceptStatus::ChangesRequested,
                default => ConceptStatus::Awaiting,
            };
            $concept->save();

            $this->audit($locked, $answer, $actor, $concept->ulid, WaveMarket::query()->whereKey($concept->market_id)->value('ulid'), (int) $latest->number, $current?->status);

            return ['answer' => $answer, 'written' => true];
        });
    }

    /**
     * @return array{answer: ?WaveClientAnswer, written: bool, board: array{moved: bool, card_not_moved: string|null}}
     */
    public function creator(Brand $brand, Wave $wave, string $slotUlid, string $status, ClientActor $actor, ?string $comment = null, ?string $requestId = null): array
    {
        StrategyGuard::assertBrandWritable($brand);
        $this->assertStatus($status, self::CREATOR_STATUSES);
        $comment = $this->assertReason($status, 'suggest_another', $comment, $actor);

        /** @var array{answer: ?WaveClientAnswer, written: bool, board: array{moved: bool, card_not_moved: string|null}} $out */
        $out = $this->run($wave, 'creators', $actor, function (Wave $locked) use ($slotUlid, $status, $actor, $comment, $requestId): array {
            $slot = $this->creators->lockedSlot($locked, $slotUlid);
            if (($early = $this->retry($actor, $requestId)) !== null) {
                return ['answer' => $early, 'written' => false, 'board' => ['moved' => false, 'card_not_moved' => null]];
            }

            // PL-6.2 Q1: once the brief is sent the client's answer on this creator is locked (inside the wave lock).
            HandoffLock::assertCreatorAnswerOpen($slot->id);

            $current = ClientAnswers::currentCreatorAnswer($slot->id);
            if ($this->isNoOp($current, $status, $actor, ($legacy = ClientAnswers::creatorNewest($slot->id)) === null || $legacy->status !== CreatorDecisionStatus::Approved)) {
                return ['answer' => $current, 'written' => false, 'board' => ['moved' => false, 'card_not_moved' => null]];
            }

            $answer = $this->write($locked, $actor, 'creator', $status, $requestId, ['market_id' => $slot->market_id, 'wave_creator_id' => $slot->id]);
            $this->attachReason($locked, $answer, $actor, $comment, ['anchor_kind' => 'creator', 'market_id' => $slot->market_id, 'wave_creator_id' => $slot->id], $status === 'suggest_another');
            $this->audit($locked, $answer, $actor, $slot->ulid, WaveMarket::query()->whereKey($slot->market_id)->value('ulid'), null, $current?->status);

            // Ruling 9: the only automatic card move; a card past Selected never moves (the agency gets a warning).
            $board = WaveCreatorBoardRules::reconcile($locked, $slot, WaveCreatorBoardRules::TRIGGER_DECISION, $actor->user);

            return ['answer' => $answer, 'written' => true, 'board' => $board];
        });

        if (($out['written'] ?? false) === true && $out['answer'] instanceof WaveClientAnswer && $out['board']['card_not_moved'] !== null) {
            foreach (self::$afterCardNotMoved as $listener) {
                try {
                    $listener($out['answer'], $wave, (string) $out['board']['card_not_moved']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $out;
    }

    /**
     * @return array{answer: ?WaveClientAnswer, written: bool}
     */
    public function script(Brand $brand, Wave $wave, string $scriptUlid, int $versionNumber, string $status, ClientActor $actor, ?string $comment = null, ?string $requestId = null, ?int $expectedLatest = null): array
    {
        StrategyGuard::assertBrandWritable($brand);
        $this->assertStatus($status, self::CONCEPT_STATUSES);
        $comment = $this->assertReason($status, 'changes_requested', $comment, $actor);

        return $this->run($wave, 'scripts', $actor, function (Wave $locked) use ($scriptUlid, $versionNumber, $status, $actor, $comment, $requestId, $expectedLatest): array {
            $script = ScriptGuard::lockedScript($locked, $scriptUlid);
            if (($early = $this->retry($actor, $requestId)) !== null) {
                return ['answer' => $early, 'written' => false];
            }
            $latest = (int) WaveScriptVersion::query()->where('script_id', $script->id)->max('number');
            $version = WaveScriptVersion::query()->where('script_id', $script->id)->where('number', $versionNumber)->first();
            if ($version === null) {
                throw StrategyRuleViolation::conflict404();
            }
            if ($expectedLatest !== null && $latest !== $expectedLatest) {
                throw StrategyRuleViolation::scriptVersionChanged($latest);
            }
            // A person always answers on the newest version; the old agency endpoint may name an older one (recorded, no status change).
            if ($actor->isClient() && $latest !== $versionNumber) {
                throw StrategyRuleViolation::scriptVersionChanged($latest);
            }

            // PL-6.2 Q1: a script version that is part of a sent brief takes no new answer (a NEWER version still can).
            HandoffLock::assertScriptVersionAnswerOpen($version->id);

            $current = ClientAnswers::currentScriptAnswer($version->id);
            if ($this->isNoOp($current, $status, $actor, ! in_array($script->status, [ScriptStatus::Approved, ScriptStatus::ChangesRequested], true))) {
                return ['answer' => $current, 'written' => false];
            }

            $answer = $this->write($locked, $actor, 'script', $status, $requestId, [
                'market_id' => $script->market_id, 'script_id' => $script->id, 'script_version_id' => $version->id,
            ]);
            $this->attachReason($locked, $answer, $actor, $comment, ['anchor_kind' => 'script', 'market_id' => $script->market_id, 'script_id' => $script->id, 'script_version_id' => $version->id], $status === 'changes_requested');

            $onLatest = $versionNumber === $latest;
            if ($onLatest) {
                $to = match ($status) {
                    'approved' => ScriptStatus::Approved,
                    'changes_requested' => ScriptStatus::ChangesRequested,
                    default => in_array($script->status, [ScriptStatus::Approved, ScriptStatus::ChangesRequested], true) ? ScriptStatus::ClientReview : $script->status,
                };
                ScriptStatusService::apply($locked, $script, $to, $actor->user, $actor->isClient() ? 'client_person' : null, $actor->model);
            }

            $this->audit($locked, $answer, $actor, $script->ulid, ScriptGuard::marketUlid($script), $versionNumber, $current?->status);

            return ['answer' => $answer, 'written' => true];
        });
    }

    /**
     * A section answer: shown only (D6). `$contentHash` is the fingerprint of what the person saw; the reader compares it with now.
     *
     * @return array{answer: ?WaveClientAnswer, written: bool}
     */
    public function section(Brand $brand, Wave $wave, string $section, ?string $marketUlid, string $contentHash, string $status, ClientActor $actor, ?string $comment = null, ?string $requestId = null): array
    {
        StrategyGuard::assertBrandWritable($brand);
        if (! in_array($section, ['usps', 'personas', 'matrix'], true)) {
            throw StrategyRuleViolation::conflict404();
        }
        $this->assertStatus($status, self::CONCEPT_STATUSES);
        $comment = $this->assertReason($status, 'changes_requested', $comment, $actor);

        return $this->run($wave, 'plain', $actor, function (Wave $locked) use ($section, $marketUlid, $contentHash, $status, $actor, $comment, $requestId): array {
            $marketId = null;
            if ($section !== 'usps') {
                $marketId = WaveMarket::query()->where('wave_id', $locked->id)->where('ulid', (string) $marketUlid)->value('id');
                if ($marketId === null) {
                    throw StrategyRuleViolation::conflict404();
                }
            }
            if (($early = $this->retry($actor, $requestId)) !== null) {
                return ['answer' => $early, 'written' => false];
            }

            $current = ClientAnswers::currentSectionAnswer($locked->id, $section, $marketId === null ? null : (int) $marketId);
            if ($this->isNoOp($current, $status, $actor) && ($status === 'withdrawn' || $current?->content_hash === $contentHash)) {
                return ['answer' => $current, 'written' => false];
            }

            $answer = $this->write($locked, $actor, 'section', $status, $requestId, [
                'market_id' => $marketId, 'section_key' => $section, 'content_hash' => $contentHash,
            ]);
            $this->attachReason($locked, $answer, $actor, $comment, ['anchor_kind' => 'section', 'market_id' => $marketId, 'section_key' => $section], $status === 'changes_requested');
            $this->audit($locked, $answer, $actor, $section, $marketId === null ? null : WaveMarket::query()->whereKey($marketId)->value('ulid'), null, $current?->status);

            return ['answer' => $answer, 'written' => true];
        });
    }

    /** "Send new version": a new frozen copy; the concept goes back to Awaiting (only an answer on the newest copy counts, D1). */
    public function sendNewConceptVersion(Brand $brand, Wave $wave, string $conceptUlid, User $actor): WaveConceptVersion
    {
        StrategyGuard::assertBrandWritable($brand);

        return StrategyTrackerSync::transaction($wave, $actor, [StrategyStepState::CONCEPTS], function () use ($wave, $conceptUlid, $actor) {
            $locked = StrategyGuard::lockWave($wave);
            $concept = $this->concepts->lockedConcept($locked, $conceptUlid);
            $latest = ConceptVersions::latest($concept);
            if ($latest !== null && $latest->content_hash === ConceptVersions::liveHash($concept)) {
                return $latest;
            }
            $version = ConceptVersions::make($locked, $concept, $actor, 'send_new');
            if ($concept->status !== ConceptStatus::Awaiting) {
                $concept->status = ConceptStatus::Awaiting;
                $concept->save();
            }
            Audit::log(
                action: AuditAction::WaveConceptVersionMade,
                actor: $actor,
                subject: $concept,
                agencyId: $locked->agency_id,
                metadata: ['wave' => $locked->ulid, 'concept' => $concept->ulid, 'copy' => (int) $version->number, 'made_reason' => 'send_new'],
            );

            return $version;
        });
    }

    // ---- internals ----

    /**
     * @param  Closure(Wave): array{answer: ?WaveClientAnswer, written: bool}  $change
     * @return array{answer: ?WaveClientAnswer, written: bool}
     */
    private function run(Wave $wave, string $mode, ClientActor $actor, Closure $change): array
    {
        $result = match ($mode) {
            'scripts' => ScriptGuard::transaction($wave, $change),
            'creators' => WaveCreatorGuard::transaction($wave, $change),
            'concepts' => StrategyTrackerSync::transaction($wave, $actor->user, [StrategyStepState::CONCEPTS], static fn (): array => $change(StrategyGuard::lockWave($wave))),
            default => DB::transaction(static fn (): array => $change(StrategyGuard::lockWave($wave))),
        };

        // The transaction has committed here. A listener (a notification) never fails an answer that is already stored.
        if (($result['written'] ?? false) === true && $result['answer'] instanceof WaveClientAnswer) {
            // Through the connection's after-commit hook: when a caller wraps this in its own transaction, the listeners wait for THAT
            // commit and are dropped if it rolls back (PL-5.1 threat T20). With no outer transaction they run at once.
            $answer = $result['answer'];
            DB::afterCommit(static function () use ($answer, $wave): void {
                foreach (self::$afterCommit as $listener) {
                    try {
                        $listener($answer, $wave, true);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        }

        return $result;
    }

    /** @param list<string> $allowed */
    private function assertStatus(string $status, array $allowed): void
    {
        if (! in_array($status, $allowed, true)) {
            throw StrategyRuleViolation::answerInvalid('That answer is not allowed here.');
        }
    }

    /** The reason text of a "request changes" or "suggest another" (required for a client; the agency's own reason is separate). */
    private function assertReason(string $status, string $needsReason, ?string $comment, ClientActor $actor): ?string
    {
        $clean = $comment === null ? null : CommentText::clean($comment);
        if ($clean !== null && ! CommentText::valid($clean)) {
            throw StrategyRuleViolation::answerInvalid('The text is too long.');
        }
        if ($status === $needsReason && $clean === null && $actor->isClient()) {
            throw StrategyRuleViolation::answerInvalid('A reason is required.');
        }
        if ($status !== $needsReason) {
            // The text an agency user typed with an approval (the legacy "note") is kept as the thread's first comment (P1).
            return $actor->isClient() ? null : $clean;
        }
        if (! $actor->isClient()) {
            // Ruling 8: an answer recorded for the client carries the agency's reason (a stored column); the client's own words are optional.
            $reason = $actor->reason === null ? null : CommentText::clean($actor->reason);
            if ($reason === null) {
                throw StrategyRuleViolation::answerInvalid('A reason is required when you record an answer for the client.');
            }
        }

        return $clean;
    }

    private function retry(ClientActor $actor, ?string $requestId): ?WaveClientAnswer
    {
        if ($requestId === null || ! $actor->isClient()) {
            return null;
        }

        return WaveClientAnswer::query()->where('client_person_id', $actor->personId)->where('request_id', $requestId)->first();
    }

    /** A client answer equal to the newest one writes nothing; an on-behalf record always writes (it is deliberate). */
    private function isNoOp(?WaveClientAnswer $current, string $status, ClientActor $actor, bool $stateIsClean = true): bool
    {
        if ($current === null) {
            return $status === 'withdrawn' && $stateIsClean;
        }
        if (! $actor->isClient()) {
            return false;
        }

        return $current->status === $status;
    }

    /**
     * @param  array<string, mixed>  $subject
     */
    private function write(Wave $locked, ClientActor $actor, string $kind, string $status, ?string $requestId, array $subject): WaveClientAnswer
    {
        $reason = $actor->isClient() ? null : CommentText::clean($actor->reason);
        if (! $actor->isClient() && $reason === null) {
            throw StrategyRuleViolation::answerInvalid('A reason is required when you record an answer for the client.');
        }
        $name = $actor->isClient() || $actor->name === null ? null : CommentText::clean($actor->name);
        if ($name !== null && mb_strlen($name) > 80) {
            throw StrategyRuleViolation::answerInvalid('The name is too long.');
        }
        if ($reason !== null && mb_strlen($reason) > 500) {
            throw StrategyRuleViolation::answerInvalid('The reason is too long.');
        }

        $row = new WaveClientAnswer;
        $row->put([
            'agency_id' => $locked->agency_id, 'brand_id' => $locked->brand_id, 'wave_id' => $locked->id, 'subject_kind' => $kind, 'status' => $status,
            'by_kind' => $actor->isClient() ? WaveClientAnswer::BY_CLIENT : WaveClientAnswer::BY_AGENCY,
            'client_person_id' => $actor->isClient() ? $actor->personId : null,
            'recorded_by_user_id' => $actor->isClient() ? null : $actor->user?->id,
            'behalf_reason' => $reason, 'behalf_client_name' => $name,
            'request_id' => $actor->isClient() ? $requestId : null,
            'answered_at' => now(), 'created_at' => now(),
            ...array_intersect_key($subject, array_flip(['market_id', 'concept_id', 'wave_creator_id', 'script_id', 'section_key', 'concept_version_id', 'script_version_id', 'content_hash'])),
        ]);

        return $row;
    }

    /**
     * The reason given with "Request changes" or "Suggest another" is the FIRST comment of its thread.
     *
     * @param  array<string, mixed>  $anchor
     */
    private function attachReason(Wave $locked, WaveClientAnswer $answer, ClientActor $actor, ?string $text, array $anchor, bool $isReasonStatus): void
    {
        if ($text === null || (! $isReasonStatus && $actor->isClient())) {
            return;
        }
        $full = [...['section_key' => null, 'concept_id' => null, 'wave_creator_id' => null, 'script_id' => null, 'concept_version_id' => null,
            'script_version_id' => null, 'block_kind' => null, 'block_ref' => null, 'picture_kind' => null, 'picture_ref' => null], ...$anchor];
        $comment = ClientComments::post($locked, $full, $text, $actor, null, null, $isReasonStatus);
        DB::table('wave_client_answers')->where('id', $answer->id)->update(['reason_comment_id' => $comment->id]);
        $answer->setAttribute('reason_comment_id', $comment->id);
        $answer->syncOriginal();
    }

    private function audit(Wave $locked, WaveClientAnswer $answer, ClientActor $actor, string $item, ?string $market, ?int $copy, ?string $previousStatus): void
    {
        $action = ! $actor->isClient()
            ? AuditAction::WaveClientAnswerRecordedOnBehalf
            : ($answer->status === 'withdrawn' ? AuditAction::WaveClientAnswerWithdrawn : AuditAction::WaveClientAnswerRecorded);
        [$who, $type] = $actor->auditActor();
        Audit::log(
            action: $action,
            actor: $who,
            actorType: $type,
            subject: $answer,
            agencyId: $locked->agency_id,
            // Literal keys. Ids, words and numbers: never a name, a reason or a comment.
            metadata: [
                'wave' => $locked->ulid, 'market' => $market, 'subject' => (string) $answer->subject_kind, 'item' => $item, 'ref' => $answer->ulid,
                'by' => (string) $answer->by_kind, 'status' => (string) $answer->status, 'previous_status' => $previousStatus, 'copy' => $copy,
                'has_comment' => $answer->reason_comment_id !== null,
            ],
        );
    }
}
