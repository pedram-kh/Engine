<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Provider\AiRequest;
use App\Modules\Ai\Services\AiRefused;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ConceptOrigin;
use App\Modules\Strategy\Enums\FunnelStage;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ConceptService;
use App\Modules\Strategy\Services\StrategyText;
use App\Modules\Strategy\StrategyLimits;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Drafts of concepts of ONE market (PL-9.2). Written from the wave's USPs, the market's personas, the matrix (level and message, never the
 * internal reason), the titles of the concepts that exist, the product names, offers, red lines and legal limits. Accepting only ADDS a concept,
 * through {@see ConceptService::create()}. A new concept is on nobody's screen but the agency's until somebody sends it.
 */
final class ConceptDrafts implements DraftKind
{
    /** One idea per persona, at least three, never more than six in one go. */
    private const AT_LEAST = 3;

    private const AT_MOST = 6;

    private const TEXTS = ['title', 'product', 'angle', 'primary_message', 'hypothesis', 'hook', 'format_visual', 'payoff', 'cta'];

    /** What the model answers for each concept, besides the texts. */
    private const REST = ['persona', 'usps', 'funnel_stage', 'key_points'];

    public function __construct(private readonly ConceptService $concepts) {}

    public function kind(): AiKind
    {
        return AiKind::Concepts;
    }

    public function compose(Brand $brand, Wave $wave, Place $place, Asked $asked): DraftInput
    {
        $market = $place->market ?? throw new LogicException('A concept draft needs a market.');
        $usps = Fields::usps($wave);
        $personas = Fields::personas($wave, $market);
        if ($usps->isEmpty() || $personas->isEmpty()) {
            throw AiRefused::nothingToGoOn();
        }
        $existing = WaveConcept::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->orderBy('position')->orderBy('id')->get();
        $count = min(StrategyLimits::CONCEPT_MAX_PER_MARKET - $existing->count(), max(self::AT_LEAST, min(self::AT_MOST, $personas->count())));
        if ($count <= 0) {
            throw AiRefused::nothingToDraft();
        }

        $sizes = [];
        $data = ['usps' => [], 'personas' => []];
        $places = [];
        foreach ($personas->values() as $i => $persona) {
            $data['personas'][] = ['persona' => 'P'.($i + 1)] + Fields::row($persona, SentFields::PERSONAS, 'personas', $sizes);
            $places['P'.($i + 1)] = [$persona->id, 0];
        }
        foreach ($usps->values() as $i => $usp) {
            $data['usps'][] = ['usp' => 'U'.($i + 1)] + Fields::row($usp, SentFields::USPS, 'usps', $sizes);
            $places['U'.($i + 1)] = [0, $usp->id];
        }
        $matrix = self::matrix($wave, $personas, $usps, $sizes);
        if ($matrix !== []) {
            $data['matrix'] = $matrix;
        }
        $titles = [];
        foreach ($existing as $concept) {
            $chars = 0;
            $titles[] = Fields::blanked($concept->title, $chars);
            $sizes['concepts.title'] = ($sizes['concepts.title'] ?? 0) + $chars;
        }
        if ($titles !== []) {
            $data['existing_concepts'] = $titles;
        }
        $asks = ['products', 'offers', 'red_lines', 'legal_constraints'];
        $answers = [];
        foreach (UspDrafts::answers($brand, $asks) as $key => $value) {
            $answers['questionnaire.'.$key] = $value;
        }
        [$fromBrand, $brandSizes] = Fields::prepare($answers);
        $data += $fromBrand;

        return new DraftInput(
            request: new AiRequest(Instructions::concepts($count), OutgoingText::block($data), self::schema($personas->count(), $usps->count()), 4000 + 1500 * $count),
            sentFields: SentFields::only($this->kind(), $sizes + $brandSizes),
            basisHash: self::basis($wave, $personas, $usps),
            maxItems: $count,
            places: $places,
            checks: ['own_codes' => InternalCodes::own($data)],
            words: array_values(array_filter((array) ($fromBrand['questionnaire.products'] ?? []), 'is_string')),
        );
    }

