<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Http\Controllers;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\Jobs\CopyWaveImages;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveCopy;
use App\Modules\Strategy\Models\WaveCopyImage;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * "Copy from a previous wave" support for the New wave dialog and the new wave's page (PL-3.3, option A). Flags (404), brand (404),
 * wave (404), policy, then the read. `{wave}` is the SOURCE for `preview` and the NEW wave for `show` and `retry`.
 *
 *   GET  …/strategy/copy-preview  what a copy of this wave would bring: counts by part and by market CODE (names and text never)
 *   GET  …/strategy/copy          the image copy of this wave: {state, images_total, images_done, images_failed}, or null
 *   POST …/strategy/copy/retry    re-queue only the images still to do or failed
 */
final class WaveCopyController
{
    use ResolvesStrategyRoute;

    public function preview(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveUsp::class);

        $codes = WaveMarket::query()->where('wave_id', $model->id)->pluck('code', 'id')->all();
        $per = static function (string $table) use ($model): array {
            return DB::table($table)->where('wave_id', $model->id)->selectRaw('market_id, count(*) as n')->groupBy('market_id')->pluck('n', 'market_id')->all();
        };
        $personas = $per('wave_personas');
        $cells = $per('wave_matrix_cells');
        $concepts = $per('wave_concepts');
        $images = DB::table('wave_concept_images')->where('wave_id', $model->id)->where('status', WaveConceptImage::READY)->selectRaw('market_id, count(*) as n')->groupBy('market_id')->pluck('n', 'market_id')->all();

        $markets = [];
        foreach ($codes as $id => $code) {
            if ($code === null) {
                continue;
            }
            $markets[] = [
                'code' => $code,
                'personas' => (int) ($personas[$id] ?? 0), 'cells' => (int) ($cells[$id] ?? 0),
                'concepts' => (int) ($concepts[$id] ?? 0), 'images' => (int) ($images[$id] ?? 0),
            ];
        }

        return response()->json(['data' => [
            'wave' => ['id' => $model->ulid, 'name' => $model->name],
            'usps' => WaveUsp::query()->where('wave_id', $model->id)->count(),
            'markets' => $markets,
            // Never copied, stated once so the dialog can say it in words.
            'not_copied' => ['creators', 'scripts', 'versions', 'decisions', 'notes', 'completion_marks'],
        ]]);
    }

    public function show(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveUsp::class);

        $copy = WaveCopy::query()->where('wave_id', $model->id)->first();

        return response()->json(['data' => $copy === null ? null : self::progress($copy)]);
    }

    public function retry(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('update', WaveUsp::class);

        $copy = WaveCopy::query()->where('wave_id', $model->id)->first();
        if ($copy === null) {
            abort(404);
        }
        WaveCopyImage::query()->where('copy_id', $copy->id)->where('state', WaveCopyImage::FAILED)->update(['state' => WaveCopyImage::TODO, 'error_code' => null]);
        $todo = WaveCopyImage::query()->where('copy_id', $copy->id)->where('state', WaveCopyImage::TODO)->exists();
        if ($todo && $copy->state !== WaveCopy::RUNNING && $copy->state !== WaveCopy::QUEUED) {
            $copy->forceFill(['state' => WaveCopy::QUEUED, 'finished_at' => null])->save();
            CopyWaveImages::dispatch($copy->id)->afterCommit();
        }

        return response()->json(['data' => self::progress($copy->refresh())]);
    }

    /** @return array{state: string, images_total: int, images_done: int, images_failed: int} */
    public static function progress(WaveCopy $copy): array
    {
        return ['state' => $copy->state, 'images_total' => $copy->images_total, 'images_done' => $copy->images_done, 'images_failed' => $copy->images_failed];
    }
}
