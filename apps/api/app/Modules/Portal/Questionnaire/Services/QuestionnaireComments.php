<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireComment;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\CommentText;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-6X.1 ruling 7: comments on one question, between the brand's people and the agency. A sibling of the PL-5 wave comments (that table
 * is not altered), with the same behaviour: depth one, reply, resolve (any agency user, or the person who started the thread), edit
 * (author, only while nothing replied), delete (a delete with replies leaves "Comment removed"), and the admin's "Remove text".
 * A person deleted by the agency leaves the comment with no person: the page says "a former client contact".
 * Plain text, 1 to 1000 characters ({@see CommentText}). A request id makes a post safe to retry. Audit: ids and words only, never text.
 * The AGENCY is told when a client person posts (batched, see {@see QuestionnaireNotifier::commented()}); the client gets no automatic
 * notice of an agency comment (PL-5 ruling): the agency uses "Notify client".
 */
final class QuestionnaireComments
{
    public const int THREADS_PER_QUESTION = 100;

    public const int REPLIES_PER_THREAD = 50;

    public function __construct(private readonly QuestionnaireNotifier $notifier) {}

    /** @return Collection<int, BrandQuestionnaireComment> */
    public function list(BrandQuestionnaire $q, ?string $questionKey = null): Collection
    {
        return BrandQuestionnaireComment::query()->where('questionnaire_id', $q->id)
            ->when($questionKey !== null, static fn ($query) => $query->where('question_key', $questionKey))->orderBy('id')->get();
    }

