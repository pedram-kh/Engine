<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Provider\AiRequest;
use App\Modules\Ai\Services\AiRefused;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\MatrixLevel;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\MatrixService;
use App\Modules\Strategy\Services\StrategyText;
use App\Modules\Strategy\StrategyLimits;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Drafts of the messaging matrix of ONE market (PL-9.1). Written from the wave's USPs, the market's personas (never their invented names) and the
 * brand's red lines. A draft may only be written for a cell that is EMPTY, or that holds an accepted AI text no person touched since; the same
 * is checked again under the wave lock when it is accepted. Accepting goes through {@see MatrixService::save()}.
 */
final class MatrixDrafts implements DraftKind
{
    private const FIELDS = ['level', 'message_line', 'rationale'];

    public function __construct(private readonly MatrixService $matrix) {}

    public function kind(): AiKind
    {
        return AiKind::Matrix;
    }

    public function compose(Brand $brand, Wave $wave, ?WaveMarket $market, ?string $pdf = null, bool $hasFile = false): DraftInput
    {
        $market ?? throw new LogicException('A matrix draft needs a market.');
        $usps = Fields::usps($wave);
        $personas = Fields::personas($wave, $market);
        if ($usps->isEmpty() || $personas->isEmpty()) {
            throw AiRefused::nothingToGoOn();
        }

        $written = WaveMatrixCell::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->get()
            ->reject(static fn (WaveMatrixCell $c): bool => self::isUntouchedAiText($c))
            ->mapWithKeys(static fn (WaveMatrixCell $c): array => [$c->persona_id.':'.$c->usp_id => true]);

        // Short marks of our own in place of ids: the model sees P1 and U2, and can only answer with marks we gave it.
        $places = [];
        $open = [];
        $sizes = [];
        $data = ['usps' => [], 'personas' => []];
        foreach ($personas->values() as $pi => $persona) {
            $data['personas'][] = ['persona' => 'P'.($pi + 1)] + self::blankedRow($persona, SentFields::PERSONAS, 'personas', $sizes);
            foreach ($usps->values() as $ui => $usp) {
                if (! $written->has($persona->id.':'.$usp->id)) {
                    $places['P'.($pi + 1).':U'.($ui + 1)] = [$persona->id, $usp->id];
                    $open[] = ['persona' => 'P'.($pi + 1), 'usp' => 'U'.($ui + 1)];
                }
            }
        }
        foreach ($usps->values() as $ui => $usp) {
            $data['usps'][] = ['usp' => 'U'.($ui + 1)] + self::blankedRow($usp, SentFields::USPS, 'usps', $sizes);
        }
        if ($open === []) {
            throw AiRefused::nothingToDraft();
        }
        [$red, $redSize] = Fields::prepare(['questionnaire.red_lines' => UspDrafts::answers($brand, ['red_lines'])['red_lines'] ?? null]);
        $data += $red + ['cells_to_fill' => $open];

        return new DraftInput(
            request: new AiRequest(Instructions::matrix(), OutgoingText::block($data), self::schema($personas->count(), $usps->count()), 4000 + 250 * count($open)),
            sentFields: SentFields::only($this->kind(), $sizes + $redSize),
            basisHash: Fields::hash($usps, $personas),
            maxItems: count($open),
            places: $places,
        );
    }

    public function basisHash(Wave $wave, ?WaveMarket $market): string
    {
        return Fields::hash(Fields::usps($wave), $market === null ? null : Fields::personas($wave, $market));
    }

    public function read(string $answer, DraftInput $input): array
    {
        $out = [];
        $seen = [];
        $body = IncomingText::object(IncomingText::json($answer), ['cells']);
        foreach (IncomingText::items($body['cells'], $input->maxItems) as $item) {
            $cell = IncomingText::object($item, ['persona', 'usp', ...self::FIELDS]);
            if (! is_string($cell['persona']) || ! is_string($cell['usp']) || ! is_string($cell['level'])) {
                throw new BadAnswer('not_a_text');
            }
            $place = strtoupper($cell['persona']).':'.strtoupper($cell['usp']);
            if (! isset($input->places[$place])) {
                throw new BadAnswer('unknown_cell');   // not a mark we gave, or a cell a person wrote
            }
            if (isset($seen[$place])) {
                throw new BadAnswer('cell_twice');
            }
            $seen[$place] = true;
            $level = MatrixLevel::tryFrom(strtolower($cell['level'])) ?? throw new BadAnswer('unknown_level');
            $line = IncomingText::text($cell['message_line'], StrategyLimits::MATRIX_LINE, oneLine: true);
            if ($level->feedsAngle() && $line === null) {
                throw new BadAnswer('no_message_line');
            }
            [$personaId, $uspId] = $input->places[$place];
            $out[] = ['persona_id' => $personaId, 'usp_id' => $uspId, 'content' => [
                'level' => $level->value, 'message_line' => $line, 'rationale' => IncomingText::text($cell['rationale'], StrategyLimits::MATRIX_LINE, oneLine: true),
            ]];
        }

        return $out;
    }

