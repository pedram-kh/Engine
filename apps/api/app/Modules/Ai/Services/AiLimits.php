<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Enums\AiLimitScope;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiLimitChange;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The spending limits (PL-9.1, ruling Q2). NO AMOUNT STANDS IN THE CODE OR IN A CONFIGURATION FILE: a platform admin sets each one with a
 * reason, and every change is written to `ai_limit_changes` and to the audit log in the same transaction. A limit that was never set is
 * null, and the ledger then refuses every run.
 */
final class AiLimits
{
    /**
     * What holds for one agency now. Null = never set.
     *
     * @return array{platform: int|null, agency: int|null, run: int|null}
     */
    public function for(int $agencyId): array
    {
        $platform = $default = $own = $run = null;
        foreach (AiLimit::query()->whereNull('agency_id')->orWhere('agency_id', $agencyId)->get() as $l) {
            match ($l->scope) {
                AiLimitScope::Platform => $platform = $l->amount_micros,
                AiLimitScope::AgencyDefault => $default = $l->amount_micros,
                AiLimitScope::Agency => $own = $l->amount_micros,
                AiLimitScope::Run => $run = $l->amount_micros,
            };
        }

        return ['platform' => $platform, 'agency' => $own ?? $default, 'run' => $run];
    }

    /** True when a run can be judged at all: the platform's amount, the agency's (its own or the default) and the amount per run. */
    public function complete(int $agencyId): bool
    {
        return ! in_array(null, $this->for($agencyId), true);
    }

    public function set(AiLimitScope $scope, ?Agency $agency, int $micros, User $admin, string $reason): AiLimit
    {
        // Two admins setting the same limit for the FIRST time at once: the unique index refuses the second, which then finds the row.
        return self::retryOnClash(fn (): AiLimit => DB::transaction(function () use ($scope, $agency, $micros, $admin, $reason): AiLimit {
            $limit = $this->locked($scope, $agency);
            $old = $limit?->amount_micros;
            $limit ??= new AiLimit(['scope' => $scope, 'agency_id' => $agency?->id]);
            $limit->fill(['amount_micros' => $micros, 'set_by_user_id' => $admin->id])->save();
            $this->record(AuditAction::AiLimitSet, $scope, $agency, $old, $micros, $admin, $reason);

            return $limit;
        }));
    }

    /** Only one agency's own amount can be taken away; the default then holds for it again. */
    public function removeOwn(Agency $agency, User $admin, string $reason): void
    {
        DB::transaction(function () use ($agency, $admin, $reason): void {
            $limit = $this->locked(AiLimitScope::Agency, $agency) ?? throw AiRefused::limitNotSet();
            $old = $limit->amount_micros;
            $limit->delete();
            $this->record(AuditAction::AiLimitRemoved, AiLimitScope::Agency, $agency, $old, null, $admin, $reason);
        });
    }

    /** @param  Closure(): AiLimit  $attempt */
    private static function retryOnClash(Closure $attempt): AiLimit
    {
        try {
            return $attempt();
        } catch (UniqueConstraintViolationException) {
            return $attempt();
        }
    }

    private function locked(AiLimitScope $scope, ?Agency $agency): ?AiLimit
    {
        return AiLimit::query()->where('scope', $scope->value)
            ->when($agency === null, static fn ($q) => $q->whereNull('agency_id'), static fn ($q) => $q->where('agency_id', $agency?->id))
            ->lockForUpdate()->first();
    }

    private function record(AuditAction $action, AiLimitScope $scope, ?Agency $agency, ?int $old, ?int $new, User $admin, string $reason): void
    {
        AiLimitChange::query()->create([
            'scope' => $scope, 'agency_id' => $agency?->id, 'old_micros' => $old, 'new_micros' => $new, 'reason' => $reason, 'changed_by_user_id' => $admin->id,
        ]);
        // Literal keys on purpose (AuditPayloadKeysGuardTest reads them statically): a word, two amounts, an id. The reason is the audit's own column.
        Audit::log(
            action: $action,
            actor: $admin,
            subject: $agency,
            reason: $reason,
            metadata: ['limit_scope' => $scope->value, 'old_micros' => $old, 'new_micros' => $new],
            agencyId: $agency?->id,
        );
    }
}
