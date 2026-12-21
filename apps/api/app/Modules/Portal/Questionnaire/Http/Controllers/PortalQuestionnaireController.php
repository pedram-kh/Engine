<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Http\RespondsToQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireComment;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireComments;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireFiles;
use App\Modules\Portal\Questionnaire\Services\QuestionnairePresenter;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireReplies;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Strategy\Services\ClientActor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The brand's people and their onboarding questionnaire (PL-6X.1). The person is ALWAYS the signed-in one (never read from a body); the
 * brand is theirs; the questionnaire is looked up through that brand. With the flag off, before "Send questionnaire", and for anything
 * that is not theirs, the answer is the portal's one fixed 404 BEFORE the body is looked at. Every write is POST behind a named rate limit.
 */
final class PortalQuestionnaireController
{
    use RespondsToQuestionnaire;

    public function __construct(
        private readonly QuestionnaireService $questionnaires,
        private readonly QuestionnaireFiles $files,
        private readonly QuestionnaireComments $comments,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) {
            return PortalResponse::data(['data' => $this->state($person, $q)]);
        });
    }

    public function answer(Request $request, string $question): JsonResponse
    {
        if (QuestionnaireDefinition::find($question) === null) {
            return PortalResponse::notFound();
        }

        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) use ($request, $question) {
            $v = $this->validate($request, ['revision' => ['required', 'integer', 'min:0', 'max:1000000'], 'value' => ['present']]);
            if ($v instanceof JsonResponse) {
                return $v;
            }
            $row = $this->questionnaires->answer($person, $question, $v['value'], (int) $v['revision']);
            $state = $this->state($person, $q->refresh());
            $one = null;
            foreach ($state['questions'] as $item) {
                if (($item['key'] ?? null) === $question) {
                    $one = $item;
                    break;
                }
            }

            return PortalResponse::data(['data' => ['question' => $one, 'progress' => $state['progress'], 'state' => $state['state']]]);
        });
    }

    public function submit(Request $request): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) {
            $q = $this->questionnaires->submit($person);

            return PortalResponse::data(['data' => $this->state($person, $q->refresh())]);
        });
    }

    // Files ---------------------------------------------------------------------------------------------------------------------------------

    public function startFile(Request $request, string $question): JsonResponse
    {
        if (QuestionnaireDefinition::find($question) === null) {
            return PortalResponse::notFound();
        }

        return $this->run($request, function (ClientPerson $person) use ($request, $question) {
            $v = $this->validate($request, ['name' => ['required', 'string', 'min:1', 'max:1000'], 'bytes' => ['required', 'integer', 'min:0'], 'mime' => ['sometimes', 'nullable', 'string', 'max:200']]);
            if ($v instanceof JsonResponse) {
                return $v;
            }

            return PortalResponse::data(['data' => $this->files->start($person, $question, (string) $v['name'], (int) $v['bytes'], $v['mime'] ?? null)]);
        });
    }

    public function signParts(Request $request, string $upload): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) use ($request, $upload) {
            $v = $this->validate($request, ['parts' => ['required', 'array', 'min:1', 'max:10'], 'parts.*' => ['integer', 'min:1', 'max:10000']]);
            if ($v instanceof JsonResponse) {
                return $v;
            }

            return PortalResponse::data(['data' => $this->files->signParts($person, $upload, array_values(array_map('intval', $v['parts'])))]);
        });
    }

    public function resumeFile(Request $request, string $upload): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $person) => PortalResponse::data(['data' => $this->files->resume($person, $upload)]));
    }

    public function completeFile(Request $request, string $upload): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $person) => PortalResponse::data(['data' => $this->files->complete($person, $upload)]));
    }

    public function abortFile(Request $request, string $upload): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) use ($upload) {
            $this->files->abort($person, $upload);

            return PortalResponse::data(['data' => ['aborted' => true]]);
        });
    }

    public function removeFile(Request $request, string $file): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) use ($file) {
            $this->files->remove($person, $file);

            return PortalResponse::data(['data' => ['removed' => true]]);
        });
    }

    public function downloadFile(Request $request, string $file): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $person) => PortalResponse::data(['data' => ['url' => $this->files->download($person, $file), 'expires_in' => 300]]));
    }

    // Comments ------------------------------------------------------------------------------------------------------------------------------

    public function comments(Request $request): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) use ($request) {
            $key = $request->query('question');
            $key = is_string($key) && QuestionnaireDefinition::find($key) !== null ? $key : null;

            return PortalResponse::data(['data' => $this->presentComments($q, $this->comments->list($q, $key), $person)]);
        });
    }

    public function postComment(Request $request, string $question): JsonResponse
    {
        if (QuestionnaireDefinition::find($question) === null) {
            return PortalResponse::notFound();
        }

        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) use ($request, $question) {
            $v = $this->validate($request, ['body' => ['required', 'string', 'max:4000'], 'parent' => ['sometimes', 'nullable', 'string', 'size:26'], 'request_id' => ['required', 'uuid']]);
            if ($v instanceof JsonResponse) {
                return $v;
            }
            $row = $this->comments->post($q, $question, (string) $v['body'], ClientActor::client($person->id, $person), $v['parent'] ?? null, (string) $v['request_id']);

            return PortalResponse::data(['data' => $this->presentComments($q, collect([$row]), $person)[0]]);
        }, withLivePerson: true);
    }

    /** Staging walk C1: this person opened the comments of a question; `reply` is the newest agency reply they were shown. */
    public function repliesRead(Request $request, string $question): JsonResponse
    {
        if (QuestionnaireDefinition::find($question) === null) {
            return PortalResponse::notFound();
        }

        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) use ($request, $question) {
            $v = $this->validate($request, ['reply' => ['required', 'string', 'size:26']]);
            if ($v instanceof JsonResponse) {
                return $v;
            }
            QuestionnaireReplies::read($person, $q, $question, (string) $v['reply']);

            return PortalResponse::data(['data' => ['read' => true]]);
        });
    }

    public function editComment(Request $request, string $comment): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) use ($request, $comment) {
            $v = $this->validate($request, ['body' => ['required', 'string', 'max:4000']]);
            if ($v instanceof JsonResponse) {
                return $v;
            }
            $row = $this->comments->edit($q, $comment, (string) $v['body'], ClientActor::client($person->id, $person));

            return PortalResponse::data(['data' => $this->presentComments($q, collect([$row]), $person)[0]]);
        }, withLivePerson: true);
    }

    public function deleteComment(Request $request, string $comment): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) use ($comment) {
            $this->comments->delete($q, $comment, ClientActor::client($person->id, $person));

            return PortalResponse::data(['data' => ['deleted' => true]]);
        }, withLivePerson: true);
    }

    public function resolveComment(Request $request, string $comment): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) use ($comment) {
            $row = $this->comments->resolve($q, $comment, ClientActor::client($person->id, $person));

            return PortalResponse::data(['data' => $this->presentComments($q, collect([$row]), $person)[0]]);
        }, withLivePerson: true);
    }

    public function reopenComment(Request $request, string $comment): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person, BrandQuestionnaire $q) use ($comment) {
            $row = $this->comments->reopen($q, $comment, ClientActor::client($person->id, $person));

            return PortalResponse::data(['data' => $this->presentComments($q, collect([$row]), $person)[0]]);
        }, withLivePerson: true);
    }

    // ---------------------------------------------------------------------------------------------------------------------------------------

    /**
     * The first lines of every route: the flag, the person, the sent questionnaire of the person's own brand (each a fixed 404), then the work.
     *
     * @param  callable(ClientPerson, BrandQuestionnaire): JsonResponse  $do
     */
    private function run(Request $request, callable $do, bool $withLivePerson = false): JsonResponse
    {
        if (! ClientOnboardingEnabled::active()) {
            return PortalResponse::notFound();
        }
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            abort(401);
        }
        $q = $this->questionnaires->forBrand($person->brand_id);
        if ($q === null) {
            return PortalResponse::notFound();
        }
        try {
            if ($withLivePerson) {
                return DB::transaction(function () use ($person, $q, $do): JsonResponse {
                    $this->questionnaires->livePerson($person);

                    return $do($person, $q);
                });
            }

            return $do($person, $q);
        } catch (QuestionnaireRefused $e) {
            return $this->refused($request, $e, $person);
        }
    }

    /** @return array<string, mixed> */
    private function state(ClientPerson $person, BrandQuestionnaire $q): array
    {
        $brand = Brand::withTrashed()->findOrFail($person->brand_id);
        $agency = Agency::query()->findOrFail($person->agency_id);

        return QuestionnairePresenter::build($q, $brand, $agency, $person);
    }

    /**
     * @param  Collection<int, BrandQuestionnaireComment>  $rows
     * @return list<array<string, mixed>>
     */
    private function presentComments(BrandQuestionnaire $q, $rows, ClientPerson $person): array
    {
        $personIds = $rows->pluck('client_person_id')->filter()->unique()->all();
        $people = $personIds === [] ? collect() : ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $personIds)->get()->keyBy('id');
        $users = User::query()->whereIn('id', $rows->pluck('author_user_id')->filter()->unique()->all())->get(['id', 'name'])->keyBy('id');
        $parents = BrandQuestionnaireComment::query()->whereIn('id', $rows->pluck('parent_id')->filter()->unique()->all())->pluck('ulid', 'id');

        return array_values($rows->map(fn (BrandQuestionnaireComment $c): array => QuestionnairePresenter::comment($c, $people, $users, $person, null, $c->parent_id === null ? null : ($parents[$c->parent_id] ?? null)))->all());
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>|JsonResponse
     */
    private function validate(Request $request, array $rules): array|JsonResponse
    {
        $v = Validator::make($request->all(), $rules);
        if ($v->fails()) {
            return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => array_keys($v->errors()->messages())], headers: ['Cache-Control' => PortalResponse::NO_STORE]);
        }

        /** @var array<string, mixed> */
        return $v->validated();
    }
}
