<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the signed-in person sees (PL-4.2). Every route resolves everything through the PERSON'S OWN agency and brand: the wave is
 * found by `agency_id`, `brand_id` and ulid (the explicit layer beside `SetPortalTenancy`), and anything missing, unshared or
 * foreign is the same 404 ({@see PortalResponse::notFound()}). No route takes an agency, brand or person.
 */
final class PortalWaveController
{
    public function __construct(private readonly SharedWaveView $view) {}

    public function waves(Request $request): JsonResponse
    {
        $p = $this->person($request);

        return PortalResponse::data($this->view->waves($p->agency_id, $p->brand_id));
    }

    public function wave(Request $request, string $wave): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($w === null ? null : $this->view->header($w));
    }

    public function usps(Request $request, string $wave): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($w === null ? null : $this->view->usps($w));
    }

    public function personas(Request $request, string $wave, string $market): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($w === null ? null : $this->view->personas($w, $market));
    }

    public function matrix(Request $request, string $wave, string $market): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($w === null ? null : $this->view->matrix($w, $market));
    }

    public function concepts(Request $request, string $wave, string $market): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($w === null ? null : $this->view->concepts($w, $market));
    }

    public function creators(Request $request, string $wave, string $market): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($w === null ? null : $this->view->creators($w, $market));
    }

    public function script(Request $request, string $wave, string $market, string $creator, string $script): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($w === null ? null : $this->view->script($w, $market, $creator, $script));
    }

    private function person(Request $request): ClientPerson
    {
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            abort(401);
        }

        return $person;
    }

    private function find(Request $request, string $ulid): ?Wave
    {
        $p = $this->person($request);

        return $this->view->findWave($ulid, $p->agency_id, $p->brand_id);
    }
}
