<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Models\WaveClientConcept;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptVersion;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;

/**
 * The one concept of a script (staging walk, part 2): which concept a script may name, what of it is frozen with a sent version, what
 * the agency reads, and whether the client HAS it. Every reader takes its fields from here by name, never a whole row.
 */
final class ScriptConcept
{
    /** The key in a sent version's content. BESIDE `brief`, never in it: the creator is given the whole `brief`. */
    public const string KEY = 'concept';

    /**
     * A concept of the script's own market, or a refusal. One refusal for "not there", "another market", "another wave" and "another
     * agency": the answer never says which. Call inside the wave's transaction (deleting a concept takes the same lock).
     */
    public static function pick(Wave $locked, int $marketId, ?string $ulid): WaveConcept
    {
        if ($ulid === null || $ulid === '') {
            throw StrategyRuleViolation::scriptConceptRequired();
        }

        return WaveConcept::query()->where('wave_id', $locked->id)->where('market_id', $marketId)->where('ulid', $ulid)->first()
            ?? throw StrategyRuleViolation::scriptConceptInvalid();
    }

    /** How many scripts name this concept, archived ones too: they can come back. */
    public static function scriptsOf(WaveConcept $concept): int
    {
        return WaveScript::query()->where('concept_id', $concept->id)->count();
    }

    /**
     * What a SENT version keeps. Only what one of its readers may see: the creator reads title, angle and format/visual, the client reads
     * nothing of this but the id (to find the copy the client has). Never the hypothesis, the funnel stage, comments or pictures.
     *
     * @return array{id: string, title: string, angle: string|null, format_visual: string|null}|null
     */
    public static function frozen(WaveScript $script): ?array
    {
        $c = self::of($script);

        return $c === null ? null : ['id' => $c->ulid, 'title' => $c->title, 'angle' => $c->angle, 'format_visual' => $c->format_visual];
    }

    /**
     * For the agency's Brief. `with_client`: whether the client has this concept (the send step warns when not; it never blocks).
     *
     * @return array<string, mixed>|null
     */
    public static function forAgency(WaveScript $script): ?array
    {
        $c = self::of($script);

        return $c === null ? null : [
            'id' => $c->ulid,
            'number' => $c->position,
            'title' => $c->title,
            'status' => $c->status->value,
            'angle' => $c->angle,
            'hook' => $c->hook,
            'primary_message' => $c->primary_message,
            'with_client' => self::clientCopy($c) !== null,
        ];
    }

    /**
     * For the creator: "The idea". Three fields by name; null for a version from before concepts.
     *
     * @param  array<string, mixed>  $content  of a sent version
     * @return array{title: string, angle: string|null, format_visual: string|null}|null
     */
    public static function forCreator(array $content): ?array
    {
        $c = $content[self::KEY] ?? null;

        return ! is_array($c) ? null : ['title' => (string) ($c['title'] ?? ''), 'angle' => $c['angle'] ?? null, 'format_visual' => $c['format_visual'] ?? null];
    }

    /**
     * For the client: the title of the copy the client HAS, and the id to open it. Null, so neither title nor id, when the client does not
     * have this concept (Pedram, 2026-12-21): never the agency's working title, not even the one frozen with the script.
     *
     * @param  array<string, mixed>  $content  of a sent version
     * @return array{id: string, title: string}|null
     */
    public static function forClient(WaveScript $script, array $content): ?array
    {
        $ulid = is_array($content[self::KEY] ?? null) ? (string) ($content[self::KEY]['id'] ?? '') : '';
        $concept = $ulid === '' ? null : WaveConcept::query()->where('wave_id', $script->wave_id)->where('market_id', $script->market_id)->where('ulid', $ulid)->first();
        $copy = $concept === null ? null : self::clientCopy($concept);

        return $concept === null || $copy === null ? null : ['id' => $concept->ulid, 'title' => (string) ($copy->content['title'] ?? '')];
    }

    /**
     * The copy of the concept that the client has: the newest one, while the concept is put forward AND the market's Concepts are shared.
     * A copy alone is not enough: one is made when the agency records an answer for the client, or puts a concept forward in a section
     * that is still switched off, and the client has read neither.
     */
    public static function clientCopy(WaveConcept $concept): ?WaveConceptVersion
    {
        $shared = WaveClientConcept::query()->where('concept_id', $concept->id)->exists()
            && WaveClientShare::query()->where('wave_id', $concept->wave_id)->where('market_id', $concept->market_id)->where('section', ShareSection::Concepts->value)->exists();

        return $shared ? ConceptVersions::latest($concept) : null;
    }

    private static function of(WaveScript $script): ?WaveConcept
    {
        return $script->concept_id === null ? null : WaveConcept::query()->where('wave_id', $script->wave_id)->find($script->concept_id);
    }
}
