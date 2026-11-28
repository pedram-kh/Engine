<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Database\Factories;

use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A decision on a version. Pass `version_id`; the wave, script and agency follow from the version.
 *
 * @extends Factory<WaveScriptDecision>
 */
final class WaveScriptDecisionFactory extends Factory
{
    protected $model = WaveScriptDecision::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'version_id' => fn () => WaveScriptVersion::factory()->create()->id,
            'script_id' => fn (array $a) => self::version($a)->script_id,
            'wave_id' => fn (array $a) => self::version($a)->wave_id,
            'agency_id' => fn (array $a) => self::version($a)->agency_id,
            'status' => 'approved',
            'client_name' => 'Client contact',
            'note' => null,
            'comment' => null,
            'source' => 'agency',
            'recorded_at' => now(),
        ];
    }

    /** @param  array<string, mixed>  $a */
    private static function version(array $a): WaveScriptVersion
    {
        return WaveScriptVersion::withoutGlobalScopes()->whereKey((int) $a['version_id'])->firstOrFail();
    }
}
