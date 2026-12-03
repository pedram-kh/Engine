<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Handoff\HandoffRefused;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Handoff\HandoffSettings;
use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\Http\Resources\WaveCreatorPresenter;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * PL-6.2: sending the brief, the agency side. Order in every action: the hand-off flag and the four before it (404 `not_found`, before
 * the policy and before the body is read), the brand (404), the wave (404), the policy, validation, the service.
 * Send, Send again, Send update and Change dates are admin and manager only (Q8, corrected in PL-6.2 Stage 2: Stage 1 built Send open to staff by mistake). Staff see the status and get 403 on every write.
 */
final class HandoffController
{
    use ResolvesStrategyRoute;

    public function __construct(
        private readonly HandoffSendService $service,
        private readonly HandoffSettings $settings,
    ) {}

    public function settings(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->handoffOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveCreator::class);

        return response()->json(['data' => HandoffSettings::of($model, $agency)]);
    }

    public function updateSettings(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->handoffOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        // Creator-facing dates and notes: the same roles as Change dates (Q8). Staff read them.
        Gate::authorize('handoffCreators', WaveCreator::class);

        $data = Validator::make($request->all(), [
            'ack_by_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'film_by_on' => ['sometimes', 'date_format:Y-m-d'],
            'upload_by_on' => ['sometimes', 'date_format:Y-m-d'],
            'creator_notes' => ['sometimes', 'nullable', 'string', 'max:'.HandoffSettings::NOTES_MAX],
        ])->validate();
        /** @var User $actor */
        $actor = $request->user();

        try {
            $out = $this->settings->save($brand, $model, $actor, $agency, $data);
        } catch (HandoffRefused $e) {
            return $this->refused($request, $e);
        }

        return response()->json(['data' => $out]);
    }

    public function preview(Request $request, Agency $agency, Brand $brand, string $wave, string $slot): JsonResponse
    {
        if ($off = $this->handoffOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveCreator::class);

        return response()->json(['data' => $this->service->preview($model, $agency, $slot)]);
    }

    public function send(Request $request, Agency $agency, Brand $brand, string $wave, string $slot): JsonResponse
    {
        if ($off = $this->handoffOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('handoffCreators', WaveCreator::class);

        $data = Validator::make($request->all(), $this->dateRules() + ['acknowledge_warnings' => ['sometimes', 'boolean']])->validate();
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->service->send($brand, $model, $agency, $actor, $slot, $data);
        } catch (HandoffRefused $e) {
            return $this->refused($request, $e);
        }

        return response()->json(['data' => WaveCreatorPresenter::show($model, $request)], Response::HTTP_CREATED);
    }

    public function resend(Request $request, Agency $agency, Brand $brand, string $wave, string $slot): JsonResponse
    {
        return $this->managed($request, $agency, $brand, $wave, fn ($model, User $actor) => $this->service->resend($brand, $model, $actor, $slot));
    }

    public function update(Request $request, Agency $agency, Brand $brand, string $wave, string $slot): JsonResponse
    {
        return $this->managed($request, $agency, $brand, $wave, fn ($model, User $actor) => $this->service->update($brand, $model, $agency, $actor, $slot));
    }

    public function changeDates(Request $request, Agency $agency, Brand $brand, string $wave, string $slot): JsonResponse
    {
        if ($off = $this->handoffOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('handoffCreators', WaveCreator::class);
        $data = Validator::make($request->all(), $this->dateRules())->validate();
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->service->changeDates($brand, $model, $actor, $slot, $data);
        } catch (HandoffRefused $e) {
            return $this->refused($request, $e);
        }

        return response()->json(['data' => WaveCreatorPresenter::show($model, $request)]);
    }

    /**
     * @param  callable(Wave, User): mixed  $act
     */
    private function managed(Request $request, Agency $agency, Brand $brand, string $wave, callable $act): JsonResponse
    {
        if ($off = $this->handoffOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('handoffCreators', WaveCreator::class);
        /** @var User $actor */
        $actor = $request->user();

        try {
            $act($model, $actor);
        } catch (HandoffRefused $e) {
            return $this->refused($request, $e);
        }

        return response()->json(['data' => WaveCreatorPresenter::show($model, $request)]);
    }

    /** @return array<string, list<string>> */
    private function dateRules(): array
    {
        return [
            'ack_due_on' => ['sometimes', 'date_format:Y-m-d'],
            'film_due_on' => ['sometimes', 'date_format:Y-m-d'],
            'upload_due_on' => ['sometimes', 'date_format:Y-m-d'],
        ];
    }

    private function refused(Request $request, HandoffRefused $e): JsonResponse
    {
        return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
    }
}
