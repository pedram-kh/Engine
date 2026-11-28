<?php

declare(strict_types=1);

namespace App\Modules\Waves\Http\Controllers;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Contracts\WaveStrategyState;
use App\Modules\Waves\Http\Controllers\Concerns\ResolvesWaveRoute;
use App\Modules\Waves\Models\WaveStep;
use App\Modules\Waves\Services\WaveStepProvisioner;
use App\Modules\Waves\Steps\WaveTrackerPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * GET brands/{brand}/waves/{wave}/tracker (PL-1.3) and POST .../tracker/sync (PL-3.3).
 *
 * PL-3.3 (ruling 7, tech-debt row 67): the GET WRITES NOTHING. It returns the stored rows and `sync.needed`. The explicit
 * POST gives a wave without ready-made rows its steps and brings the strategy rows in line with the real steps (rule F1);
 * it writes only when something actually changes and never moves the wave's `updated_at`.
 */
final class WaveTrackerController
{
    use ResolvesWaveRoute;

    public function __construct(private readonly WaveStepProvisioner $provisioner, private readonly WaveStrategyState $strategy) {}

    public function show(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveStep::class);

        /** @var User $viewer */
        $viewer = $request->user();

        return response()->json(['data' => WaveTrackerPresenter::tracker($model, $viewer)]);
    }

    public function sync(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveStep::class);

        /** @var User $viewer */
        $viewer = $request->user();
        if (WaveTrackerPresenter::syncNeeded($model)) {
            $this->provisioner->ensure($model);
            if ($this->strategy->active()) {
                $this->strategy->catchUp($model, $viewer);
            }
        }

        return response()->json(['data' => WaveTrackerPresenter::tracker($model->refresh(), $viewer)]);
    }
}
