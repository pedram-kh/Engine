<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Database\Factories;

use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A version of a script. Pass `script_id`; the wave, market, agency and creator follow from the script.
 *
 * @extends Factory<WaveScriptVersion>
 */
final class WaveScriptVersionFactory extends Factory
{
    protected $model = WaveScriptVersion::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'script_id' => fn () => WaveScript::factory()->create()->id,
            'wave_id' => fn (array $a) => self::script($a)->wave_id,
            'agency_id' => fn (array $a) => self::script($a)->agency_id,
            'market_id' => fn (array $a) => self::script($a)->market_id,
            'creator_id' => fn (array $a) => self::script($a)->creator_id,
            'number' => fn (array $a) => (int) WaveScriptVersion::withoutGlobalScopes()->where('script_id', $a['script_id'])->max('number') + 1,
            'script_revision' => fn (array $a) => self::script($a)->revision,
            'content' => ['v' => 1, 'script' => [], 'languages' => ['en'], 'hooks' => [], 'lines' => []],
            'sent_at' => now(),
        ];
    }

    /** @param  array<string, mixed>  $a */
    private static function script(array $a): WaveScript
    {
        return WaveScript::withoutGlobalScopes()->whereKey((int) $a['script_id'])->firstOrFail();
    }
}
