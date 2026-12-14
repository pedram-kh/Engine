<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use BackedEnum;
use Illuminate\Database\Eloquent\Collection;

/** Reading the live texts a draft is written from, and preparing them for sending. Reads only. */
final class Fields
{
    /** @return Collection<int, WaveUsp> */
    public static function usps(Wave $wave): Collection
    {
        return WaveUsp::query()->where('wave_id', $wave->id)->orderBy('position')->orderBy('id')->get();
    }

    /** @return Collection<int, WavePersona> */
    public static function personas(Wave $wave, WaveMarket $market): Collection
    {
        return WavePersona::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->orderBy('slot')->orderBy('id')->get();
    }

    /**
     * Blanks every text, drops what is empty, and counts characters per field.
     *
     * @param  array<string, mixed>  $values  field => a text or a list of texts (nested lists allowed)
     * @return array{array<string, mixed>, array<string, int>}
     */
    public static function prepare(array $values): array
    {
        $data = [];
        $sizes = [];
        foreach ($values as $field => $value) {
            $chars = 0;
            $clean = self::blanked($value, $chars);
            if ($chars > 0) {
                $data[$field] = $clean;
                $sizes[$field] = $chars;
            }
        }

        return [$data, $sizes];
    }

    /**
     * The listed fields of one USP, persona, concept or script, blanked; empty ones are left out. Their characters are added to `$sizes` under `$prefix`.
     *
     * @param  list<string>  $fields
     * @param  array<string, int>  $sizes
     * @return array<string, mixed>
     */
    public static function row(WaveConcept|WavePersona|WaveScript|WaveUsp $row, array $fields, string $prefix, array &$sizes): array
    {
        $out = [];
        foreach ($fields as $field) {
            $chars = 0;
            $value = $row->getAttribute($field);
            $value = self::blanked($value instanceof BackedEnum ? (string) $value->value : $value, $chars);
            if ($chars > 0) {
                $out[$field] = $value;
                $sizes[$prefix.'.'.$field] = ($sizes[$prefix.'.'.$field] ?? 0) + $chars;
            }
        }

        return $out;
    }

    /** Blanks a text, or every text inside a list, and adds up the characters. */
    public static function blanked(mixed $value, int &$chars): mixed
    {
        if (is_string($value)) {
            $text = OutgoingText::blank(trim($value));
            $chars += mb_strlen($text);

            return $text;
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = self::blanked($v, $chars);
            }

            return $value;
        }

        return null;
    }

    /**
     * @param  Collection<int, WaveUsp>  $usps
     * @param  Collection<int, WavePersona>|null  $personas
     */
    public static function hash(Collection $usps, ?Collection $personas = null): string
    {
        return hash('sha256', (string) json_encode([
            $usps->map(static fn (WaveUsp $u): array => [$u->ulid, ...array_map(static fn (string $f): mixed => $u->getAttribute($f), SentFields::USPS)])->values()->all(),
            $personas?->map(static fn (WavePersona $p): array => [$p->ulid, ...array_map(static fn (string $f): mixed => $p->getAttribute($f), SentFields::PERSONAS)])->values()->all(),
        ]));
    }
}
