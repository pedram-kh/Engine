<?php

declare(strict_types=1);

namespace App\Modules\Ai\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Enums\AiLimitScope;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiLimitChange;
use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Services\AiLedger;
use App\Modules\Ai\Services\AiLimits;
use App\Modules\Ai\Services\AiMoney;
use App\Modules\Ai\Services\AiRefused;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The AI spending limits for the platform admin (PL-9.1, ruling Q2).
 *
 *   GET    /api/v1/admin/ai-limits
 *   PUT    /api/v1/admin/ai-limits                     one limit, with a reason
 *   DELETE /api/v1/admin/ai-limits/agencies/{agency}   an agency's own amount, with a reason
 *
 * Order: flag (404), platform admin (403), validation. Cross-tenant by design (docs/security/tenancy.md §4). No amount is suggested here: the
 * form may show suggestions, this answers only what was set.
 */
final class AdminAiLimitController
{
    /** A stop for a slip of the keyboard (one million US dollars), not a limit. */
    private const TYPO_CENTS = 100_000_000;

    public function __construct(private readonly AiLimits $limits, private readonly AiProvider $provider) {}

    public function index(Request $request): JsonResponse
    {
        if ($no = $this->refused($request)) {
            return $no;
        }

        $month = AiLedger::month();
        $usage = AiUsageMonth::query()->where('month', $month)->get();
        $set = AiLimit::query()->get();
        $own = $set->whereNotNull('agency_id')->keyBy('agency_id');
        $used = $usage->whereNotNull('agency_id')->keyBy('agency_id');
        $agencies = Agency::query()->withTrashed()->whereIn('id', $own->keys()->merge($used->keys())->unique()->all())->orderBy('name')->orderBy('id')->get();
        $platform = $usage->firstWhere('agency_id', null);
        $cents = static fn (?AiLimit $l): ?int => $l === null ? null : intdiv($l->amount_micros, AiMoney::MICROS_PER_CENT);
        $changes = AiLimitChange::query()->with('changedBy')->orderByDesc('id')->limit(50)->get();
        $names = Agency::query()->withTrashed()->whereIn('id', $changes->pluck('agency_id')->filter()->unique()->all())->get()->keyBy('id');

        return response()->json(['data' => [
            'month' => $month,
            'provider' => ['name' => $this->provider->name(), 'model' => $this->provider->model(), 'not_ready' => $this->provider->unavailable()],
            'limits' => [
                'platform_cents' => $cents($set->firstWhere('scope', AiLimitScope::Platform)),
                'agency_default_cents' => $cents($set->firstWhere('scope', AiLimitScope::AgencyDefault)),
                'run_cents' => $cents($set->firstWhere('scope', AiLimitScope::Run)),
            ],
            'used_cents' => AiMoney::toCents($platform?->used() ?? 0),
            'agencies' => $agencies->map(static fn (Agency $a): array => [
                'id' => $a->ulid, 'name' => $a->name, 'own_cents' => $cents($own->get($a->id)), 'used_cents' => AiMoney::toCents($used->get($a->id)?->used() ?? 0),
            ])->values()->all(),
            'changes' => $changes->map(static fn (AiLimitChange $c): array => [
                'id' => $c->ulid, 'scope' => $c->scope->value, 'agency' => $c->agency_id === null ? null : $names->get($c->agency_id)?->name,
                'old_cents' => $c->old_micros === null ? null : intdiv($c->old_micros, AiMoney::MICROS_PER_CENT),
                'new_cents' => $c->new_micros === null ? null : intdiv($c->new_micros, AiMoney::MICROS_PER_CENT),
                'reason' => $c->reason, 'changed_by' => $c->changedBy?->name, 'changed_at' => $c->created_at->toIso8601String(),
            ])->values()->all(),
        ]]);
    }

    public function set(Request $request): JsonResponse
    {
        if ($no = $this->refused($request)) {
            return $no;
        }

        /** @var array{scope: string, agency?: string|null, amount_cents: int, reason: string} $data */
        $data = Validator::make($this->trimmed($request), [
            'scope' => ['required', 'string', Rule::enum(AiLimitScope::class)],
            'agency' => ['required_if:scope,agency', 'prohibited_unless:scope,agency', 'string', 'size:26'],
            // A whole number, not a text that looks like one: an amount of money is never guessed.
            'amount_cents' => ['bail', 'required', static fn (string $a, mixed $v, Closure $fail) => is_int($v) ? null : $fail('The amount must be a whole number of cents.'), 'integer', 'min:0', 'max:'.self::TYPO_CENTS],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ])->validate();
        $agency = isset($data['agency']) ? Agency::query()->where('ulid', $data['agency'])->firstOrFail() : null;
        $this->limits->set(AiLimitScope::from($data['scope']), $agency, AiMoney::fromCents($data['amount_cents']), $this->admin($request), $data['reason']);

        return $this->index($request);
    }

    public function removeOwn(Request $request, string $agency): JsonResponse
    {
        if ($no = $this->refused($request)) {
            return $no;
        }

        /** @var array{reason: string} $data */
        $data = Validator::make($this->trimmed($request), ['reason' => ['required', 'string', 'min:10', 'max:2000']])->validate();
        $model = Agency::query()->withTrashed()->where('ulid', $agency)->firstOrFail();
        try {
            $this->limits->removeOwn($model, $this->admin($request), $data['reason']);
        } catch (AiRefused $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage());
        }

        return $this->index($request);
    }

    private function refused(Request $request): ?JsonResponse
    {
        if (! AiEnabled::active()) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }
        abort_unless($this->admin($request)->type === UserType::PlatformAdmin, Response::HTTP_FORBIDDEN);

        return null;
    }

    private function admin(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @return array<string, mixed> */
    private function trimmed(Request $request): array
    {
        $input = $request->all();
        if (is_string($input['reason'] ?? null)) {
            $input['reason'] = trim($input['reason']);
        }

        return $input;
    }
}
