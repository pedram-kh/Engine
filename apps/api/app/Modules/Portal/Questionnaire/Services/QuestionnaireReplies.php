<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientReplyRead;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireComment;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Services\ReplyReads;
use Illuminate\Database\Eloquent\Builder;

/**
 * Staging walk, part 3 (C1): the agency's replies under the brand's own comments on the questionnaire, and which of them this person has
 * not opened yet. A reply that was removed (or whose text was) does not count. Question codes and dates only: never the text, never who
 * at the agency wrote it.
 */
final class QuestionnaireReplies
{
    /** @return list<array{question: string, replied_at: string}> newest reply first */
    public static function unread(ClientPerson $person, BrandQuestionnaire $q): array
    {
        $newest = [];
        foreach (self::replies($q)->orderBy('id')->get(['id', 'question_key', 'created_at']) as $r) {
            $newest[$r->question_key] = $r;
        }
        $seen = ReplyReads::upTo($person, ClientReplyRead::QUESTION, array_map('strval', array_keys($newest)));
        $new = array_filter($newest, static fn (BrandQuestionnaireComment $r): bool => $r->id > ($seen[$r->question_key] ?? 0));
        usort($new, static fn (BrandQuestionnaireComment $a, BrandQuestionnaireComment $b): int => $b->id <=> $a->id);

        return array_map(static fn (BrandQuestionnaireComment $r): array => ['question' => $r->question_key, 'replied_at' => (string) $r->created_at?->toIso8601String()], $new);
    }

    /**
     * The person opened the question's comments and this reply (the newest one on their screen) was among them. A reply that came in
     * between stays unread.
     *
     * @throws QuestionnaireRefused
     */
    public static function read(ClientPerson $person, BrandQuestionnaire $q, string $questionKey, string $replyUlid): void
    {
        $id = self::replies($q)->where('question_key', $questionKey)->where('ulid', $replyUlid)->value('id') ?? throw QuestionnaireRefused::notFound();
        ReplyReads::mark($person, ClientReplyRead::QUESTION, $questionKey, (int) $id);
    }

    /** @return Builder<BrandQuestionnaireComment> */
    private static function replies(BrandQuestionnaire $q): Builder
    {
        return BrandQuestionnaireComment::query()->withoutGlobalScopes()->where('questionnaire_id', $q->id)->where('author_kind', 'agency')
            ->whereNull('deleted_at')->whereNull('text_removed_at')
            ->whereIn('parent_id', BrandQuestionnaireComment::query()->withoutGlobalScopes()->select('id')->where('questionnaire_id', $q->id)->whereNull('parent_id')->where('author_kind', 'client'));
    }
}
