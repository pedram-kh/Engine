<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Models\AiUsageMonth;
use Illuminate\Support\Facades\DB;

/**
 * The money of AI runs (PL-9.1, plan §4). Every method must be called INSIDE a transaction.
 *
 * Before a run starts, its highest possible cost is SET ASIDE; when it ends, the real cost takes its place. Both happen under the same two
 * row locks, always in this order: the platform's row of the month, then the agency's. Two runs at the same second are therefore judged one
 * after the other and cannot pass a limit together.
 *
 * LOCK ORDER of the whole module, never another: the wave's row, the run's row, the platform's month, the agency's month.
 *
 * A run that did not give drafts does not count against the agency, but it counts against the platform: the provider may still bill it.
 */
final class AiLedger
{
    public function __construct(private readonly AiLimits $limits) {}

    /** Months are counted in UTC. */
    public static function month(): string
    {
        return now()->utc()->format('Y-m');
    }

    /**
     * @param  int  $needed  the highest possible cost of ONE attempt, in micros
     * @param  int  $wanted  what is kept back if there is room (enough for a second attempt); at least `$needed`
     * @return array{month: string, micros: int}
     *
     * @throws AiRefused
     */
    public function setAside(int $agencyId, int $needed, int $wanted): array
    {
        $month = self::month();
        [$platform, $agency] = $this->lock($month, $agencyId);

        // Read AFTER the locks, so the run is judged by the limits that hold now.
        $limits = $this->limits->for($agencyId);
        if ($limits['platform'] === null || $limits['agency'] === null || $limits['run'] === null) {
            throw AiRefused::noLimit();
        }
        if ($needed > $limits['run']) {
            throw AiRefused::runTooExpensive();
        }
        if ($platform->used() + $needed > $limits['platform']) {
            throw AiRefused::budgetUsed('platform_month_used');
        }
        if ($agency->used() + $needed > $limits['agency']) {
            throw AiRefused::budgetUsed('agency_month_used');
        }
        $micros = min(max($wanted, $needed), $limits['run'], $limits['platform'] - $platform->used(), $limits['agency'] - $agency->used());

        $platform->update(['reserved_micros' => $platform->reserved_micros + $micros]);
        $agency->update(['reserved_micros' => $agency->reserved_micros + $micros]);

        return ['month' => $month, 'micros' => $micros];
    }

    /** The real cost takes the place of what was set aside, in the month the run was asked in. Call once per run, when it ends. */
    public function settle(AiRun $run, int $costMicros, bool $agencyPays): void
    {
        if ($run->usage_month === null) {
            return;   // refused before anything was set aside
        }
        [$platform, $agency] = $this->lock($run->usage_month, $run->agency_id);
        $platform->update([
            'reserved_micros' => max(0, $platform->reserved_micros - $run->set_aside_micros),
            'spent_micros' => $platform->spent_micros + $costMicros,
        ]);
        $agency->update([
            'reserved_micros' => max(0, $agency->reserved_micros - $run->set_aside_micros),
            'spent_micros' => $agency->spent_micros + ($agencyPays ? $costMicros : 0),
        ]);
    }

    /**
     * What a page shows. Reads only, no lock.
     *
     * @return array{limit_set: bool, agency_used: int, agency_limit: int|null, percent: int, used_up: bool}
     */
    public function overview(int $agencyId): array
    {
        $limits = $this->limits->for($agencyId);
        $month = self::month();
        $platform = AiUsageMonth::query()->where('month', $month)->whereNull('agency_id')->first()?->used() ?? 0;
        $agency = AiUsageMonth::query()->where('month', $month)->where('agency_id', $agencyId)->first()?->used() ?? 0;
        $set = $limits['platform'] !== null && $limits['agency'] !== null && $limits['run'] !== null;
        $share = static fn (int $used, ?int $limit): int => $limit === null ? 0 : ($limit === 0 ? 100 : min(100, (int) floor($used * 100 / $limit)));
        $percent = max($share($platform, $limits['platform']), $share($agency, $limits['agency']));

        return ['limit_set' => $set, 'agency_used' => $agency, 'agency_limit' => $limits['agency'], 'percent' => $percent, 'used_up' => $set && $percent >= 100];
    }

    /** @return array{AiUsageMonth, AiUsageMonth} the platform's row, then the agency's, both locked */
    private function lock(string $month, int $agencyId): array
    {
        return [$this->row($month, null), $this->row($month, $agencyId)];
    }

    private function row(string $month, ?int $agencyId): AiUsageMonth
    {
        // Made if it is not there (the unique indexes let only one of two callers make it), then locked.
        DB::table('ai_usage_months')->insertOrIgnore(['month' => $month, 'agency_id' => $agencyId, 'created_at' => now(), 'updated_at' => now()]);

        return AiUsageMonth::query()->where('month', $month)
            ->when($agencyId === null, static fn ($q) => $q->whereNull('agency_id'), static fn ($q) => $q->where('agency_id', $agencyId))
            ->lockForUpdate()->firstOrFail();
    }
}
