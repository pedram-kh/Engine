<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\Http\Resources\ScriptPresenter;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ScriptStatusService;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * PL-3.3 — review of a script: its status, its versions and the client's decisions. Order in every action: ALL THREE flags
 * (404 `not_found`, before the policy and before the body is read), the brand (404), the wave (404), the policy, validation,
 * the service. `{script}` is a plain ulid looked up THROUGH the wave in the services.
 */
final class ScriptReviewController
{
    use ResolvesStrategyRoute;

    public function __construct(private readonly ScriptStatusService $status) {}

    /** A manual move: Draft to Internal review, Changes requested to Internal review, back to Draft. Every agency role. */
    public function status(Request $request, Agency $agency, Brand $brand, string $wave, string $script): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('manageScripts', WaveScript::class);

        /** @var array{to: string, expected_from: string} $data */
        $data = Validator::make($request->all(), [
            'to' => ['required', 'string', Rule::in([ScriptStatus::Draft->value, ScriptStatus::InternalReview->value])],
            'expected_from' => ['required', 'string', Rule::enum(ScriptStatus::class)],
        ])->validate();
        /** @var User $actor */
        $actor = $request->user();

        try {
            $row = $this->status->move($brand, $model, $actor, $script, ScriptStatus::from($data['to']), ScriptStatus::from($data['expected_from']));
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        }

        return response()->json(['data' => ScriptPresenter::script($row->refresh())]);
    }

    /** All three flags, read the sprint flag FIRST (it short-circuits). */
    private function flagOff(Request $request): ?JsonResponse
    {
        if (CreatorsScriptsEnabled::active()) {
            return null;
        }

        return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
    }
}
