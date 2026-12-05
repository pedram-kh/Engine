<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;

/**
 * "Delete person" and the questionnaire (PL-6X.1 ruling 7 and the plan's erasure rows). The answers stay, and who gave them becomes null
 * on its own (`ON DELETE SET NULL`: the page says "a former client contact"). What does NOT go on its own is the person's own contact
 * details typed INTO an answer: the three "people" questions list names, roles and e-mail addresses. This removes every row of those
 * answers whose address is the deleted person's, by exact match on the normalised address, and bumps the revision so an open page sees a
 * change. Free text that merely names the person is not searched (a recorded residual risk, tech-debt 48).
 * Runs inside the Delete-person transaction, next to the audit scrub; writes no audit row (the person's own audit row says it was erased).
 */
final class QuestionnairePersonScrub
{
    /** @return int how many answers were changed */
    public static function run(ClientPerson $person): int
    {
        $q = BrandQuestionnaire::query()->withoutGlobalScopes()->where('brand_id', $person->brand_id)->first();
        if ($q === null) {
            return 0;
        }
        $keys = [];
        foreach (QuestionnaireDefinition::questions() as $question) {
            if ($question->kind === 'people') {
                $keys[] = $question->key;
            }
        }
        $changed = 0;
        $answers = BrandQuestionnaireAnswer::query()->withoutGlobalScopes()->where('questionnaire_id', $q->id)->whereIn('question_key', $keys)->lockForUpdate()->get();
        foreach ($answers as $answer) {
            $rows = is_array($answer->value) ? $answer->value : [];
            $kept = array_values(array_filter($rows, static fn ($r): bool => ! is_array($r) || ($r['email'] ?? null) !== $person->email_normalized));
            if (count($kept) === count($rows)) {
                continue;
            }
            $answer->forceFill(['value' => $kept === [] ? null : $kept, 'revision' => (int) $answer->revision + 1])->save();
            $changed++;
        }

        return $changed;
    }
}