    public function validated(array $content): array
    {
        /** @var array{level: string, message_line?: string|null, rationale?: string|null} $data */
        $data = Validator::make(StrategyText::cleanInput($content, ['message_line', 'rationale']), [
            'level' => ['required', 'string', Rule::in(array_column(MatrixLevel::cases(), 'value'))],
            'message_line' => ['required_if:level,priority,support', 'nullable', 'string', 'max:'.StrategyLimits::MATRIX_LINE],
            'rationale' => ['sometimes', 'nullable', 'string', 'max:'.StrategyLimits::MATRIX_LINE],
        ])->validate();

        return ['level' => $data['level'], 'message_line' => $data['message_line'] ?? null, 'rationale' => $data['rationale'] ?? null];
    }

    /** @param  Collection<int, AiDraft>  $drafts */
    public function accept(Brand $brand, Wave $wave, ?WaveMarket $market, User $actor, Collection $drafts): void
    {
        $market ?? throw new LogicException('A matrix draft needs a market.');
        $personas = WavePersona::query()->whereIn('id', $drafts->pluck('persona_id'))->pluck('ulid', 'id');
        $usps = WaveUsp::query()->whereIn('id', $drafts->pluck('usp_id'))->pluck('ulid', 'id');

        // Under the wave lock every writer of a cell takes: what a person wrote a second ago is seen here.
        foreach (WaveMatrixCell::query()->where('wave_id', $wave->id)->whereIn('persona_id', $personas->keys())->whereIn('usp_id', $usps->keys())->get() as $cell) {
            if (! self::isUntouchedAiText($cell) && $drafts->contains(static fn (AiDraft $d): bool => $d->persona_id === $cell->persona_id && $d->usp_id === $cell->usp_id)) {
                throw AiRefused::cellWritten();
            }
        }

        $changes = [];
        foreach ($drafts->values() as $draft) {
            $text = $this->validated($draft->content ?? []);
            $changes[] = [
                'persona' => (string) $personas[$draft->persona_id], 'usp' => (string) $usps[$draft->usp_id],
                'level' => $text['level'] ?? null, 'message_line' => $text['message_line'] ?? null, 'rationale' => $text['rationale'] ?? null,
            ];
        }
        $saved = $this->matrix->save($brand, $wave, $actor, $market->ulid, $changes, MatrixService::SOURCE_AI);
        foreach ($drafts->values() as $i => $draft) {
            $draft->became_cell_id = $saved['results'][$i]['cell']?->id;
        }
    }

    /** The only text in a cell a draft may replace: it came from an accepted draft and no person changed it since. */
    public static function isUntouchedAiText(WaveMatrixCell $cell): bool
    {
        return $cell->source === MatrixService::SOURCE_AI && $cell->edited_at === null;
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, int>  $sizes
     * @return array<string, mixed>
     */
    private static function blankedRow(WavePersona|WaveUsp $row, array $fields, string $prefix, array &$sizes): array
    {
        $out = [];
        foreach ($fields as $field) {
            $chars = 0;
            $value = Fields::blanked($row->getAttribute($field), $chars);
            if ($chars > 0) {
                $out[$field] = $value;
                $sizes[$prefix.'.'.$field] = ($sizes[$prefix.'.'.$field] ?? 0) + $chars;
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function schema(int $personas, int $usps): array
    {
        $marks = static fn (string $letter, int $n): array => array_map(static fn (int $i): string => $letter.$i, range(1, $n));
        $line = ['type' => ['string', 'null']];

        return [
            'type' => 'object', 'additionalProperties' => false, 'required' => ['cells'],
            'properties' => ['cells' => ['type' => 'array', 'items' => [
                'type' => 'object', 'additionalProperties' => false, 'required' => ['persona', 'usp', ...self::FIELDS],
                'properties' => [
                    'persona' => ['type' => 'string', 'enum' => $marks('P', $personas)], 'usp' => ['type' => 'string', 'enum' => $marks('U', $usps)],
                    'level' => ['type' => 'string', 'enum' => array_column(MatrixLevel::cases(), 'value')], 'message_line' => $line, 'rationale' => $line,
                ],
            ]]],
        ];
    }
}