    public function basisNow(Wave $wave, Place $place, AiRun $run): string
    {
        return $place->market === null ? '' : self::basis($wave, Fields::personas($wave, $place->market), Fields::usps($wave));
    }

    public function read(string $answer, DraftInput $input): array
    {
        $ulids = WaveUsp::query()->whereIn('id', array_filter(array_column($input->places, 1)))->pluck('ulid', 'id');
        $out = [];
        $body = IncomingText::object(IncomingText::json($answer), ['concepts']);
        foreach (IncomingText::items($body['concepts'], $input->maxItems) as $item) {
            $concept = IncomingText::object($item, [...self::REST, ...self::TEXTS]);
            $usps = [];
            foreach (IncomingText::items($concept['usps'], StrategyLimits::USP_MAX) as $mark) {
                $usps[] = (string) ($ulids[self::place($mark, $input, 1)] ?? throw new BadAnswer('unknown_usp'));
            }
            $points = [];
            foreach (IncomingText::items($concept['key_points'], StrategyLimits::CONCEPT_KEY_POINTS) as $point) {
                $points[] = IncomingText::text($point, oneLine: true);
            }
            $stage = $concept['funnel_stage'];
            $title = IncomingText::text($concept['title'], oneLine: true) ?? throw new BadAnswer('no_title');
            $product = IncomingText::text($concept['product'], oneLine: true);
            $out[] = ['persona_id' => self::place($concept['persona'], $input, 0), 'content' => [
                'title' => $title,
                'usps' => array_values(array_unique($usps)),
                'funnel_stage' => is_string($stage) ? (FunnelStage::tryFrom($stage) ?? throw new BadAnswer('unknown_stage'))->value : throw new BadAnswer('unknown_stage'),
                // A product of the brand by its own name, or none: an invented one is left out, a person writes the right one.
                'product' => in_array($product, $input->words, true) ? $product : null,
                'angle' => IncomingText::text($concept['angle']),
                'primary_message' => IncomingText::text($concept['primary_message']),
                'hypothesis' => IncomingText::text($concept['hypothesis']),
                'hook' => IncomingText::text($concept['hook']),
                'format_visual' => IncomingText::text($concept['format_visual']),
                'key_points' => array_values(array_filter($points, 'is_string')),
                'payoff' => IncomingText::text($concept['payoff']),
                'cta' => IncomingText::text($concept['cta']),
            ]];
        }

        return $out;
    }

    public function validated(array $content, array $mayBeLong = []): array
    {
        $rules = ['title' => ['required', 'string'], 'funnel_stage' => ['nullable', 'string', Rule::enum(FunnelStage::class)], 'key_points' => ['nullable', 'array', 'list', 'max:'.StrategyLimits::CONCEPT_KEY_POINTS]];
        foreach ($this->kind()->maxRules($mayBeLong) as $field => $max) {
            if ($field === 'key_points') {
                $rules['key_points.*'] = ['string', ...$max];
            } else {
                $rules[$field] = [...($rules[$field] ?? ['nullable', 'string']), ...$max];
            }
        }
        /** @var array<string, mixed> $data */
        $data = Validator::make(StrategyText::cleanInput($content, [...self::TEXTS, 'funnel_stage'], ['key_points']), $rules)->validate();

        // In the order of the draft, with the USPs as they were: those are not changed on a draft.
        return array_replace($content, $data);
    }

    /** A draft only adds a concept: it has no place that somebody could have filled. */
    public function taken(AiDraft $draft): array
    {
        return [];
    }

