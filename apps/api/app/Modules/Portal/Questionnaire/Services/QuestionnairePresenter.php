<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Models\BrandClientSetting;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireComment;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireFile;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use Illuminate\Support\Collection;

/**
 * PL-6X.1: the ONLY shapes the questionnaire leaves the API in. An allow-list: each field is named here.
 *
 * The portal gets the brand's own questionnaire; the agency page gets the same plus nothing the brand cannot see about itself, and the
 * answered-by name. Neither carries an internal id, an e-mail address of a client person, a storage key or a link. A person who was
 * deleted, erased, or (on the portal) had access removed is "a former client contact": `answered_by.former` is true and the name null.
 * The agency's Meta partner ID and design contact are shown to the brand's people on purpose and only when set; the booking link likewise.
 */
final class QuestionnairePresenter
{
    /**
     * @param  BrandQuestionnaire|null  $q  null before "Send questionnaire" (the agency page then shows the unsent state)
     * @return array<string, mixed>
     */
    public static function build(?BrandQuestionnaire $q, Brand $brand, Agency $agency, ?ClientPerson $viewer): array
    {
        $agencySide = $viewer === null;
        $settings = self::settings($brand, $agency, $agencySide);
        if ($q === null) {
            return ['state' => 'unsent', 'definition_version' => QuestionnaireDefinition::VERSION, 'questions' => [], 'progress' => QuestionnaireProgress::compute([], []), 'sent_at' => null, 'submitted_at' => null, 'changed_after_submit_at' => null] + $settings;
        }

        $answers = BrandQuestionnaireAnswer::query()->where('questionnaire_id', $q->id)->get()->keyBy('question_key');
        $links = BrandQuestionnaireFile::query()->where('questionnaire_id', $q->id)->orderBy('id')->get();
        $files = BrandFile::query()->whereIn('id', $links->pluck('brand_file_id'))->get()->keyBy('id');
        $threads = BrandQuestionnaireComment::query()->where('questionnaire_id', $q->id)->whereNull('parent_id')->whereNull('resolved_at')->selectRaw('question_key, count(*) as n')->groupBy('question_key')->pluck('n', 'question_key');

        $personIds = array_values(array_unique(array_filter([
            ...$answers->pluck('answered_by_client_person_id')->all(),
            ...$links->pluck('added_by_client_person_id')->all(),
            $q->submitted_by_client_person_id,
        ])));
        $people = $personIds === [] ? collect() : ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $personIds)->get()->keyBy('id');

        $values = [];
        $fileCounts = [];
        $out = [];
        foreach (QuestionnaireDefinition::questions() as $question) {
            $answer = $answers->get($question->key);
            $mine = $links->where('question_key', $question->key)->filter(static fn ($l) => ($f = $files->get($l->brand_file_id)) !== null && $f->deleted_at === null);
            $values[$question->key] = $answer?->value;
            $fileCounts[$question->key] = $mine->count();
            $out[] = [
                'key' => $question->key,
                'section' => $question->section,
                'kind' => $question->kind,
                'required' => $question->required,
                'answered' => QuestionnaireProgress::isAnswered($question->kind, $question->takesFiles(), $answer?->value, $mine->count()),
                'value' => $answer?->value,
                'revision' => $answer === null ? 0 : (int) $answer->revision,
                'answered_by' => $answer?->answered_at === null ? null : self::who($answer->answered_by_client_person_id, $people, $viewer, $agencySide),
                'answered_at' => $answer?->answered_at?->toIso8601String(),
                'files' => $mine->map(static fn ($l): array => QuestionnaireFiles::present($files->get($l->brand_file_id) ?? throw new \LogicException('filtered above'), $question->key) + ['added_by' => self::who($l->added_by_client_person_id, $people, $viewer, $agencySide)])->values()->all(),
                'open_threads' => (int) ($threads[$question->key] ?? 0),
            ];
        }

