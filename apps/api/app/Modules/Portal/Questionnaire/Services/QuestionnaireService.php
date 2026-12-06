<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Listeners\SendQuestionnaireInvitations;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\AnswerValue;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireFile;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The brand's onboarding questionnaire (PL-6X.1): send it, answer a question, submit it.
 *
 * Every write runs in one transaction. A client write first re-reads the person under a shared lock (a person removed a moment ago
 * loses the write at once; "remove access" takes the same row for update). An answer is compare-and-set per question: the caller says
 * which revision it saw; a stale write is refused with the other person's value (ruling 8). Audit payloads are literal keys with ids and
 * codes only, never an answer. No autosave writes an audit row.
 */
final class QuestionnaireService
{
    public function __construct(
        private readonly QuestionnaireNotifier $notifier,
        private readonly BrandPortalAddress $addresses,
    ) {}

    /** The sent questionnaire of a brand (null before "Send questionnaire"). Tenant-scoped like every agency table. */
    /**
     * PL-6X.2 Home: the questionnaire in four numbers and the kick-off link, for the brand of the signed-in person. Built by the presenter's allow-list.
     *
     * @return array{state: string, answered: int, total: int, submitted_at: string|null, booking_url: string|null}
     */
    public function homeSummary(ClientPerson $person): array
    {
        $brand = Brand::withTrashed()->findOrFail($person->brand_id);
        $agency = Agency::query()->findOrFail($person->agency_id);
        $q = QuestionnairePresenter::build($this->forBrand($person->brand_id), $brand, $agency, $person);
        $url = $q['booking_url'] ?? null;

        return [
            'state' => (string) $q['state'],
            'answered' => (int) $q['progress']['answered'],
            'total' => (int) $q['progress']['total'],
            'submitted_at' => $q['submitted_at'],
            'booking_url' => is_string($url) ? $url : null,
        ];
    }

    public function forBrand(int $brandId): ?BrandQuestionnaire
    {
        return BrandQuestionnaire::query()->where('brand_id', $brandId)->whereNotNull('sent_at')->first();
    }

    /**
     * "Send questionnaire" (ruling 5): ONE portal mail to the brand's listed people (invited or active). Allowed again; rate-limited like
     * invitations (the same per-brand and per-agency counters, one hit per mail).
     *
     * @return array{questionnaire: BrandQuestionnaire, resent: bool, recipients: int}
     */
    public function send(Agency $agency, Brand $brand, User $actor): array
    {
        if ($brand->trashed()) {
            throw new QuestionnaireRefused(422, 'brand_archived', 'This brand is archived.');
        }
        $people = ClientPerson::query()->where('brand_id', $brand->id)->where('status', '!=', ClientPerson::STATUS_REMOVED)->whereNull('erased_at')->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $people = array_values($people);
        if ($people === []) {
            throw new QuestionnaireRefused(422, QuestionnaireRefused::NO_CLIENT_PERSON, 'Add a client person first.');
        }
        $brandKey = 'portal:invite:brand:'.$brand->id;
        $agencyKey = 'portal:invite:agency:'.$agency->id;
        if (RateLimiter::tooManyAttempts($brandKey, 30 - count($people) + 1) || RateLimiter::tooManyAttempts($agencyKey, 300 - count($people) + 1)) {
            throw new QuestionnaireRefused(429, QuestionnaireRefused::TOO_MANY_INVITATIONS, 'Too many invitations just now. Try again later.');
        }
        foreach ($people as $_) {
            RateLimiter::hit($brandKey, 3600);
            RateLimiter::hit($agencyKey, 86400);
        }

        return DB::transaction(function () use ($agency, $brand, $actor, $people): array {
            Brand::withTrashed()->whereKey($brand->id)->lockForUpdate()->first();
            $this->addresses->ensure($brand);
            $q = BrandQuestionnaire::query()->where('brand_id', $brand->id)->lockForUpdate()->first();
            $resent = $q !== null && $q->sent_at !== null;
            if ($q === null) {
                $q = BrandQuestionnaire::query()->create([
                    'agency_id' => $agency->id,
                    'brand_id' => $brand->id,
                    'definition_version' => QuestionnaireDefinition::VERSION,
                    'sent_at' => now(),
                    'sent_by_user_id' => $actor->id,
                    'last_invited_at' => now(),
                ]);
            } else {
                $q->forceFill(['sent_at' => $q->sent_at ?? now(), 'sent_by_user_id' => $q->sent_by_user_id ?? $actor->id, 'last_invited_at' => now()])->save();
            }
            Audit::log(
                action: AuditAction::QuestionnaireSent,
                actor: $actor,
                subject: $q,
                agencyId: $agency->id,
                metadata: ['questionnaire' => $q->ulid, 'brand' => $brand->ulid, 'recipients' => count($people), 'resent' => $resent],
            );
            $id = $q->id;
            DB::afterCommit(static fn () => app(SendQuestionnaireInvitations::class)->handle($id, $people));

            return ['questionnaire' => $q, 'resent' => $resent, 'recipients' => count($people)];
        });
    }

