<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * What a signed-in person writes about what the agency shared (PL-5.1 S6): their answer on a concept copy, a creator, a script
 * version, or a section. POST only, on the same session and CSRF as the reads, every write behind the person gate and a named
 * rate limit. The target is resolved through the person's OWN agency and brand by the same rules as the reads
 * ({@see SharedWaveView}); an unshared, unticked, foreign, missing or no-longer-shared target is the one fixed 404, BEFORE the body is
 * looked at. A `request_id` makes a write safe to retry. What a write returns is an allow-list (see {@see self::result()}): the
 * item, its state, the person's own answer, its date and the copy or version. Nothing about the agency's board, notes or other people.
 */
final class PortalAnswerController
{
    public function __construct(private readonly SharedWaveView $view, private readonly ClientAnswerService $answers) {}

    public function concept(Request $request, string $wave, string $market, string $concept): JsonResponse
    {
        $w = $this->wave($request, $wave);
        $target = $w === null ? null : $this->view->conceptTarget($w, $market, $concept);
        if ($w === null || $target === null) {
            return PortalResponse::notFound();
        }
        $data = $this->validated($request, ['approved', 'changes_requested', 'withdrawn'], ['copy' => ['required', 'integer', 'min:1']]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return $this->guard($request, function () use ($w, $target, $data, $request): JsonResponse {
            $out = $this->answers->concept($this->brand($request), $w, $target->ulid, (int) $data['copy'], $data['status'], $this->actor($request), $data['reason'] ?? null, $data['request_id']);
            $newest = ClientAnswers::conceptNewest($target->id);

            return $this->result($target->ulid, $newest?->status->value ?? 'awaiting', $newest?->recorded_at?->toIso8601String(), $newest?->getAttribute('copy'), $out['written']);
        });
    }

    public function creator(Request $request, string $wave, string $market, string $creator): JsonResponse
    {
        $w = $this->wave($request, $wave);
        $slot = $w === null ? null : $this->view->creatorTarget($w, $market, $creator);
        if ($w === null || $slot === null) {
            return PortalResponse::notFound();
        }
        $data = $this->validated($request, ['approved', 'suggest_another', 'withdrawn']);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return $this->guard($request, function () use ($w, $slot, $creator, $data, $request): JsonResponse {
            $out = $this->answers->creator($this->brand($request), $w, $slot->ulid, $data['status'], $this->actor($request), $data['reason'] ?? null, $data['request_id']);
            $newest = ClientAnswers::creatorNewest($slot->id);
            $state = $newest === null || $newest->status->value === 'withdrawn' ? 'awaiting' : $newest->status->value;

            // The tick's key is what the person knows; the slot's own key and the board result stay on the agency side.
            return $this->result($creator, $state, $newest === null || $state === 'awaiting' ? null : $newest->recorded_at->toIso8601String(), null, $out['written']);
        });
    }

    public function script(Request $request, string $wave, string $market, string $creator, string $script): JsonResponse
    {
        $w = $this->wave($request, $wave);
        $target = $w === null ? null : $this->view->scriptTarget($w, $market, $creator, $script);
        if ($w === null || $target === null) {
            return PortalResponse::notFound();
        }
        $data = $this->validated($request, ['approved', 'changes_requested', 'withdrawn'], ['version' => ['required', 'integer', 'min:1']]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return $this->guard($request, function () use ($w, $target, $script, $data, $request): JsonResponse {
            $out = $this->answers->script($this->brand($request), $w, $target[0]->ulid, (int) $data['version'], $data['status'], $this->actor($request), $data['reason'] ?? null, $data['request_id']);
            $newest = ClientAnswers::scriptNewestOfVersion($target[1]->id);

            return $this->result($script, $newest === null ? 'awaiting' : (string) $newest->status, $newest?->recorded_at?->toIso8601String(), (int) $data['version'], $out['written']);
        });
    }

    /** USPs answer per wave (no market in the path); personas and matrix per market. Shown only: a section answer never marks a step done. */
    public function usps(Request $request, string $wave): JsonResponse
    {
        return $this->section($request, $wave, 'usps', null);
    }

    public function personas(Request $request, string $wave, string $market): JsonResponse
    {
        return $this->section($request, $wave, 'personas', $market);
    }

    public function matrix(Request $request, string $wave, string $market): JsonResponse
    {
        return $this->section($request, $wave, 'matrix', $market);
    }

    /**
     * One method per route: Laravel passes route parameters by position, and a route default (`section`) comes after the URI parameters, so
     * one shared method with `($wave, $section, $market)` read the market as the section on every market route (PL-5.1 fix A1).
     */
    private function section(Request $request, string $wave, string $section, ?string $market): JsonResponse
    {
        $w = $this->wave($request, $wave);
        $hash = $w === null ? null : $this->view->sectionHash($w, $section, $market);
        if ($w === null || $hash === null) {
            return PortalResponse::notFound();
        }
        $data = $this->validated($request, ['approved', 'changes_requested', 'withdrawn']);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return $this->guard($request, function () use ($w, $section, $market, $hash, $data, $request): JsonResponse {
            $out = $this->answers->section($this->brand($request), $w, $section, $market, $hash, $data['status'], $this->actor($request), $data['reason'] ?? null, $data['request_id']);
            $mk = $market === null ? null : (int) DB::table('wave_markets')->where('wave_id', $w->id)->where('ulid', $market)->value('id');
            $current = ClientAnswers::currentSectionAnswer($w->id, $section, $mk);
            $state = $current === null || $current->status === 'withdrawn' ? 'awaiting' : $current->status;

            return $this->result($section, $state, $state === 'awaiting' ? null : $current?->answered_at?->toIso8601String(), null, $out['written']);
        });
    }

    /**
     * The ONLY shape a write returns.
     */
    private function result(string $item, string $status, ?string $answeredAt, mixed $copy, bool $recorded): JsonResponse
    {
        return new JsonResponse(['data' => [
            'item' => $item,
            'status' => $status,
            'answered_at' => $answeredAt,
            'copy' => $copy === null ? null : (int) $copy,
            'recorded' => $recorded,
        ]], 200, ['Cache-Control' => PortalResponse::NO_STORE]);
    }

    /** @param  callable(): JsonResponse  $do */
    private function guard(Request $request, callable $do): JsonResponse
    {
        try {
            return $do();
        } catch (StrategyRuleViolation $e) {
            // A target the service could not find after all (a race with an unshare): the same 404 as every other miss.
            if ($e->status === 404) {
                return PortalResponse::notFound();
            }

            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta, headers: ['Cache-Control' => PortalResponse::NO_STORE]);
        }
    }

    /**
     * @param  list<string>  $statuses
     * @param  array<string, list<string>>  $extra
     * @return array<string, mixed>|JsonResponse
     */
    private function validated(Request $request, array $statuses, array $extra = []): array|JsonResponse
    {
        $v = Validator::make($request->all(), [
            'status' => ['required', 'string', 'in:'.implode(',', $statuses)],
            'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'request_id' => ['required', 'uuid'],
        ] + $extra);
        if ($v->fails()) {
            return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => array_keys($v->errors()->messages())], headers: ['Cache-Control' => PortalResponse::NO_STORE]);
        }

        /** @var array<string, mixed> */
        return $v->validated();
    }

    private function person(Request $request): ClientPerson
    {
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            abort(401);
        }

        return $person;
    }

    private function actor(Request $request): ClientActor
    {
        $p = $this->person($request);

        return ClientActor::client($p->id, $p);
    }

    private function brand(Request $request): Brand
    {
        return Brand::query()->findOrFail($this->person($request)->brand_id);
    }

    private function wave(Request $request, string $ulid): ?Wave
    {
        $p = $this->person($request);

        return $this->view->findWave($ulid, $p->agency_id, $p->brand_id);
    }
}
