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
use App\Modules\Strategy\Enums\ScriptTextOrigin;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptHookText;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveScriptLineText;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptLanguages;
use App\Modules\Strategy\Services\ScriptLineService;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Strategy\Services\StrategyText;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * The translation of ONE script into ONE language of its market (PL-9.2), for the texts that are still empty in that language and, when the person
 * asks for "translate again" (ruling D2), for AI text that nobody touched. A text a person wrote or edited is never asked for. Sent are the English
 * texts, the language, one line that says what the product is (ruling T2), who speaks (T1) and the product names that stay as they are. The answer is
 * checked against the English: numbers (T4) and the lines on the screen (T3). NOBODY here says that a native speaker read it (T5): it is a draft
 * like every other, and a person accepts it.
 *
 * A field is named by the ulid of its hook or line, so that a new order of the script moves no text to another place.
 */
final class TranslationDrafts implements DraftKind
{
    private const SPOKEN_HOOK = 'hook, spoken';

    private const ON_SCREEN = 'on the screen';

    private const SPOKEN_LINE = 'line, spoken';

    private const SENT_AS = [self::SPOKEN_HOOK => 'script.hook_audio', self::ON_SCREEN => 'script.hook_overlay', self::SPOKEN_LINE => 'script.line_text'];

    public function __construct(private readonly ScriptHookService $hooks, private readonly ScriptLineService $lines) {}

    public function kind(): AiKind
    {
        return AiKind::Translation;
    }

    public function compose(Brand $brand, Wave $wave, Place $place, Asked $asked): DraftInput
    {
        $script = $place->script ?? throw AiRefused::scriptGone();
        $code = (string) $place->language;
        if (! in_array($code, ScriptLanguages::localOf($script->market_id), true)) {
            throw StrategyRuleViolation::scriptLanguageNotInMarket($code);
        }
        $language = Languages::name($code) ?? throw AiRefused::languageNotOffered();
        $speaker = $asked->speaker();

        $english = self::texts($script, ScriptLanguages::ENGLISH);
        if ($english === []) {
            throw AiRefused::nothingToGoOn();
        }
        $open = self::openFields($script, $code);
        $wanted = array_flip([...$open['empty'], ...($asked->again ? $open['again'] : [])]);
        $sizes = [];
        $texts = [];
        $fields = [];
        $originals = [];
        foreach ($english as $field => $text) {
            $kind = self::kindOf($field);
            $chars = 0;
            $sent = (string) Fields::blanked($text, $chars);
            $sizes[self::SENT_AS[$kind]] = ($sizes[self::SENT_AS[$kind]] ?? 0) + $chars;
            $row = ['n' => count($texts) + 1, 'kind' => $kind, 'text' => $sent, 'translate' => isset($wanted[$field])];
            if ($row['translate']) {
                $fields[$row['n']] = $field;
                $originals[$field] = $sent;
            }
            $texts[] = $row;
        }
        if ($fields === []) {
            throw AiRefused::nothingToDraft();
        }

        [$line, $lineSize] = Fields::prepare(['product.line' => ProductLine::for($brand, $asked)]);
        [$names, $namesSize] = Fields::prepare(['questionnaire.products' => ProductLine::ofBrand($brand)['names']]);
        $data = ['language' => $language, 'product_line' => $line['product.line'] ?? '', 'speaker' => $speaker, 'texts' => $texts];
        if ($names !== []) {
            $data['product_names'] = $names['questionnaire.products'];
        }
        // The log keeps the length of what was sent. "man" and "woman" have different lengths, so of this one only THAT it was sent.
        $sizes += ['script.language' => mb_strlen($language), 'speaker.gender' => 1] + $lineSize + $namesSize;

        return new DraftInput(
            request: new AiRequest(
                Instructions::translation($language, $speaker), OutgoingText::block($data), self::schema(),
                // A character of the original is at most about one token of another alphabet; half as much again, and room to think.
                4000 + (int) ceil(1.5 * array_sum(array_map(mb_strlen(...), $originals))) + 60 * count($originals),
            ),
            sentFields: SentFields::only($this->kind(), $sizes),
            basisHash: self::basis($script),
            maxItems: count($fields),
            checks: ['own_codes' => InternalCodes::own($data), 'speaker_not_said' => $speaker === Asked::NOT_SAID, 'replaces' => array_values(array_intersect($open['again'], $fields))] + AgainstOriginal::checks($originals),
            fields: $fields,
        );
    }

