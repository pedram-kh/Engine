<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\WaveEditingSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.1 (plan §1.1, P6, Q10): the editing spec of a wave. Fixed fields: formats from a list (at least one), a length range in seconds
 * (1 to 600, min ≤ max), three short texts (≤ 300) and the days before go-live that edits are due (0 to 365, default 10). Read by every
 * member who may see editing; saved by admin and manager with the revision they saw (row lock under the wave lock). A wave with no row
 * reads the defaults. Changing the days does not move the due dates of jobs that exist (each job keeps its own date, Q7).
 */
final class WaveEditingSpec
{
    /** @return array<string, mixed> */
    public static function present(Wave $wave): array
    {
        $row = WaveEditingSettings::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->first();

        return [
            'aspect_ratios' => $row === null ? ['9:16'] : array_values($row->aspect_ratios),
            'min_seconds' => $row?->min_seconds,
            'max_seconds' => $row?->max_seconds,
            'subtitles' => $row?->subtitles,
            'placement' => $row?->placement,
            'end_card' => $row?->end_card,
            'edits_due_days_before_go_live' => $row->edits_due_days_before_go_live ?? WaveEditingSettings::DEFAULT_DUE_DAYS,
            'revision' => $row->revision ?? 0,
            'choices' => ['aspect_ratios' => WaveEditingSettings::ASPECT_RATIOS],
        ];
    }

    /** @throws EditingRefused */
    public function wave(Agency $agency, string $waveUlid): Wave
    {
        return Wave::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $waveUlid)->whereNull('deleted_at')->first() ?? throw EditingRefused::notFound();
    }

    /**
     * @param  array<string, mixed>  $in  validated input
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function save(Agency $agency, User $actor, string $waveUlid, array $in): array
    {
        EditingAccess::assertManager($actor);
        $wave = $this->wave($agency, $waveUlid);
        $ratios = array_values(array_unique(array_map('strval', (array) $in['aspect_ratios'])));
        $min = $in['min_seconds'] ?? null;
        $max = $in['max_seconds'] ?? null;
        if ($ratios === [] || array_diff($ratios, WaveEditingSettings::ASPECT_RATIOS) !== []) {
            throw new EditingRefused(EditingRefused::INVALID, 'Choose at least one format from the list.', 422, ['field' => 'aspect_ratios']);
        }
        if ($min !== null && $max !== null && (int) $min > (int) $max) {
            throw new EditingRefused(EditingRefused::INVALID, 'The shortest length cannot be longer than the longest.', 422, ['field' => 'min_seconds']);
        }

        return DB::transaction(function () use ($wave, $actor, $in, $ratios, $min, $max): array {
            $locked = StrategyGuard::lockWave($wave);
            $row = WaveEditingSettings::query()->withoutGlobalScopes()->where('wave_id', $locked->id)->lockForUpdate()->first();
            if ((int) $in['revision'] !== ($row->revision ?? 0)) {
                throw new EditingRefused(EditingRefused::STALE, 'The spec changed since you opened it. Reload and try again.', 409, ['revision' => $row->revision ?? 0]);
            }
            $row ??= new WaveEditingSettings(['agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'revision' => 0]);
            $row->fill([
                'aspect_ratios' => $ratios,
                'min_seconds' => $min === null ? null : (int) $min,
                'max_seconds' => $max === null ? null : (int) $max,
                'subtitles' => EditingAssignments::plain($in['subtitles'] ?? null),
                'placement' => EditingAssignments::plain($in['placement'] ?? null),
                'end_card' => EditingAssignments::plain($in['end_card'] ?? null),
                'edits_due_days_before_go_live' => (int) ($in['edits_due_days_before_go_live'] ?? WaveEditingSettings::DEFAULT_DUE_DAYS),
                'updated_by_user_id' => $actor->id,
            ]);
            $row->revision = ($row->revision ?? 0) + 1;
            $row->save();
            Audit::log(action: AuditAction::EditingWaveSettingsSaved, actor: $actor, subject: $row, metadata: ['wave_id' => $locked->id, 'revision' => $row->revision], agencyId: $locked->agency_id);

            return self::present($locked);
        });
    }
}
