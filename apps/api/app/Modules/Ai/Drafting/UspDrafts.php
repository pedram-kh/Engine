<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Provider\AiRequest;
use App\Modules\Ai\Services\AiRefused;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\StrategyText;
use App\Modules\Strategy\Services\UspService;
use App\Modules\Strategy\StrategyLimits;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * USP drafts (PL-9.1). Written from the brand's name, description and industry, sixteen answers of its questionnaire and, if a person picked
 * one, a PDF. Accepting only ADDS USPs, through {@see UspService::create()}: it never changes, reorders or removes one.
 */
final class UspDrafts implements DraftKind
{
    private const MAX_OUTPUT = 8000;

    public function __construct(private readonly UspService $usps) {}

    public function kind(): AiKind
    {
        return AiKind::Usps;
    }

    public function compose(Brand $brand, Wave $wave, ?WaveMarket $market, ?string $pdf = null, bool $hasFile = false): DraftInput
    {
        $room = StrategyLimits::USP_MAX - WaveUsp::query()->where('wave_id', $wave->id)->count();
        if ($room <= 0) {
            throw AiRefused::nothingToDraft();
        }

        $values = ['brand.name' => $brand->name, 'brand.description' => $brand->description, 'brand.industry' => $brand->industry];
        foreach (self::answers($brand, SentFields::USP_QUESTIONS) as $key => $value) {
            $values['questionnaire.'.$key] = $value;
        }
        [$data, $sizes] = Fields::prepare($values);
        if (array_diff_key($sizes, ['brand.name' => 1, 'brand.industry' => 1]) === [] && ! $hasFile) {
            throw AiRefused::nothingToGoOn();   // a name alone would only bring invented claims
        }
        if ($pdf !== null) {
            $sizes['file.pdf'] = strlen($pdf);
        }

        return new DraftInput(
            request: new AiRequest(Instructions::usps($room, $pdf !== null), OutgoingText::block($data), self::schema(), self::MAX_OUTPUT, $pdf),
            sentFields: SentFields::only($this->kind(), $sizes),
            basisHash: $this->basisHash($wave, $market),
            maxItems: $room,
        );
    }

    public function basisHash(Wave $wave, ?WaveMarket $market): string
    {
        return Fields::hash(Fields::usps($wave));
    }

    public function read(string $answer, DraftInput $input): array
    {
        $out = [];
        $body = IncomingText::object(IncomingText::json($answer), ['usps']);
        foreach (IncomingText::items($body['usps'], $input->maxItems) as $item) {
            $usp = IncomingText::object($item, SentFields::USPS);
            $title = IncomingText::text($usp['title'], StrategyLimits::USP_TITLE, oneLine: true) ?? throw new BadAnswer('no_title');
            $out[] = ['content' => [
                'title' => $title,
                'explainer' => IncomingText::text($usp['explainer'], StrategyLimits::USP_EXPLAINER),
                'creative_angle' => IncomingText::text($usp['creative_angle'], StrategyLimits::USP_CREATIVE_ANGLE),
                'copy_seed' => IncomingText::text($usp['copy_seed'], StrategyLimits::USP_COPY_SEED),
            ]];
        }

        return $out;
    }

    public function validated(array $content): array
    {
        /** @var array{title: string, explainer?: string|null, creative_angle?: string|null, copy_seed?: string|null} $data */
        $data = Validator::make(StrategyText::cleanInput($content, SentFields::USPS), [
            'title' => ['required', 'string', 'max:'.StrategyLimits::USP_TITLE],
            'explainer' => ['sometimes', 'nullable', 'string', 'max:'.StrategyLimits::USP_EXPLAINER],
            'creative_angle' => ['sometimes', 'nullable', 'string', 'max:'.StrategyLimits::USP_CREATIVE_ANGLE],
            'copy_seed' => ['sometimes', 'nullable', 'string', 'max:'.StrategyLimits::USP_COPY_SEED],
        ])->validate();

        return ['title' => $data['title'], 'explainer' => $data['explainer'] ?? null, 'creative_angle' => $data['creative_angle'] ?? null, 'copy_seed' => $data['copy_seed'] ?? null];
    }

    /** @param  Collection<int, AiDraft>  $drafts */
    public function accept(Brand $brand, Wave $wave, ?WaveMarket $market, User $actor, Collection $drafts): void
    {
        foreach ($drafts as $draft) {
            $draft->became_usp_id = $this->usps->create($brand, $wave, $actor, $this->validated($draft->content ?? []))->id;
        }
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed> question key => plain value
     */
    public static function answers(Brand $brand, array $keys): array
    {
        $questionnaire = BrandQuestionnaire::query()->where('brand_id', $brand->id)->first();
        if ($questionnaire === null) {
            return [];
        }
        $rows = BrandQuestionnaireAnswer::query()->where('questionnaire_id', $questionnaire->id)->whereIn('question_key', $keys)->get()->keyBy('question_key');

        $out = [];
        foreach ($keys as $key) {
            $value = $rows->get($key)?->value;
            if (! is_array($value)) {
                continue;
            }
            $out[$key] = match ($key) {
                // The names only: the rows also hold links.
                'products' => self::column($value, 'name'),
                'objections' => self::column($value, 'text'),
                'usps' => array_map(static fn (array $r): array => ['title' => $r['title'] ?? null, 'explainer' => $r['explainer'] ?? null], self::rows($value)),
                'brand_feel' => [...self::strings($value['choice'] ?? null), ...self::strings([$value['other'] ?? null])],
                'provocative' => ($c = self::strings($value['choice'] ?? null)) === [] ? null : $c[0].' of 5',
                default => $value['text'] ?? null,
            };
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $value): array
    {
        return is_array($value) && array_is_list($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /** @return list<string> */
    private static function column(mixed $value, string $field): array
    {
        return self::strings(array_map(static fn (array $r): mixed => $r[$field] ?? null, self::rows($value)));
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, static fn (mixed $v): bool => is_string($v) && trim($v) !== '')) : [];
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        $text = ['type' => 'string'];

        return [
            'type' => 'object', 'additionalProperties' => false, 'required' => ['usps'],
            'properties' => ['usps' => ['type' => 'array', 'items' => [
                'type' => 'object', 'additionalProperties' => false, 'required' => SentFields::USPS,
                'properties' => ['title' => $text, 'explainer' => $text, 'creative_angle' => $text, 'copy_seed' => $text],
            ]]],
        ];
    }
}