    public function post(BrandQuestionnaire $q, string $questionKey, string $body, ClientActor $actor, ?string $parentUlid = null, ?string $requestId = null): BrandQuestionnaireComment
    {
        if (QuestionnaireDefinition::find($questionKey) === null) {
            throw QuestionnaireRefused::notFound();
        }
        $text = CommentText::clean($body);
        if (! CommentText::valid($text)) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'The comment must be 1 to '.CommentText::MAX.' characters.');
        }

        return DB::transaction(function () use ($q, $questionKey, $text, $actor, $parentUlid, $requestId): BrandQuestionnaireComment {
            $locked = $this->lock($q);
            if ($requestId !== null) {
                $earlier = BrandQuestionnaireComment::query()->where('request_id', $requestId)
                    ->when($actor->isClient(), static fn ($query) => $query->where('client_person_id', $actor->personId), static fn ($query) => $query->where('author_user_id', $actor->user?->id))->first();
                if ($earlier !== null) {
                    return $earlier;
                }
            }
            $parent = null;
            if ($parentUlid !== null) {
                $parent = BrandQuestionnaireComment::query()->where('questionnaire_id', $locked->id)->where('ulid', $parentUlid)->first();
                if ($parent === null || $parent->parent_id !== null || $parent->question_key !== $questionKey) {
                    throw QuestionnaireRefused::notFound();
                }
                if (BrandQuestionnaireComment::query()->where('parent_id', $parent->id)->count() >= self::REPLIES_PER_THREAD) {
                    throw new QuestionnaireRefused(422, QuestionnaireRefused::COMMENT_LIMIT, 'This thread is full.');
                }
            } elseif (BrandQuestionnaireComment::query()->where('questionnaire_id', $locked->id)->where('question_key', $questionKey)->whereNull('parent_id')->count() >= self::THREADS_PER_QUESTION) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::COMMENT_LIMIT, 'This question has too many threads.');
            }

            $row = BrandQuestionnaireComment::query()->create([
                'agency_id' => $locked->agency_id,
                'brand_id' => $locked->brand_id,
                'questionnaire_id' => $locked->id,
                'question_key' => $questionKey,
                'parent_id' => $parent?->id,
                'author_kind' => $actor->isClient() ? 'client' : 'agency',
                'client_person_id' => $actor->isClient() ? $actor->personId : null,
                'author_user_id' => $actor->isClient() ? null : $actor->user?->id,
                'body' => $text,
                'request_id' => $requestId,
            ]);
            if ($parent !== null && $parent->resolved_at !== null && $actor->isClient()) {
                $this->clearResolved($parent);
            }
            $this->audit(AuditAction::QuestionnaireCommentPosted, $locked, $row, $actor, $parent?->ulid);
            if ($actor->isClient()) {
                $person = ClientPerson::query()->whereKey($actor->personId)->value('ulid');
                DB::afterCommit(fn () => $this->notifier->commented($locked, is_string($person) ? $person : null, $questionKey));
            }

            return $row;
        });
    }

    public function edit(BrandQuestionnaire $q, string $commentUlid, string $body, ClientActor $actor): BrandQuestionnaireComment
    {
        $text = CommentText::clean($body);
        if (! CommentText::valid($text)) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::ANSWER_INVALID, 'The comment must be 1 to '.CommentText::MAX.' characters.');
        }

        return DB::transaction(function () use ($q, $commentUlid, $text, $actor): BrandQuestionnaireComment {
            $locked = $this->lock($q);
            $c = $this->find($locked, $commentUlid);
            if (! $this->isAuthor($c, $actor) || $c->deleted_at !== null || $c->text_removed_at !== null
                || BrandQuestionnaireComment::query()->where('parent_id', $c->id)->exists()) {
                throw QuestionnaireRefused::notFound();
            }
            $c->forceFill(['body' => $text, 'edited_at' => now()])->save();
            $this->audit(AuditAction::QuestionnaireCommentEdited, $locked, $c, $actor);

            return $c;
        });
    }

    public function delete(BrandQuestionnaire $q, string $commentUlid, ClientActor $actor): void
    {
        DB::transaction(function () use ($q, $commentUlid, $actor): void {
            $locked = $this->lock($q);
            $c = $this->find($locked, $commentUlid);
            if (! $this->isAuthor($c, $actor)) {
                throw QuestionnaireRefused::notFound();
            }
            $this->audit(AuditAction::QuestionnaireCommentDeleted, $locked, $c, $actor);
            if (BrandQuestionnaireComment::query()->where('parent_id', $c->id)->exists()) {
                $c->forceFill(['body' => null, 'deleted_at' => now()])->save();

                return;
            }
            $c->delete();
        });
    }

    public function resolve(BrandQuestionnaire $q, string $commentUlid, ClientActor $actor): BrandQuestionnaireComment
    {
        return DB::transaction(function () use ($q, $commentUlid, $actor): BrandQuestionnaireComment {
            $locked = $this->lock($q);
            $root = $this->root($this->find($locked, $commentUlid));
            if ($actor->isClient() && ! $this->isAuthor($root, $actor)) {
                throw QuestionnaireRefused::notFound();
            }
            if ($root->resolved_at === null) {
                $root->forceFill([
                    'resolved_at' => now(),
                    'resolved_by_kind' => $actor->isClient() ? 'client' : 'agency',
                    'resolved_by_person_id' => $actor->isClient() ? $actor->personId : null,
                    'resolved_by_user_id' => $actor->isClient() ? null : $actor->user?->id,
                ])->save();
                $this->audit(AuditAction::QuestionnaireCommentResolved, $locked, $root, $actor);
            }

            return $root;
        });
    }

    public function reopen(BrandQuestionnaire $q, string $commentUlid, ClientActor $actor): BrandQuestionnaireComment
    {
        return DB::transaction(function () use ($q, $commentUlid, $actor): BrandQuestionnaireComment {
            $locked = $this->lock($q);
            $root = $this->root($this->find($locked, $commentUlid));
            if ($actor->isClient() && ! $this->isAuthor($root, $actor)) {
                throw QuestionnaireRefused::notFound();
            }
            if ($root->resolved_at !== null) {
                $this->clearResolved($root);
                $this->audit(AuditAction::QuestionnaireCommentReopened, $locked, $root, $actor);
            }

            return $root;
        });
    }

    /** An admin blanks the text of one comment ("removed by the agency"); the row and the thread stay. */
    public function removeText(BrandQuestionnaire $q, string $commentUlid, ClientActor $actor): BrandQuestionnaireComment
    {
        if ($actor->isClient() || $actor->user === null || CurrentAgencyRole::for($actor->user) !== AgencyRole::AgencyAdmin) {
            throw QuestionnaireRefused::notFound();
        }

        return DB::transaction(function () use ($q, $commentUlid, $actor): BrandQuestionnaireComment {
            $locked = $this->lock($q);
            $c = $this->find($locked, $commentUlid);
            $c->forceFill(['body' => null, 'text_removed_at' => now(), 'text_removed_by_user_id' => $actor->user->id])->save();
            $this->audit(AuditAction::QuestionnaireCommentTextRemoved, $locked, $c, $actor);

            return $c;
        });
    }

    private function lock(BrandQuestionnaire $q): BrandQuestionnaire
    {
        return BrandQuestionnaire::query()->whereKey($q->id)->lockForUpdate()->firstOrFail();
    }

    private function find(BrandQuestionnaire $q, string $ulid): BrandQuestionnaireComment
    {
        return BrandQuestionnaireComment::query()->where('questionnaire_id', $q->id)->where('ulid', $ulid)->first() ?? throw QuestionnaireRefused::notFound();
    }

    private function root(BrandQuestionnaireComment $c): BrandQuestionnaireComment
    {
        return $c->parent_id === null ? $c : BrandQuestionnaireComment::query()->findOrFail($c->parent_id);
    }

    private function isAuthor(BrandQuestionnaireComment $c, ClientActor $actor): bool
    {
        return $actor->isClient()
            ? $c->author_kind === 'client' && $c->client_person_id !== null && $c->client_person_id === $actor->personId
            : $c->author_kind === 'agency' && $c->author_user_id !== null && $c->author_user_id === $actor->user?->id;
    }

    private function clearResolved(BrandQuestionnaireComment $root): void
    {
        $root->forceFill(['resolved_at' => null, 'resolved_by_kind' => null, 'resolved_by_person_id' => null, 'resolved_by_user_id' => null])->save();
    }

    private function audit(AuditAction $action, BrandQuestionnaire $q, BrandQuestionnaireComment $c, ClientActor $actor, ?string $parentUlid = null): void
    {
        [$who, $type] = $actor->auditActor();
        Audit::log(
            action: $action,
            actor: $who,
            actorType: $type,
            subject: $c,
            agencyId: $q->agency_id,
            metadata: ['questionnaire' => $q->ulid, 'comment' => $c->ulid, 'question' => $c->question_key, 'parent' => $parentUlid],
        );
    }
}
