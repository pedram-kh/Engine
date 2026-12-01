<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\SeenRecorder;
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
    public function __construct(private readonly SharedWaveView $view, private readonly SeenRecorder $seen) {}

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

        return PortalResponse::data($this->seen($request, $w, ShareSection::Usps, null, $w === null ? null : $this->view->forPerson($this->person($request)->id)->usps($w)));
    }

    public function personas(Request $request, string $wave, string $market): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($this->seen($request, $w, ShareSection::Personas, $market, $w === null ? null : $this->view->forPerson($this->person($request)->id)->personas($w, $market)));
    }

    public function matrix(Request $request, string $wave, string $market): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($this->seen($request, $w, ShareSection::Matrix, $market, $w === null ? null : $this->view->forPerson($this->person($request)->id)->matrix($w, $market)));
    }

    public function concepts(Request $request, string $wave, string $market): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($this->seen($request, $w, ShareSection::Concepts, $market, $w === null ? null : $this->view->forPerson($this->person($request)->id)->concepts($w, $market)));
    }

    public function creators(Request $request, string $wave, string $market): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($this->seen($request, $w, ShareSection::Creators, $market, $w === null ? null : $this->view->forPerson($this->person($request)->id)->creators($w, $market)));
    }

    public function script(Request $request, string $wave, string $market, string $creator, string $script): JsonResponse
    {
        $w = $this->find($request, $wave);

        return PortalResponse::data($this->seen($request, $w, ShareSection::Scripts, $market, $w === null ? null : $this->view->forPerson($this->person($request)->id)->script($w, $market, $creator, $script)));
    }

    /**
     * Records that the signed-in person read a section, only when it answered with content (a miss is never "seen"), and passes the answer on.
     *
     * @param  array<string, mixed>|null  $answer
     * @return array<string, mixed>|null
     */
    private function seen(Request $request, ?Wave $wave, ShareSection $section, ?string $market, ?array $answer): ?array
    {
        if ($wave !== null && $answer !== null) {
            $this->seen->record($this->person($request), $wave, $section, $market);
        }

        return $answer;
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