    public function basisNow(Wave $wave, Place $place, AiRun $run): string
    {
        return $place->script === null ? '' : self::basis($place->script);
    }

    public function read(string $answer, DraftInput $input): array
    {
        $content = [];
        $body = IncomingText::object(IncomingText::json($answer), ['texts']);
        foreach (IncomingText::items($body['texts'], $input->maxItems) as $item) {
            $one = IncomingText::object($item, ['n', 'text']);
            $field = is_int($one['n']) ? ($input->fields[$one['n']] ?? null) : null;
            if ($field === null || isset($content[$field])) {
                throw new BadAnswer('unknown_text');
            }
            $content[$field] = IncomingText::text($one['text'], oneLine: self::kindOf($field) === self::ON_SCREEN) ?? throw new BadAnswer('no_text');
        }
        if (count($content) !== count($input->fields)) {
            throw new BadAnswer('text_missing');
        }

        // In the order of the script, whatever the order of the answer.
        return [['content' => array_replace(array_fill_keys(array_values($input->fields), null), $content)]];
    }

    public function validated(array $content, array $mayBeLong = []): array
    {
        $rules = [];
        foreach (array_keys($content) as $field) {
            $rules[$field] = ['nullable', 'string', ...(in_array($field, $mayBeLong, true) ? [] : ['max:'.$this->kind()->lengthOf($field)])];
        }
        /** @var array<string, mixed> $data */
        $data = Validator::make(StrategyText::cleanInput($content, array_keys($content)), $rules)->validate();

        return array_replace($content, $data);
    }

    public function taken(AiDraft $draft): array
    {
        $script = Place::of($draft)->script;
        $mine = array_keys(array_filter($draft->content ?? [], 'is_string'));
        if ($script === null || ! in_array((string) $draft->language, ScriptLanguages::localOf($script->market_id), true)) {
            return $mine;
        }
        $written = self::texts($script, (string) $draft->language);
        $untouched = self::texts($script, (string) $draft->language, ScriptTextOrigin::Ai);
        $mayReplace = array_flip($draft->replacesAiText());
        $there = array_flip([...self::blocks($script)['hook'], ...self::blocks($script)['line']]);

        return array_values(array_filter($mine, static fn (string $field): bool => ! isset($there[self::ulidOf($field)])
            || (isset($written[$field]) && ! (isset($mayReplace[$field]) && isset($untouched[$field])))));
    }

    /**
     * The fields with English text that a draft may be asked for: the empty ones, and (`again`, ruling D2) those with AI text that nobody touched.
     * What a person wrote or edited is in neither.
     *
     * @return array{empty: list<string>, again: list<string>}
     */
    public static function openFields(WaveScript $script, string $language): array
    {
        $english = array_keys(self::texts($script, ScriptLanguages::ENGLISH));
        $written = self::texts($script, $language);
        $untouched = self::texts($script, $language, ScriptTextOrigin::Ai);

        return [
            'empty' => array_values(array_filter($english, static fn (string $field): bool => ! isset($written[$field]))),
            'again' => array_values(array_filter($english, static fn (string $field): bool => isset($untouched[$field]))),
        ];
    }

