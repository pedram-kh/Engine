<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Http\Controllers\Concerns\ResolvesPortalAgencyRoute;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Portal\Services\ClientNotifyService;
use App\Modules\Portal\Services\ClientSharingService;
use App\Modules\Portal\Services\ClientSharingViolation;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Agency side of sharing a wave with a brand's people (PL-4.2). Order in every action: the four flags (404), the brand (404), the
 * wave (404), the policy (403), validation, the service. `{slot}` and `{concept}` are ulids looked up THROUGH the wave in the service.
 */
final class ClientSharingController
{
    use ResolvesPortalAgencyRoute;

    public function __construct(private readonly ClientSharingService $sharing, private readonly ClientNotifyService $notify) {}

    public function show(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveClientShare::class);

        return response()->json(['data' => $this->sharing->state($model)]);
    }

    public function section(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('share', WaveClientShare::class);

        $data = Validator::make($request->all(), [
            'section' => ['required', 'string', Rule::enum(ShareSection::class)],
            'market' => ['nullable', 'string', 'size:26'],
            'shared' => ['required', 'boolean'],
        ])->validate();

        return $this->run($request, function () use ($brand, $model, $request, $data): JsonResponse {
            $this->sharing->setSection($brand, $model, $this->actor($request), ShareSection::from($data['section']), $data['market'] ?? null, (bool) $data['shared']);

            return response()->json(['data' => $this->sharing->state($model)]);
        });
    }

    public function creator(Request $request, Agency $agency, Brand $brand, string $wave, string $slot): JsonResponse
    {
        return $this->tick($request, $agency, $brand, $wave, function ($model, bool $on) use ($request, $brand, $slot): void {
            $this->sharing->setCreator($brand, $model, $this->actor($request), $slot, $on);
        });
    }

    public function concept(Request $request, Agency $agency, Brand $brand, string $wave, string $concept): JsonResponse
    {
        return $this->tick($request, $agency, $brand, $wave, function ($model, bool $on) use ($request, $brand, $concept): void {
            $this->sharing->setConcept($brand, $model, $this->actor($request), $concept, $on);
        });
    }

    /** Notify client: admin and manager only; one fixed email to the brand's people with access (see {@see ClientNotifyService}). */
    public function notify(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('notify', WaveClientShare::class);

        return $this->run($request, fn (): JsonResponse => response()->json(['data' => $this->notify->notify($agency, $brand, $model, $this->actor($request))]));
    }

    /** @param callable(Wave, bool): void $do */
    private function tick(Request $request, Agency $agency, Brand $brand, string $wave, callable $do): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('share', WaveClientShare::class);
        $data = Validator::make($request->all(), ['put_forward' => ['required', 'boolean']])->validate();

        return $this->run($request, function () use ($do, $model, $data): JsonResponse {
            $do($model, (bool) $data['put_forward']);

            return response()->json(['data' => $this->sharing->state($model)]);
        });
    }

    private function run(Request $request, callable $do): JsonResponse
    {
        try {
            return $do();
        } catch (ClientSharingViolation $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        } catch (StrategyRuleViolation $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        }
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
