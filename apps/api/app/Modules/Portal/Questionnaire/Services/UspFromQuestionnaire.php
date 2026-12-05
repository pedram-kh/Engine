<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Strategy\Services\UspService;
use App\Modules\Strategy\StrategyLimits;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;

/**
 * "Use as starting USPs" (PL-6X.1 ruling 9). Takes the rows of the questionnaire's USP answer and adds them to a wave as USP cards.
 *
 * APPENDS ONLY: it never replaces, edits, reorders or removes a card, and it stops at the cap of six (the rest are reported, never cut
 * into the cards that exist). A row is skipped, with a reason, when it has no title (`no_title`), a title or explainer over the limit
 * (`title_too_long`, `explainer_too_long`), a title the wave already has (`already_there`, compared case-blind) or when the wave is full
 * (`cap`). One transaction under the wave lock, so two people pressing it together cannot pass the cap.
 * Who may press it: the same people who may add a USP (the caller authorises `create` on a USP).
 * Audit: ids and counts only, never a title.
 */
final class UspFromQuestionnaire
{
    public function __construct(private readonly UspService $usps) {}

    /**
     * @return array{added: list<array<string, mixed>>, skipped: list<array{row: int, reason: string}>}
     *
     * @throws QuestionnaireRefused
     */
    public function apply(Brand $brand, Wave $wave, User $actor, BrandQuestionnaire $q): array
    {
        $answer = BrandQuestionnaireAnswer::query()->where('questionnaire_id', $q->id)->where('question_key', 'usps')->first();
        $rows = is_array($answer?->value) && array_is_list($answer->value) ? $answer->value : [];
        if ($rows === []) {
            throw new QuestionnaireRefused(422, 'no_usps', 'The questionnaire has no USPs yet.');
        }
        StrategyGuard::assertBrandWritable($brand);

        return DB::transaction(function () use ($brand, $wave, $actor, $q, $rows): array {
            $locked = StrategyGuard::lockWave($wave);
            $titles = WaveUsp::query()->where('wave_id', $locked->id)->pluck('title')->map(static fn ($t): string => mb_strtolower(trim((string) $t)))->all();
            $room = StrategyLimits::USP_MAX - count($titles);
            $added = [];
            $skipped = [];
            foreach ($rows as $i => $row) {
                $title = trim((string) ($row['title'] ?? ''));
                $explainer = trim((string) ($row['explainer'] ?? ''));
                $reason = match (true) {
                    $title === '' => 'no_title',
                    mb_strlen($title) > StrategyLimits::USP_TITLE => 'title_too_long',
                    mb_strlen($explainer) > StrategyLimits::USP_EXPLAINER => 'explainer_too_long',
                    in_array(mb_strtolower($title), $titles, true) => 'already_there',
                    $room <= 0 => 'cap',
                    default => null,
                };
                if ($reason !== null) {
                    $skipped[] = ['row' => $i + 1, 'reason' => $reason];

                    continue;
                }
                $usp = $this->usps->create($brand, $locked, $actor, ['title' => $title, 'explainer' => $explainer === '' ? null : $explainer]);
                $titles[] = mb_strtolower($title);
                $room--;
                $added[] = ['row' => $i + 1, 'usp' => $usp->ulid];
            }
            Audit::log(
                action: AuditAction::QuestionnaireUspsUsed,
                actor: $actor,
                subject: $q,
                agencyId: $q->agency_id,
                metadata: ['questionnaire' => $q->ulid, 'wave' => $locked->ulid, 'added' => count($added), 'skipped' => count($skipped)],
            );

            return ['added' => $added, 'skipped' => $skipped];
        });
    }
}
