<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use App\Modules\Strategy\Enums\ConceptOrigin;
use App\Modules\Strategy\Enums\ConceptStatus;
use App\Modules\Strategy\Enums\PersonaPronoun;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Waves\Models\WaveMarket;

/**
 * The concept a seeded script names (staging walk, part 2: no concept, no script): one the market has already, the creator's persona's
 * first, as the picker lists them; else a new one, for the creator's persona or the market's first.
 */
final class SeedConcept
{
    /** The title of a concept made here. The seeders that put concepts forward to the client leave it out. */
    public const string TITLE = 'Dinner in ten minutes';

    public static function for(WaveCreator $slot): WaveConcept
    {
        $there = WaveConcept::withoutGlobalScopes()->where('wave_id', $slot->wave_id)->where('market_id', $slot->market_id)->orderBy('position')->orderBy('id')->get();
        $found = $there->firstWhere('persona_id', $slot->persona_id) ?? $there->first();
        if ($found !== null) {
            return $found;
        }
        $persona = WavePersona::withoutGlobalScopes()->where('wave_id', $slot->wave_id)->where('market_id', $slot->market_id)
            ->when($slot->persona_id !== null, static fn ($q) => $q->whereKey($slot->persona_id))->orderBy('slot')->orderBy('id')->first()
            // Plain values, no factory: the staging seed must not need Faker.
            ?? WavePersona::query()->create([
                'agency_id' => $slot->agency_id, 'wave_id' => $slot->wave_id, 'market_id' => $slot->market_id, 'slot' => 1,
                'code' => (string) WaveMarket::withoutGlobalScopes()->whereKey($slot->market_id)->value('code').'1',
                'title' => 'The Busy Parent', 'name' => 'Zuzana', 'pronoun' => PersonaPronoun::They,
            ]);

        return WaveConcept::query()->create([
            'agency_id' => $slot->agency_id, 'wave_id' => $slot->wave_id, 'market_id' => $slot->market_id, 'persona_id' => $persona->id, 'position' => 1,
            'title' => self::TITLE, 'angle' => 'The evening that is saved', 'primary_message' => 'A warm dinner without the shopping',
            'hook' => 'It is six and the fridge is empty', 'format_visual' => 'Handheld, one kitchen, daylight', 'hypothesis' => 'Time beats price for this persona',
            'status' => ConceptStatus::Awaiting, 'origin' => ConceptOrigin::Manual,
        ]);
    }
}
