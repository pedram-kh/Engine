<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Http\Controllers\Concerns\ResolvesPortalAgencyRoute;
use App\Modules\Portal\Http\PortalImageStream;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Services\ConceptImageStorage;
use App\Modules\Strategy\Services\ScriptImageStorage;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * PREVIEW AS CLIENT (PL-4.2 ruling 14): the agency sees exactly what the brand's people see, because every answer is built by the SAME
 * {@see SharedWaveView} the portal uses. It is an agency route: an agency session, the four flags (404), the brand (404), the wave (404),
 * any agency role (403 otherwise). There is NO client session and NO client person here, so nothing is written as "seen". What is not
 * shared is the same fixed 404 the client would get.
 */
final class ClientPreviewController
{
    use ResolvesPortalAgencyRoute;

    public function __construct(private readonly SharedWaveView $view) {}

    public function home(Request $request, Agency $agency, Brand $brand): Response
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        Gate::authorize('preview', WaveClientShare::class);

        return PortalResponse::data($this->view->waves($agency->id, $brand->id));
    }

    public function wave(Request $request, Agency $agency, Brand $brand, string $wave): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalResponse::data($this->view->header($w)));
    }

    public function usps(Request $request, Agency $agency, Brand $brand, string $wave): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalResponse::data($this->view->usps($w)));
    }

    public function personas(Request $request, Agency $agency, Brand $brand, string $wave, string $market): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalResponse::data($this->view->personas($w, $market)));
    }

    public function matrix(Request $request, Agency $agency, Brand $brand, string $wave, string $market): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalResponse::data($this->view->matrix($w, $market)));
    }

    public function concepts(Request $request, Agency $agency, Brand $brand, string $wave, string $market): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalResponse::data($this->view->concepts($w, $market)));
    }

    public function creators(Request $request, Agency $agency, Brand $brand, string $wave, string $market): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalResponse::data($this->view->creators($w, $market)));
    }

    public function script(Request $request, Agency $agency, Brand $brand, string $wave, string $market, string $creator, string $script): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalResponse::data($this->view->script($w, $market, $creator, $script)));
    }

    public function conceptFile(Request $request, Agency $agency, Brand $brand, string $wave, string $market, string $concept, string $image): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalImageStream::image($this->view->conceptImage($w, $market, $concept, $image), ConceptImageStorage::disk(), false));
    }

    public function conceptThumbnail(Request $request, Agency $agency, Brand $brand, string $wave, string $market, string $concept, string $image): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalImageStream::image($this->view->conceptImage($w, $market, $concept, $image), ConceptImageStorage::disk(), true));
    }

    public function scriptFile(Request $request, Agency $agency, Brand $brand, string $wave, string $market, string $creator, string $script, string $image): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalImageStream::image($this->view->scriptImage($w, $market, $creator, $script, $image), ScriptImageStorage::disk(), false));
    }

    public function scriptThumbnail(Request $request, Agency $agency, Brand $brand, string $wave, string $market, string $creator, string $script, string $image): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalImageStream::image($this->view->scriptImage($w, $market, $creator, $script, $image), ScriptImageStorage::disk(), true));
    }

    public function photo(Request $request, Agency $agency, Brand $brand, string $wave, string $market, string $creator): Response
    {
        return $this->guard($request, $agency, $brand, $wave, fn (Wave $w) => PortalImageStream::photo($this->view->creatorPhoto($w, $market, $creator), Storage::disk('media')));
    }

    /**
     * Flags (404), brand (404), wave (404), role (403), then the same builder as the portal. The home does the same checks without a wave.
     *
     * @param  callable(Wave): Response  $build
     */
    private function guard(Request $request, Agency $agency, Brand $brand, string $wave, callable $build): Response
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('preview', WaveClientShare::class);

        return $build($model);
    }
}