    /** @param  Collection<int, AiDraft>  $drafts */
    public function accept(Brand $brand, Wave $wave, Place $place, User $actor, Collection $drafts): void
    {
        $market = $place->market ?? throw new LogicException('A concept draft needs a market.');
        foreach ($drafts as $draft) {
            $text = $this->validated($draft->content ?? []);
            $persona = WavePersona::query()->whereKey($draft->persona_id)->value('ulid');
            // A USP that was deleted since is left out, as it would be on a concept that exists.
            $there = WaveUsp::query()->where('wave_id', $wave->id)->whereIn('ulid', (array) ($text['usps'] ?? []))->pluck('ulid')->all();
            $usps = array_values(array_intersect((array) ($text['usps'] ?? []), $there));
            $draft->became_concept_id = $this->concepts->create($brand, $wave, $actor, ['market' => $market->ulid, 'persona' => (string) $persona, 'usps' => $usps] + $text, ConceptOrigin::Ai)->id;
        }
    }

    /**
     * The cells a person filled, by our marks.
     *
     * @param  Rows<int, WavePersona>  $personas
     * @param  Rows<int, WaveUsp>  $usps
     * @param  array<string, int>  $sizes
     * @return list<array<string, mixed>>
     */
    private static function matrix(Wave $wave, Rows $personas, Rows $usps, array &$sizes): array
    {
        $cells = WaveMatrixCell::query()->where('wave_id', $wave->id)->whereIn('persona_id', $personas->modelKeys())->get()->keyBy(static fn (WaveMatrixCell $c): string => $c->persona_id.':'.$c->usp_id);
        $out = [];
        foreach ($personas->values() as $pi => $persona) {
            foreach ($usps->values() as $ui => $usp) {
                $cell = $cells->get($persona->id.':'.$usp->id);
                if ($cell === null) {
                    continue;
                }
                $row = ['persona' => 'P'.($pi + 1), 'usp' => 'U'.($ui + 1), 'level' => $cell->level->value];
                $sizes['matrix.level'] = ($sizes['matrix.level'] ?? 0) + strlen($cell->level->value);
                $chars = 0;
                $line = Fields::blanked($cell->message_line, $chars);
                if ($chars > 0) {
                    $row['message_line'] = $line;
                    $sizes['matrix.message_line'] = ($sizes['matrix.message_line'] ?? 0) + $chars;
                }
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param  Rows<int, WavePersona>  $personas
     * @param  Rows<int, WaveUsp>  $usps
     */
    private static function basis(Wave $wave, Rows $personas, Rows $usps): string
    {
        $sizes = [];

        return hash('sha256', Fields::hash($usps, $personas).json_encode(self::matrix($wave, $personas, $usps, $sizes)));
    }

    /** The id behind a mark of ours: 0 for a persona (P1), 1 for a USP (U1). */
    private static function place(mixed $mark, DraftInput $input, int $which): int
    {
        $id = is_string($mark) ? ($input->places[strtoupper($mark)][$which] ?? 0) : 0;

        return $id > 0 ? $id : throw new BadAnswer($which === 0 ? 'unknown_persona' : 'unknown_usp');
    }

    /** @return array<string, mixed> */
    private static function schema(int $personas, int $usps): array
    {
        $marks = static fn (string $letter, int $n): array => array_map(static fn (int $i): string => $letter.$i, range(1, $n));
        $text = ['type' => 'string'];
        $properties = [
            'persona' => ['type' => 'string', 'enum' => $marks('P', $personas)], 'usps' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $marks('U', $usps)]],
            'funnel_stage' => ['type' => 'string', 'enum' => array_column(FunnelStage::cases(), 'value')], 'key_points' => ['type' => 'array', 'items' => $text],
        ];
        foreach (self::TEXTS as $field) {
            $properties[$field] = $field === 'product' ? ['type' => ['string', 'null']] : $text;
        }

        return [
            'type' => 'object', 'additionalProperties' => false, 'required' => ['concepts'],
            'properties' => ['concepts' => ['type' => 'array', 'items' => [
                'type' => 'object', 'additionalProperties' => false, 'required' => [...self::REST, ...self::TEXTS], 'properties' => $properties,
            ]]],
        ];
    }
}
