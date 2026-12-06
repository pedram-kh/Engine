<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageRefused;
use App\Modules\Strategy\Footage\FootageReviewService;
use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * PL-6.3: the agency reads and reviews a creator's footage. Order in every action: the hand-off flag and the four before it (404
 * `not_found`), the brand (404), the wave (404), the policy (`reviewFootage`: admin, manager, staff; a client person is 403), the body,
 * the service. A link to a clip is made ONLY by the two POST routes (`play`, `download`) and is never stored, logged or audited.
 */
final class FootageReviewController
{
    use ResolvesStrategyRoute;

    public function __construct(private readonly FootageReviewService $service) {}

    public function show(Request $request, Agency $agency, Brand $brand, string $wave, string $slot): JsonResponse
    {
        return $this->run($request, $agency, $brand, $wave, fn ($model, User $actor): array => $this->service->view($model, $slot));
    }

    public function play(Request $request, Agency $agency, Brand $brand, string $wave, string $slot, string $clip): JsonResponse
    {
        return $this->run($request, $agency, $brand, $wave, fn ($model, User $actor): array => $this->service->play($model, $slot, $clip));
    }

    public function download(Request $request, Agency $agency, Brand $brand, string $wave, string $slot, string $clip): JsonResponse
    {
        return $this->run($request, $agency, $brand, $wave, fn ($model, User $actor): array => $this->service->download($model, $actor, $slot, $clip));
    }

    /** PL-6X.1: a short inline link to SHOW one of the creator's extra files in the review. */
    public function playExtra(Request $request, Agency $agency, Brand $brand, string $wave, string $slot, string $extra): JsonResponse
    {
        return $this->run($request, $agency, $brand, $wave, fn ($model, User $actor): array => $this->service->playExtra($model, $slot, $extra));
    }

    /** PL-6X.1: a short link to one of the creator's extra files. */
    public function downloadExtra(Request $request, Agency $agency, Brand $brand, string $wave, string $slot, string $extra): JsonResponse
    {
        return $this->run($request, $agency, $brand, $wave, fn ($model, User $actor): array => $this->service->downloadExtra($model, $actor, $slot, $extra));
    }

    public function approve(Request $request, Agency $agency, Brand $brand, string $wave, string $slot, string $clip): JsonResponse
    {
        return $this->run($request, $agency, $brand, $wave, fn ($model, User $actor): array => $this->service->approve($model, $actor, $slot, $clip));
    }

    public function refilm(Request $request, Agency $agency, Brand $brand, string $wave, string $slot, string $clip): JsonResponse
    {
        return $this->run($request, $agency, $brand, $wave, function ($model, User $actor) use ($request, $slot, $clip): array {
            $data = Validator::make($request->all(), ['note' => ['present', 'nullable', 'string', 'max:20000']])->validate();

            return $this->service->refilm($model, $actor, $slot, $clip, isset($data['note']) ? (string) $data['note'] : null);
        });
    }

    /**
     * @param  callable(Wave, User): array<string, mixed>  $act
     */
    private function run(Request $request, Agency $agency, Brand $brand, string $wave, callable $act): JsonResponse
    {
        if ($off = $this->handoffOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('reviewFootage', WaveCreator::class);
        /** @var User $actor */
        $actor = $request->user();

        try {
            return response()->json(['data' => $act($model, $actor)]);
        } catch (FootageRefused $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        }
    }
}
