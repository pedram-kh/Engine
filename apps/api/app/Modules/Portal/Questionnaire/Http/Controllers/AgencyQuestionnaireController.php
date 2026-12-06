<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Http\RespondsToQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireComment;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Questionnaire\Services\BrandClientSettings;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireComments;
use App\Modules\Portal\Questionnaire\Services\QuestionnairePresenter;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Portal\Questionnaire\Services\UspFromQuestionnaire;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * The agency side of the onboarding questionnaire of one brand (PL-6X.1). In every action: the flag (404), the brand's ownership (404, never
 * 403), then the role (403). Reading the answers and the comments: any agency role. Sending the questionnaire and the booking link: admin and
 * manager (the right of client access). Commenting: the PL-5 comment rights. "Use as starting USPs": the right to add a USP.
 */
final class AgencyQuestionnaireController
{
    use RespondsToQuestionnaire;

    public function __construct(
        private readonly QuestionnaireService $questionnaires,
        private readonly QuestionnaireComments $comments,
        private readonly BrandClientSettings $settings,
        private readonly UspFromQuestionnaire $usps,
    ) {}

    public function show(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'viewAny', ClientPerson::class, function () use ($agency, $brand) {
            $q = $this->questionnaires->forBrand($brand->id);

            return response()->json(['data' => QuestionnairePresenter::build($q, $brand, $agency, null)]);
        });
    }

    public function send(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'manage', ClientPerson::class, function () use ($request, $agency, $brand) {
            $out = $this->questionnaires->send($agency, $brand, $this->actor($request));

            return response()->json(['data' => ['resent' => $out['resent'], 'recipients' => $out['recipients']] + QuestionnairePresenter::build($out['questionnaire'], $brand, $agency, null)]);
        });
    }

    public function bookingLink(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'manage', ClientPerson::class, function () use ($request, $brand) {
            $v = Validator::make($request->all(), ['booking_url' => ['present', 'nullable', 'string', 'max:2048']]);
            if ($v->fails()) {
                return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => array_keys($v->errors()->messages())]);
            }
            $url = $this->settings->setBookingUrl($brand, $this->actor($request), $v->validated()['booking_url']);

            return response()->json(['data' => ['booking_url' => $url]]);
        });
    }

    /** A8: this brand's own Meta partner ID and design contact e-mail (the agency's values are the default behind them). */
    public function contacts(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'manage', ClientPerson::class, function () use ($request, $brand) {
            $v = Validator::make($request->all(), [
                'meta_partner_id' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{5,24}$/'],
                'design_contact_email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:320'],
            ]);
            if ($v->fails()) {
                return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => array_keys($v->errors()->messages())]);
            }

            return response()->json(['data' => $this->settings->setContacts($brand, $this->actor($request), $v->validated())]);
        });
    }

    /** "Use as starting USPs": appends the questionnaire's USP rows to a wave, up to the cap, never replacing a card. */
    public function useUsps(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'create', WaveUsp::class, function () use ($request, $agency, $brand, $wave) {
            $model = Wave::query()->where('ulid', $wave)->where('agency_id', $agency->id)->where('brand_id', $brand->id)->firstOrFail();
            $q = $this->questionnaires->forBrand($brand->id) ?? throw QuestionnaireRefused::notFound();
            try {
                return response()->json(['data' => $this->usps->apply($brand, $model, $this->actor($request), $q)]);
            } catch (StrategyRuleViolation $e) {
                return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
            }
        });
    }

    // Comments ------------------------------------------------------------------------------------------------------------------------------

    public function comments(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'view', WaveClientComment::class, function () use ($request, $brand) {
            $q = $this->questionnaires->forBrand($brand->id) ?? throw QuestionnaireRefused::notFound();
            $key = $request->query('question');
            $key = is_string($key) && QuestionnaireDefinition::find($key) !== null ? $key : null;

            return response()->json(['data' => $this->present($this->comments->list($q, $key), $request)]);
        });
    }

    public function postComment(Request $request, Agency $agency, Brand $brand, string $question): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'create', WaveClientComment::class, function () use ($request, $brand, $question) {
            $v = Validator::make($request->all(), ['body' => ['required', 'string', 'max:4000'], 'parent' => ['sometimes', 'nullable', 'string', 'size:26'], 'request_id' => ['required', 'uuid']]);
            if ($v->fails()) {
                return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => array_keys($v->errors()->messages())]);
            }
            $d = $v->validated();
            $q = $this->questionnaires->forBrand($brand->id) ?? throw QuestionnaireRefused::notFound();
            $row = $this->comments->post($q, $question, (string) $d['body'], ClientActor::agency($this->actor($request)), $d['parent'] ?? null, (string) $d['request_id']);

            return response()->json(['data' => $this->present(collect([$row]), $request)[0]], 201);
        });
    }

    public function editComment(Request $request, Agency $agency, Brand $brand, string $comment): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'update', WaveClientComment::class, function () use ($request, $brand, $comment) {
            $v = Validator::make($request->all(), ['body' => ['required', 'string', 'max:4000']]);
            if ($v->fails()) {
                return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => array_keys($v->errors()->messages())]);
            }
            $q = $this->questionnaires->forBrand($brand->id) ?? throw QuestionnaireRefused::notFound();

            return response()->json(['data' => $this->present(collect([$this->comments->edit($q, $comment, (string) $v->validated()['body'], ClientActor::agency($this->actor($request)))]), $request)[0]]);
        });
    }

    public function deleteComment(Request $request, Agency $agency, Brand $brand, string $comment): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'delete', WaveClientComment::class, function () use ($request, $brand, $comment) {
            $q = $this->questionnaires->forBrand($brand->id) ?? throw QuestionnaireRefused::notFound();
            $this->comments->delete($q, $comment, ClientActor::agency($this->actor($request)));

            return response()->json(null, 204);
        });
    }

    public function resolveComment(Request $request, Agency $agency, Brand $brand, string $comment): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'update', WaveClientComment::class, function () use ($request, $brand, $comment) {
            $q = $this->questionnaires->forBrand($brand->id) ?? throw QuestionnaireRefused::notFound();

            return response()->json(['data' => $this->present(collect([$this->comments->resolve($q, $comment, ClientActor::agency($this->actor($request)))]), $request)[0]]);
        });
    }

    public function reopenComment(Request $request, Agency $agency, Brand $brand, string $comment): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'update', WaveClientComment::class, function () use ($request, $brand, $comment) {
            $q = $this->questionnaires->forBrand($brand->id) ?? throw QuestionnaireRefused::notFound();

            return response()->json(['data' => $this->present(collect([$this->comments->reopen($q, $comment, ClientActor::agency($this->actor($request)))]), $request)[0]]);
        });
    }

    public function removeCommentText(Request $request, Agency $agency, Brand $brand, string $comment): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'removeCommentText', WaveClientComment::class, function () use ($request, $brand, $comment) {
            $q = $this->questionnaires->forBrand($brand->id) ?? throw QuestionnaireRefused::notFound();

            return response()->json(['data' => $this->present(collect([$this->comments->removeText($q, $comment, ClientActor::agency($this->actor($request)))]), $request)[0]]);
        });
    }

    // ---------------------------------------------------------------------------------------------------------------------------------------

    /** @param callable(): JsonResponse $do */
    private function guard(Request $request, Agency $agency, Brand $brand, string $ability, string $on, callable $do): JsonResponse
    {
        if (! ClientOnboardingEnabled::active()) {
            return ErrorResponse::single($request, 404, 'not_found', 'Not found.');
        }
        if ($brand->agency_id !== $agency->id) {
            abort(404);
        }
        Gate::authorize($ability, $on);
        try {
            return $do();
        } catch (QuestionnaireRefused $e) {
            return $this->refused($request, $e);
        }
    }

    /**
     * @param  Collection<int, BrandQuestionnaireComment>  $rows
     * @return list<array<string, mixed>>
     */
    private function present($rows, Request $request): array
    {
        $personIds = $rows->pluck('client_person_id')->filter()->unique()->all();
        $people = $personIds === [] ? collect() : ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $personIds)->get()->keyBy('id');
        $users = User::query()->whereIn('id', $rows->pluck('author_user_id')->filter()->unique()->all())->get(['id', 'name'])->keyBy('id');
        $parents = BrandQuestionnaireComment::query()->whereIn('id', $rows->pluck('parent_id')->filter()->unique()->all())->pluck('ulid', 'id');
        $me = $this->actor($request)->id;

        return array_values($rows->map(fn (BrandQuestionnaireComment $c): array => QuestionnairePresenter::comment($c, $people, $users, null, $me, $c->parent_id === null ? null : ($parents[$c->parent_id] ?? null)))->all());
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