    /**
     * One answer, compare-and-set. `$baseRevision` is the revision the page saw (0 when it saw no answer). Returns the stored row.
     * A value equal to what is stored is a no-op (a retry after a lost response, or two people typing the same thing).
     *
     * @throws QuestionnaireRefused 404 (no such question, not sent, person gone), 409 answer_changed, 422 for a value the question refuses
     */
    public function answer(ClientPerson $person, string $key, mixed $raw, int $baseRevision): BrandQuestionnaireAnswer
    {
        $question = QuestionnaireDefinition::find($key) ?? throw QuestionnaireRefused::notFound();
        $value = AnswerValue::normalise($question, $raw);

        return DB::transaction(function () use ($person, $key, $value, $baseRevision): BrandQuestionnaireAnswer {
            $this->livePerson($person);
            $q = BrandQuestionnaire::query()->where('brand_id', $person->brand_id)->whereNotNull('sent_at')->lockForUpdate()->first() ?? throw QuestionnaireRefused::notFound();

            $row = BrandQuestionnaireAnswer::query()->where('questionnaire_id', $q->id)->where('question_key', $key)->lockForUpdate()->first();
            if ($row === null) {
                if ($baseRevision !== 0) {
                    throw $this->conflict(null);
                }
                if ($value === null) {
                    return (new BrandQuestionnaireAnswer)->forceFill(['questionnaire_id' => $q->id, 'question_key' => $key, 'value' => null, 'revision' => 0]);
                }
                try {
                    $row = BrandQuestionnaireAnswer::query()->create([
                        'agency_id' => $q->agency_id,
                        'questionnaire_id' => $q->id,
                        'question_key' => $key,
                        'value' => $value,
                        'revision' => 1,
                        'answered_by_client_person_id' => $person->id,
                        'answered_at' => now(),
                    ]);
                } catch (QueryException) {
                    throw $this->conflict(BrandQuestionnaireAnswer::query()->where('questionnaire_id', $q->id)->where('question_key', $key)->first());
                }
            } else {
                if (($row->value ?? null) === $value) {
                    return $row;
                }
                if ((int) $row->revision !== $baseRevision) {
                    throw $this->conflict($row);
                }
                $row->forceFill(['value' => $value, 'revision' => (int) $row->revision + 1, 'answered_by_client_person_id' => $person->id, 'answered_at' => now()])->save();
            }
            $this->afterSubmitChange($q, $person);

            return $row;
        });
    }

