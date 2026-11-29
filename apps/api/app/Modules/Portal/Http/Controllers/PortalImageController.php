<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Portal\Http\PortalImageStream;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Services\ConceptImageStorage;
use App\Modules\Strategy\Services\ScriptImageStorage;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Images for the brand's people (PL-4.2 ruling 13). Streamed by the API on EVERY request: the person (the session is re-checked by
 * `EnsurePortalAccess`), the shared section, the tick and the version are all re-resolved by {@see SharedWaveView}, so switching sharing
 * off, unticking or removing a person ends access on the next request. No signed or long-lived links exist.
 */
final class PortalImageController
{
    public function __construct(private readonly SharedWaveView $view) {}

    public function conceptFile(Request $request, string $wave, string $market, string $concept, string $image): Response
    {
        return $this->concept($request, $wave, $market, $concept, $image, false);
    }

    public function conceptThumbnail(Request $request, string $wave, string $market, string $concept, string $image): Response
    {
        return $this->concept($request, $wave, $market, $concept, $image, true);
    }

    public function scriptFile(Request $request, string $wave, string $market, string $creator, string $script, string $image): Response
    {
        return $this->script($request, $wave, $market, $creator, $script, $image, false);
    }

    public function scriptThumbnail(Request $request, string $wave, string $market, string $creator, string $script, string $image): Response
    {
        return $this->script($request, $wave, $market, $creator, $script, $image, true);
    }

    public function photo(Request $request, string $wave, string $market, string $creator): Response
    {
        $w = $this->wave($request, $wave);

        return PortalImageStream::photo($w === null ? null : $this->view->creatorPhoto($w, $market, $creator), Storage::disk('media'));
    }

    private function concept(Request $request, string $wave, string $market, string $concept, string $image, bool $thumbnail): Response
    {
        $w = $this->wave($request, $wave);

        return PortalImageStream::image($w === null ? null : $this->view->conceptImage($w, $market, $concept, $image), ConceptImageStorage::disk(), $thumbnail);
    }

    private function script(Request $request, string $wave, string $market, string $creator, string $script, string $image, bool $thumbnail): Response
    {
        $w = $this->wave($request, $wave);

        return PortalImageStream::image($w === null ? null : $this->view->scriptImage($w, $market, $creator, $script, $image), ScriptImageStorage::disk(), $thumbnail);
    }

    private function wave(Request $request, string $ulid): ?Wave
    {
        $p = $request->attributes->get('client_person');
        if (! $p instanceof ClientPerson) {
            abort(401);
        }

        return $this->view->findWave($ulid, $p->agency_id, $p->brand_id);
    }
}
