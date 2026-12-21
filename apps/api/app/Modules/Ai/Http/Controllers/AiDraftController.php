<?php

declare(strict_types=1);

namespace App\Modules\Ai\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Drafting\Asked;
use App\Modules\Ai\Drafting\Languages;
use App\Modules\Ai\Drafting\Place;
use App\Modules\Ai\Drafting\ProductLine;
use App\Modules\Ai\Drafting\ScriptDrafts;
use App\Modules\Ai\Drafting\TranslationDrafts;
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
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ScriptLanguages;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Strategy\StrategyLimits;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * AI drafts for the agency (PL-9.1 and 9.2). Order in every action: flag (404), brand and wave (404), policy, validation, service. Admin, manager and
 * staff (ruling Q4): the same people who may write a USP by hand. An editor is refused by the editor's wall before any of this; a client and a
 * creator have no agency role. A run is asked and then read again and again by the page; the answer never comes in the same request.
 */
final class AiDraftController
{
    use ResolvesStrategyRoute;

    private const SCRIPT_RULES = ['concept' => ['required', 'string', 'size:26'], 'product' => ['sometimes', 'nullable', 'string', 'max:'.StrategyLimits::CONCEPT_PRODUCT]];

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
        return $this->guarded($request, $agency, $brand, $wave, 'view', fn (Wave $w): JsonResponse => $this->page(AiKind::Usps, $w, new Place));
    }

    public function askUsps(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', function (Wave $w) use ($request, $brand): JsonResponse {
            /** @var array{file?: string|null} $data */
            $data = Validator::make($request->all(), ['file' => ['sometimes', 'nullable', 'string', 'size:26']])->validate();
            $file = ($data['file'] ?? null) === null ? null : BrandFile::query()->where('brand_id', $brand->id)->where('ulid', $data['file'])->firstOrFail();

            return $this->asked($this->runs->ask(AiKind::Usps, $brand, $w, new Place, new Asked(hasFile: $file !== null), $this->actor($request), $file));
        });
    }

    public function matrix(Request $request, Agency $agency, Brand $brand, string $wave, string $market): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', fn (Wave $w): JsonResponse => $this->page(AiKind::Matrix, $w, new Place($this->market($w, $market))));
    }

    public function askMatrix(Request $request, Agency $agency, Brand $brand, string $wave, string $market): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', fn (Wave $w): JsonResponse => $this->asked(
            $this->runs->ask(AiKind::Matrix, $brand, $w, new Place($this->market($w, $market)), new Asked, $this->actor($request)),
        ));
    }

    public function concepts(Request $request, Agency $agency, Brand $brand, string $wave, string $market): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', fn (Wave $w): JsonResponse => $this->page(AiKind::Concepts, $w, new Place($this->market($w, $market))));
    }

    public function askConcepts(Request $request, Agency $agency, Brand $brand, string $wave, string $market): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', fn (Wave $w): JsonResponse => $this->asked(
            $this->runs->ask(AiKind::Concepts, $brand, $w, new Place($this->market($w, $market)), new Asked, $this->actor($request)),
        ));
    }

    /** A NEW script for a creator's place. */
    public function newScript(Request $request, Agency $agency, Brand $brand, string $wave, string $creator): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', fn (Wave $w): JsonResponse => $this->page(
            AiKind::Scripts, $w, $this->slot($w, $creator), ['product' => ProductLine::ofBrand($brand)],
        ), AiKind::Scripts);
    }

    public function askNewScript(Request $request, Agency $agency, Brand $brand, string $wave, string $creator): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', function (Wave $w) use ($request, $brand, $creator): JsonResponse {
            $place = $this->slot($w, $creator);
            /** @var array{concept: string, product?: string|null, duration_seconds?: int} $data */
            $data = Validator::make($request->all(), self::SCRIPT_RULES + ['duration_seconds' => ['sometimes', 'integer', Rule::in(StrategyLimits::SCRIPT_DURATIONS)]])->validate();
            $asked = new Asked($this->concept($w, $place, $data['concept']), $data['product'] ?? null, seconds: (int) ($data['duration_seconds'] ?? StrategyLimits::SCRIPT_DURATION_DEFAULT));

            return $this->asked($this->runs->ask(AiKind::Scripts, $brand, $w, $place, $asked, $this->actor($request)));
        }, AiKind::Scripts);
    }

    /** The empty parts of a script that exists. */
    public function script(Request $request, Agency $agency, Brand $brand, string $wave, string $script): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', function (Wave $w) use ($brand, $script): JsonResponse {
            $place = $this->scriptPlace($w, $script);

            // `open`: the empty hooks and lines a draft can be asked for, so that the page offers what the server takes.
            return $this->page(AiKind::Scripts, $w, $place, ['product' => ProductLine::ofBrand($brand), 'open' => ScriptDrafts::openPlaces($place->script)]);
        }, AiKind::Scripts);
    }

    public function askScript(Request $request, Agency $agency, Brand $brand, string $wave, string $script): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', function (Wave $w) use ($request, $brand, $script): JsonResponse {
            $place = $this->scriptPlace($w, $script);
            // The script names its concept: that one is used, whatever is sent. Only a script from before concepts is asked for one.
            $own = $place->script?->concept_id === null ? null : WaveConcept::query()->where('wave_id', $w->id)->find($place->script->concept_id);
            /** @var array{concept?: string, product?: string|null} $data */
            $data = Validator::make($request->all(), $own === null ? self::SCRIPT_RULES : ['product' => self::SCRIPT_RULES['product']])->validate();
            $concept = $own ?? $this->concept($w, $place, (string) ($data['concept'] ?? ''));

            return $this->asked($this->runs->ask(AiKind::Scripts, $brand, $w, $place, new Asked($concept, $data['product'] ?? null), $this->actor($request)));
        }, AiKind::Scripts);
    }

    public function translation(Request $request, Agency $agency, Brand $brand, string $wave, string $script, string $language): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', function (Wave $w) use ($brand, $script, $language): JsonResponse {
            $place = $this->scriptPlace($w, $script, $language);

            return $this->page(AiKind::Translation, $w, $place, [
                'product' => ProductLine::ofBrand($brand),
                'language' => ['code' => $language, 'offered' => Languages::offers($language), 'weak' => in_array($language, Languages::WEAK, true)],
                // `empty`: what "AI draft" is asked for; `again` (ruling D2): AI text nobody touched. What a person wrote is in neither.
                'open' => $place->script === null ? ['empty' => [], 'again' => []] : TranslationDrafts::openFields($place->script, $language),
            ]);
        }, AiKind::Translation);
    }

    public function askTranslation(Request $request, Agency $agency, Brand $brand, string $wave, string $script, string $language): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', function (Wave $w) use ($request, $brand, $script, $language): JsonResponse {
            $place = $this->scriptPlace($w, $script, $language);
            // Ruling T1: the creator's profile holds no gender, so the person who asks always says it, or says that it is not said.
            /** @var array{speaker: string, product?: string|null, again?: bool} $data */
            $data = Validator::make($request->all(), [
                'speaker' => ['required', 'string', Rule::in(Asked::SPEAKERS)], 'product' => self::SCRIPT_RULES['product'], 'again' => ['sometimes', 'boolean:strict'],
            ])->validate();
            $asked = new Asked(product: $data['product'] ?? null, speaker: $data['speaker'], again: $data['again'] ?? false);

            return $this->asked($this->runs->ask(AiKind::Translation, $brand, $w, $place, $asked, $this->actor($request)));
        }, AiKind::Translation);
    }

    public function run(Request $request, Agency $agency, Brand $brand, string $wave, string $run): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'view', static function (Wave $w) use ($run): JsonResponse {
            $found = AiRun::query()->with(['askedBy', 'concept'])->where('wave_id', $w->id)->where('ulid', $run)->firstOrFail();
            abort_unless($found->kind->isOn(), Response::HTTP_NOT_FOUND);

            return response()->json(['data' => AiPresenter::run($found)]);
        });
    }

    public function edit(Request $request, Agency $agency, Brand $brand, string $wave, string $draft): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'update', fn (Wave $w): JsonResponse => response()->json([
            'data' => $this->draft($this->decisions->edit($brand, $w, $draft, $request->all())),
        ]));
    }

    public function accept(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'create', fn (Wave $w): JsonResponse => response()->json([
            'data' => $this->decisions->accept($brand, $w, $this->actor($request), $this->ulids($request))->map($this->draft(...))->values()->all(),
        ]));
    }

    public function throwAway(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        return $this->guarded($request, $agency, $brand, $wave, 'update', fn (Wave $w): JsonResponse => response()->json([
            'data' => $this->decisions->throwAway($brand, $w, $this->actor($request), $this->ulids($request))->map($this->draft(...))->values()->all(),
        ]));
    }

    /** @param  Closure(Wave): JsonResponse  $action */
    private function guarded(Request $request, Agency $agency, Brand $brand, string $wave, string $ability, Closure $action, ?AiKind $kind = null): JsonResponse
    {
        if (! AiEnabled::active() || ($kind !== null && ! $kind->isOn())) {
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

    /** @param  array<string, mixed>  $more  what a page of this kind needs besides */
    private function page(AiKind $kind, Wave $wave, Place $place, array $more = []): JsonResponse
    {
        $last = $place->only(AiRun::query()->with(['askedBy', 'concept']))->where('wave_id', $wave->id)->where('kind', $kind->value)->orderByDesc('id')->first();
        $drafts = $place->only(AiDraft::query()->with(['run', 'usp', 'persona', 'becameUsp', 'becameCell', 'becameConcept', 'becameScript']))
            ->where('wave_id', $wave->id)->where('kind', $kind->value)
            ->where('state', AiDraftState::Proposed->value)->orderBy('position')->orderBy('id')->get();
        if ($kind === AiKind::Matrix) {
            // A cell somebody filled since is not offered a draft any more. Cleared again, its draft is there again.
            $written = WaveMatrixCell::query()->where('wave_id', $wave->id)->where('market_id', $place->market?->id)->get()
                ->mapWithKeys(static fn (WaveMatrixCell $c): array => [$c->persona_id.':'.$c->usp_id => true]);
            $drafts = $drafts->reject(static fn (AiDraft $d): bool => $written->has($d->persona_id.':'.$d->usp_id));
        }

        $basis = $drafts->first()?->run;

        return response()->json(['data' => [
            'run' => $last === null ? null : AiPresenter::run($last),
            'drafts' => $drafts->map($this->draft(...))->values()->all(),
            // What these drafts were written from was changed after they were written; accepting one of the same set is not such a change.
            'changed_since' => $basis !== null && $basis->basis_hash !== $this->sections->handler($kind)->basisNow($wave, $place, $basis),
            'approved' => AiSections::approved($wave, $kind, $place),
            'client_sees' => AiSections::clientSees($wave, $kind, $place),
            // The code a question for a draft would be refused with here, whatever the budget says; null when one can be asked.
            'closed' => AiSections::closed($wave, $kind, $place)?->errorCode,
        ] + $more]);
    }

    /** @return array<string, mixed> */
    private function draft(AiDraft $draft): array
    {
        return AiPresenter::draft($draft, $draft->state === AiDraftState::Proposed && $draft->kind !== AiKind::Matrix ? $this->sections->handler($draft->kind)->taken($draft) : []);
    }

    /** @param  array{run: AiRun, started: bool}  $out */
    private function asked(array $out): JsonResponse
    {
        $run = $out['run']->refresh()->load(['askedBy', 'concept']);

        return response()->json(['data' => ['run' => AiPresenter::run($run), 'started' => $out['started']]], Response::HTTP_ACCEPTED);
    }

    private function market(Wave $wave, string $ulid): WaveMarket
    {
        return WaveMarket::query()->where('wave_id', $wave->id)->where('ulid', $ulid)->firstOrFail();
    }

    private function slot(Wave $wave, string $ulid): Place
    {
        $slot = WaveCreator::query()->where('wave_id', $wave->id)->where('ulid', $ulid)->firstOrFail();

        return new Place(WaveMarket::query()->findOrFail($slot->market_id), $slot);
    }

    /** A live script of this wave: an archived one is a 404, as everywhere. The language must be one of its market. */
    private function scriptPlace(Wave $wave, string $ulid, ?string $language = null): Place
    {
        $script = WaveScript::query()->where('wave_id', $wave->id)->where('ulid', $ulid)->whereNull('archived_at')->whereNotNull('wave_creator_id')->firstOrFail();
        if ($language !== null && ! in_array($language, ScriptLanguages::localOf($script->market_id), true)) {
            throw StrategyRuleViolation::scriptLanguageNotInMarket($language);
        }

        return new Place(WaveMarket::query()->findOrFail($script->market_id), WaveCreator::query()->findOrFail($script->wave_creator_id), $script, $language);
    }

    /** A concept of the same market: another one's is a 404. */
    private function concept(Wave $wave, Place $place, string $ulid): WaveConcept
    {
        return WaveConcept::query()->where('wave_id', $wave->id)->where('market_id', $place->market?->id)->where('ulid', $ulid)->firstOrFail();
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