    /**
     * Submit. It is allowed with required answers still missing (the brief: "it can be submitted with answers missing"; the page names the gaps
     * and asks first). Submitting twice is a no-op. After this the brand's people can still
     * change answers; each change is told to the agency in batches ({@see self::afterSubmitChange()}).
     *
     * @throws QuestionnaireRefused
     */
    public function submit(ClientPerson $person): BrandQuestionnaire
    {
        return DB::transaction(function () use ($person): BrandQuestionnaire {
            $this->livePerson($person);
            $q = BrandQuestionnaire::query()->where('brand_id', $person->brand_id)->whereNotNull('sent_at')->lockForUpdate()->first() ?? throw QuestionnaireRefused::notFound();
            if ($q->submitted_at !== null) {
                return $q;
            }
            $q->forceFill(['submitted_at' => now(), 'submitted_by_client_person_id' => $person->id])->save();
            Audit::log(
                action: AuditAction::QuestionnaireSubmitted,
                actor: $person,
                actorType: 'client_person',
                subject: $q,
                agencyId: $q->agency_id,
                metadata: ['questionnaire' => $q->ulid, 'person' => $person->ulid],
            );
            $personUlid = $person->ulid;
            DB::afterCommit(fn () => $this->notifier->submitted($q, $personUlid));

            return $q;
        });
    }

    /** @return array<string, mixed> */
    public function progress(BrandQuestionnaire $q): array
    {
        [$values, $files] = $this->loadState($q->id);

        return QuestionnaireProgress::compute($values, $files);
    }

    /**
     * @return array{0: array<string, array<string, mixed>|list<array<string, mixed>>|null>, 1: array<string, int>}
     */
    public function loadState(int $questionnaireId): array
    {
        $values = [];
        foreach (BrandQuestionnaireAnswer::query()->where('questionnaire_id', $questionnaireId)->get(['question_key', 'value']) as $a) {
            $values[$a->question_key] = $a->value;
        }
        $files = [];
        $rows = BrandQuestionnaireFile::query()->where('questionnaire_id', $questionnaireId)
            ->join('brand_files', 'brand_files.id', '=', 'brand_questionnaire_files.brand_file_id')->whereNull('brand_files.deleted_at')
            ->selectRaw('brand_questionnaire_files.question_key as question_key, count(*) as n')->groupBy('brand_questionnaire_files.question_key')->get();
        foreach ($rows as $r) {
            $files[(string) $r->getAttribute('question_key')] = (int) $r->getAttribute('n');
        }

        return [$values, $files];
    }

    /**
     * The person must still be a live person of the brand when a write lands. A shared row lock: "remove access" and "delete person" take the
     * same row for update, so a write is either before the removal (and kept) or after it (and refused).
     */
    public function livePerson(ClientPerson $person): ClientPerson
    {
        $fresh = ClientPerson::query()->withoutGlobalScopes()->whereKey($person->id)->sharedLock()->first();
        if ($fresh === null || $fresh->status === ClientPerson::STATUS_REMOVED || $fresh->erased_at !== null || $fresh->brand_id !== $person->brand_id) {
            throw QuestionnaireRefused::notFound();
        }

        return $fresh;
    }

    /**
     * A change after the questionnaire was submitted: mark it, and tell the agency once per batch (a change more than the notifier's window
     * after the previous change starts a new batch). The audit row is written once per batch, with ids only.
     */
    public function afterSubmitChange(BrandQuestionnaire $q, ClientPerson $person): void
    {
        if ($q->submitted_at === null) {
            return;
        }
        $previous = $q->changed_after_submit_at;
        $q->forceFill(['changed_after_submit_at' => now()])->save();
        if ($previous !== null && $previous->greaterThan(now()->subMinutes(QuestionnaireNotifier::WINDOW_MINUTES))) {
            return;
        }
        Audit::log(
            action: AuditAction::QuestionnaireChangedAfterSubmit,
            actor: $person,
            actorType: 'client_person',
            subject: $q,
            agencyId: $q->agency_id,
            metadata: ['questionnaire' => $q->ulid, 'person' => $person->ulid],
        );
        $ulid = $person->ulid;
        DB::afterCommit(fn () => $this->notifier->changedAfterSubmit($q, $ulid));
    }

    /**
     * The 409: carries the other person's stored row (the controller turns it into the allow-listed body: value, revision and who wrote it
     * as a name, never an internal id).
     */
    private function conflict(?BrandQuestionnaireAnswer $theirs): QuestionnaireRefused
    {
        return new QuestionnaireRefused(409, QuestionnaireRefused::ANSWER_CHANGED, 'This answer was changed by someone else.', ['theirs' => $theirs]);
    }
}