        return [
            'state' => $q->submitted_at === null ? 'open' : 'submitted',
            'definition_version' => (int) $q->definition_version,
            'sent_at' => $q->sent_at->toIso8601String(),
            'submitted_at' => $q->submitted_at?->toIso8601String(),
            'submitted_by' => $q->submitted_at === null ? null : self::who($q->submitted_by_client_person_id, $people, $viewer, $agencySide),
            'changed_after_submit_at' => $q->changed_after_submit_at?->toIso8601String(),
            'progress' => QuestionnaireProgress::compute($values, $fileCounts),
            'questions' => $out,
        ] + $settings;
    }

    /**
     * The other person's answer in a 409: value, revision and who. The same allow-list as one question.
     *
     * @return array<string, mixed>
     */
    public static function conflict(?BrandQuestionnaireAnswer $theirs, ClientPerson $viewer): array
    {
        if ($theirs === null) {
            return ['value' => null, 'revision' => 0, 'answered_by' => null, 'answered_at' => null];
        }
        $people = $theirs->answered_by_client_person_id === null ? collect() : ClientPerson::query()->withoutGlobalScopes()->whereKey($theirs->answered_by_client_person_id)->get()->keyBy('id');

        return [
            'value' => $theirs->value,
            'revision' => (int) $theirs->revision,
            'answered_by' => self::who($theirs->answered_by_client_person_id, $people, $viewer, false),
            'answered_at' => $theirs->answered_at?->toIso8601String(),
        ];
    }

    /**
     * One comment: text (null when removed or deleted), who, and its state. A client sees names of the brand's people; the agency sees both.
     *
     * @param  Collection<int, ClientPerson>  $people
     * @param  Collection<int, User>  $users
     * @return array<string, mixed>
     */
    public static function comment(BrandQuestionnaireComment $c, $people, $users, ?ClientPerson $viewer, ?int $agencyUserId, ?string $parentUlid = null): array
    {
        $agencySide = $viewer === null;
        $isMine = $agencySide
            ? $c->author_kind === 'agency' && $c->author_user_id !== null && $c->author_user_id === $agencyUserId
            : $c->author_kind === 'client' && $c->client_person_id !== null && $c->client_person_id === $viewer->id;

        return [
            'id' => $c->ulid,
            'question' => $c->question_key,
            'parent' => $parentUlid,
            'author' => $c->author_kind === 'agency'
                ? ['kind' => 'agency', 'name' => $c->author_user_id === null ? null : $users->get($c->author_user_id)?->name, 'mine' => $isMine, 'former' => false]
                : ['kind' => 'client'] + self::who($c->client_person_id, $people, $viewer, $agencySide),
            'body' => $c->deleted_at !== null || $c->text_removed_at !== null ? null : $c->body,
            'state' => $c->deleted_at !== null ? 'deleted' : ($c->text_removed_at !== null ? 'text_removed' : 'shown'),
            'edited_at' => $c->edited_at?->toIso8601String(),
            'resolved_at' => $c->resolved_at?->toIso8601String(),
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, ClientPerson>  $people
     * @return array{name: string|null, mine: bool, former: bool}
     */
    public static function who(?int $personId, $people, ?ClientPerson $viewer, bool $agencySide): array
    {
        $p = $personId === null ? null : $people->get($personId);
        $gone = $p === null || $p->erased_at !== null || (! $agencySide && $p->status === ClientPerson::STATUS_REMOVED);
        if ($gone) {
            return ['name' => null, 'mine' => false, 'former' => true];
        }

        return ['name' => $p->name, 'mine' => $viewer !== null && $viewer->id === $p->id, 'former' => false];
    }

    /**
     * What the agency set for the brand's people: the Meta partner ID and design contact and the booking link: each is null while not set (the page hides the block or hint then).
     *
     * @return array<string, mixed>
     */
    private static function settings(Brand $brand, Agency $agency, bool $agencySide = false): array
    {
        $s = is_array($agency->settings) ? $agency->settings : [];
        $agencyPartner = self::text($s['meta_partner_id'] ?? null);
        $agencyDesign = self::text($s['design_contact_email'] ?? null);
        $row = BrandClientSetting::query()->where('brand_id', $brand->id)->first(['booking_url', 'meta_partner_id', 'design_contact_email']);
        $ownPartner = self::text($row?->meta_partner_id);
        $ownDesign = self::text($row?->design_contact_email);

        // PL-6X.1 ruling A8: the brand's own value wins, an empty one falls back to the agency's, both empty is null (the page hides the block or the hint).
        $out = [
            'meta_partner_id' => $ownPartner ?? $agencyPartner,
            'design_contact_email' => $ownDesign ?? $agencyDesign,
            'booking_url' => self::text($row?->booking_url),
        ];
        if ($agencySide) {
            // The agency's own page also needs to know which part is the brand's and which is the agency's default.
            $out['brand_meta_partner_id'] = $ownPartner;
            $out['brand_design_contact_email'] = $ownDesign;
            $out['agency_meta_partner_id'] = $agencyPartner;
            $out['agency_design_contact_email'] = $agencyDesign;
        }

        return $out;
    }

    private static function text(mixed $v): ?string
    {
        return is_string($v) && $v !== '' ? $v : null;
    }
}
