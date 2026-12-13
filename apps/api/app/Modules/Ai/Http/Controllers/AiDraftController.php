<?php

declare(strict_types=1);

namespace App\Modules\Ai\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Enums\AiDraftState;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Http\Resources\AiPresenter;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Services\AiDecisions;
use App\Modules\Ai\Services\AiLedger;
use App\Modules\Ai\Services\AiRefused;
use App\Modules\Ai\Services\AiRuns;
use App\Modules\Ai\Services\AiSections;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * AI drafts for the agency (PL-9.1). Order in every action: flag (404), brand and wave (404), policy, validation, service. Admin, manager and
 * staff (ruling Q4): the same people who may write a USP by hand. An editor is refused by the editor's wall before any of this; a client and a
 * creator have no agency role. A run is asked and then read again and again by the page; the answer never comes in the same request.
 */
final class AiDraftController
{
    use ResolvesStrategyRoute;

    public function __construct(
        private readonly AiRuns $runs,
        private readonly AiDecisions $decisions,
        private readonly AiLedger $ledger,
        private readonly AiSections $sections,
        private readonly AiProvider $provider,
    ) {}

    public function status(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', function () use ($request, $agency): JsonResponse {
            return response()->json(['data' => [
                'available' => $this->provider->unavailable() === null,
                'budget' => AiPresenter::budget($this->ledger->overview($agency->id), CurrentAgencyRole::canManage($this->actor($request))),
                'file_max_bytes' => AiRuns::FILE_MAX_BYTES,
            ]]);
        });
    }

    public function usps(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', fn (Wave $w): JsonResponse => $this->page(AiKind::Usps, $w, null));
    }

    public function askUsps(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', function (Wave $w) use ($request, $brand): JsonResponse {
            /** @var array{file?: string|null} $data */
            $data = Validator::make($request->all(), ['file' => ['sometimes', 'nullable', 'string', 'size:26']])->validate();
            $file = ($data['file'] ?? null) === null ? null : BrandFile::query()->where('brand_id', $brand->id)->where('ulid', $data['file'])->firstOrFail();

            return $this->asked($this->runs->ask(AiKind::Usps, $brand, $w, null, $this->actor($request), $file));
        });
    }

    public function matrix(Request $request, Agency $agency, Brand $brand, string $wave, string $market): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', fn (Wave $w): JsonResponse => $this->page(AiKind::Matrix, $w, $this->market($w, $market)));
    }

    public function askMatrix(Request $request, Agency $agency, Brand $brand, string $wave, string $market): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', fn (Wave $w): JsonResponse => $this->asked(
            $this->runs->ask(AiKind::Matrix, $brand, $w, $this->market($w, $market), $this->actor($request)),
        ));
    }

    public function run(Request $request, Agency $agency, Brand $brand, string $wave, string $run): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', static fn (Wave $w): JsonResponse => response()->json([
            'data' => AiPresenter::run(AiRun::query()->with('askedBy')->where('wave_id', $w->id)->where('ulid', $run)->firstOrFail()),
        ]));
    }

    public function edit(Request $request, Agency $agency, Brand $brand, string $wave, string $draft): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'update', fn (Wave $w): JsonResponse => response()->json([
            'data' => AiPresenter::draft($this->decisions->edit($brand, $w, $draft, $request->all())),
        ]));
    }

    public function accept(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', fn (Wave $w): JsonResponse => response()->json([
            'data' => $this->decisions->accept($brand, $w, $this->actor($request), $this->ulids($request))->map(AiPresenter::draft(...))->values()->all(),
        ]));
    }

    public function throwAway(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'update', fn (Wave $w): JsonResponse => response()->json([
            'data' => $this->decisions->throwAway($brand, $w, $this->actor($request), $this->ulids($request))->map(AiPresenter::draft(...))->values()->all(),
        ]));
    }

    /** @param  Closure(Wave): JsonResponse  $action */
    private function guarded(Request $request, Agency $agency, Brand $brand, string $wave, string $ability, Closure $action): JsonResponse
    {
        if (! AiEnabled::active()) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize($ability, WaveUsp::class);

        try {
            return $action($model);
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        } catch (AiRefused $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        }
    }

    private function page(AiKind $kind, Wave $wave, ?WaveMarket $market): JsonResponse
    {
        $here = static fn ($q) => $q->where('wave_id', $wave->id)->where('kind', $kind->value)
            ->when($market === null, static fn ($q) => $q->whereNull('market_id'), static fn ($q) => $q->where('market_id', $market?->id));
        $last = $here(AiRun::query()->with('askedBy'))->orderByDesc('id')->first();
        $drafts = $here(AiDraft::query()->with(['run', 'usp', 'persona', 'becameUsp', 'becameCell']))
            ->where('state', AiDraftState::Proposed->value)->orderBy('position')->orderBy('id')->get();
        if ($market !== null) {
            // A cell somebody filled since is not offered a draft any more. Cleared again, its draft is there again.
            $written = WaveMatrixCell::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->get()
                ->mapWithKeys(static fn (WaveMatrixCell $c): array => [$c->persona_id.':'.$c->usp_id => true]);
            $drafts = $drafts->reject(static fn (AiDraft $d): bool => $written->has($d->persona_id.':'.$d->usp_id));
        }

        return response()->json(['data' => [
            'run' => $last === null ? null : AiPresenter::run($last),
            'drafts' => $drafts->map(AiPresenter::draft(...))->values()->all(),
            // The USPs (or personas) were changed after these drafts were written; accepting one of the same set is not such a change.
            'changed_since' => $drafts->isNotEmpty() && $drafts->first()?->run->basis_hash !== $this->sections->handler($kind)->basisHash($wave, $market, $this->uspsOf($drafts->first()->run)),
            'approved' => AiSections::approved($wave, $kind, $market?->id),
            'client_sees' => AiSections::clientSees($wave, $kind, $market),
        ]]);
    }

    /** @return list<int> the USPs accepted out of this run */
    private function uspsOf(AiRun $run): array
    {
        return array_values(AiDraft::query()->where('run_id', $run->id)->whereNotNull('became_usp_id')->get()->map(static fn (AiDraft $d): int => (int) $d->became_usp_id)->all());
    }

    /** @param  array{run: AiRun, started: bool}  $out */
    private function asked(array $out): JsonResponse
    {
        $run = $out['run']->refresh()->load('askedBy');

        return response()->json(['data' => ['run' => AiPresenter::run($run), 'started' => $out['started']]], Response::HTTP_ACCEPTED);
    }

    private function market(Wave $wave, string $ulid): WaveMarket
    {
        return WaveMarket::query()->where('wave_id', $wave->id)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return list<string> */
    private function ulids(Request $request): array
    {
        /** @var array{drafts: list<string>} $data */
        $data = Validator::make($request->all(), ['drafts' => ['required', 'array', 'list', 'min:1', 'max:48'], 'drafts.*' => ['required', 'string', 'size:26']])->validate();

        return $data['drafts'];
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
