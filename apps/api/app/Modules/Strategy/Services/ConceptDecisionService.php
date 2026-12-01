<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ConceptStatus;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptDecision;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;

/**
 * The client's decision on a concept, recorded by an admin or manager on the client's behalf (PL-2.3, ruling C5, Q13).
 * Append-only: a new decision is a new row and replaces the status; every decision is kept. Approved needs the client's
 * name (note optional, no comment); Changes requested needs the name and the client's comment. The audit row says that a
 * decision was made, its status and two flags; never the name, the note or the comment.
 */
final class ConceptDecisionService
{
    public function __construct(private readonly ConceptService $concepts) {}

    /**
     * @param  array{status: string, client_name?: string|null, note?: string|null, comment?: string|null, reason?: string|null}  $data  cleaned
     */
    public function record(Brand $brand, Wave $wave, string $conceptUlid, User $actor, array $data): WaveConceptDecision
    {
        StrategyGuard::assertBrandWritable($brand);

        $status = ConceptStatus::tryFrom($data['status']);
        if ($status === null || $status === ConceptStatus::Awaiting) {
            throw StrategyRuleViolation::decisionInvalid('A decision is Approved or Changes requested.');
        }
        $name = $data['client_name'] ?? '';
        $note = $data['note'] ?? null;
        $comment = $data['comment'] ?? null;
        if ($status === ConceptStatus::Approved && $comment !== null) {
            throw StrategyRuleViolation::decisionInvalid('An approval carries a note, not a comment.');
        }
        if ($status === ConceptStatus::ChangesRequested && ($comment === null || $comment === '')) {
            throw StrategyRuleViolation::decisionInvalid("The client's comment is required when changes are requested.");
        }
        if ($status === ConceptStatus::ChangesRequested) {
            $note = null;
        }

        // PL-5.1 S5: the agency's "record on the client's behalf" writes the answers table, as its own kind (never a client's answer).
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw StrategyRuleViolation::decisionInvalid('A reason is required to record an answer on the client\'s behalf.');
        }
        $out = app(ClientAnswerService::class)->concept(
            $brand, $wave, $conceptUlid, null, $status->value, ClientActor::agency($actor, $reason, $name === '' ? null : $name), $comment ?? $note,
        );

        return ClientAnswers::conceptNewest(WaveConcept::query()->where('ulid', $conceptUlid)->where('wave_id', $wave->id)->firstOrFail()->id)
            ?? throw StrategyRuleViolation::conflict404();
    }

    /**
     * Every decision of a concept, newest first (the history; the card shows only the latest).
     *
     * @return Collection<int, WaveConceptDecision>
     */
    public function history(Wave $wave, string $conceptUlid): Collection
    {
        $concept = $this->concepts->find($wave, $conceptUlid);

        return ClientAnswers::conceptHistory($concept->id);
    }

    public static function latest(WaveConcept $concept): ?WaveConceptDecision
    {
        return ClientAnswers::conceptNewest($concept->id);
    }
}