    /** @param  Collection<int, AiDraft>  $drafts */
    public function accept(Brand $brand, Wave $wave, Place $place, User $actor, Collection $drafts): void
    {
        $script = $place->script ?? throw AiRefused::scriptGone();
        $language = (string) $place->language;
        foreach ($drafts as $draft) {
            $texts = array_filter($this->validated($draft->content ?? []), 'is_string');
            if ($texts === []) {
                throw AiRefused::draftEmpty();
            }
            $byPerson = $draft->changedByPerson();   // a text a person changed in the draft is that person's, and never translated again
            foreach (WaveScriptHook::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get() as $hook) {
                $changes = [];
                $own = [];
                foreach ([WaveScriptHookText::AUDIO, WaveScriptHookText::OVERLAY] as $field) {
                    $name = "hook_{$hook->ulid}_{$field}";
                    if (isset($texts[$name])) {
                        $changes[$field] = [$language => $texts[$name]];
                        if (in_array($name, $byPerson, true)) {
                            $own[] = $field;
                        }
                    }
                }
                if ($changes !== []) {
                    $this->hooks->update($brand, $wave, $actor, $script->ulid, $hook->ulid, ['texts' => $changes], $hook->revision, ScriptTextOrigin::Ai, $own);
                }
            }
            foreach (WaveScriptLine::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get() as $line) {
                $name = "line_{$line->ulid}_text";
                if (isset($texts[$name])) {
                    $origin = in_array($name, $byPerson, true) ? ScriptTextOrigin::Manual : ScriptTextOrigin::Ai;
                    $this->lines->update($brand, $wave, $actor, $script->ulid, $line->ulid, ['texts' => [$language => $texts[$name]]], $line->revision, $origin);
                }
            }
            $draft->became_script_id = $script->id;
        }
    }

    /**
     * The texts of a script in one language, in its order: field => text. With an origin: only those with that mark.
     *
     * @return array<string, string>
     */
    private static function texts(WaveScript $script, string $language, ?ScriptTextOrigin $origin = null): array
    {
        $blocks = self::blocks($script);
        $only = ['script_id' => $script->id, 'language' => $language] + ($origin === null ? [] : ['origin' => $origin->value]);
        $hooks = WaveScriptHookText::query()->where($only)->get()->groupBy('hook_id');
        $lines = WaveScriptLineText::query()->where($only)->get()->keyBy('line_id');
        $out = [];
        foreach ($blocks['hook'] as $id => $ulid) {
            foreach ([WaveScriptHookText::AUDIO, WaveScriptHookText::OVERLAY] as $field) {
                $body = $hooks->get($id)?->firstWhere('field', $field)?->body;
                if (is_string($body) && trim($body) !== '') {
                    $out["hook_{$ulid}_{$field}"] = $body;
                }
            }
        }
        foreach ($blocks['line'] as $id => $ulid) {
            $body = $lines->get($id)?->body;
            if (is_string($body) && trim($body) !== '') {
                $out["line_{$ulid}_text"] = $body;
            }
        }

        return $out;
    }

    /** @return array{hook: array<int, string>, line: array<int, string>} id => ulid, in their order */
    private static function blocks(WaveScript $script): array
    {
        return [
            'hook' => WaveScriptHook::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->pluck('ulid', 'id')->all(),
            'line' => WaveScriptLine::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->pluck('ulid', 'id')->all(),
        ];
    }

    private static function basis(WaveScript $script): string
    {
        return hash('sha256', (string) json_encode(self::texts($script, ScriptLanguages::ENGLISH)));
    }

    private static function kindOf(string $field): string
    {
        return match (true) {
            str_ends_with($field, '_overlay') => self::ON_SCREEN,
            str_starts_with($field, 'hook_') => self::SPOKEN_HOOK,
            default => self::SPOKEN_LINE,
        };
    }

    private static function ulidOf(string $field): string
    {
        return explode('_', $field)[1];
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        return [
            'type' => 'object', 'additionalProperties' => false, 'required' => ['texts'],
            'properties' => ['texts' => ['type' => 'array', 'items' => [
                'type' => 'object', 'additionalProperties' => false, 'required' => ['n', 'text'],
                'properties' => ['n' => ['type' => 'integer'], 'text' => ['type' => 'string']],
            ]]],
        ];
    }
}
