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
use App\Modules\Strategy\Enums\ShotType;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptUsp;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptHookText;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveScriptLineText;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ScriptArchive;
use App\Modules\Strategy\Services\ScriptBriefReader;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptLanguages;
use App\Modules\Strategy\Services\ScriptLineService;
use App\Modules\Strategy\Services\ScriptService;
use App\Modules\Strategy\Services\StrategyText;
use App\Modules\Strategy\StrategyLimits;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * A draft of ONE script in English for a creator's place (PL-9.2): a new script, or the empty parts of one that is Draft. Written from one
 * concept, its persona and its USPs, one line about the product, the length, and of a script that exists its angle and setting. Never anything of
 * the creator, and never a matrix cell (ruling Q11). Accepting goes through the same services as typing: {@see ScriptService::create()},
 * {@see ScriptHookService::update()}, {@see ScriptLineService::update()}.
 *
 * "Empty" is a whole hook, or a whole line: no word in any language. A script in which no line has a word gets all its lines, as many as the model
 * finds right; one that has some gets a text for each EMPTY line that is there, in its place, and no line more. Since ruling D1 of 2026-12-14 the
 * texts that stand in the script already go along, so that the new parts fit them. They are never given back and never changed.
 *
 * The fields of a draft: `hook_<number>_…` by the number of the hook; `line_<number>_…` for lines that are all new; `line_<ulid>_…` for an empty
 * line that is there, so that a new order of the lines moves no text to another place.
 */
final class ScriptDrafts implements DraftKind
{
    private const MAX_OUTPUT = 9000;

    /** Asked for are three to eight. More than this is not a script of at most a minute. */
    private const MOST_LINES = 12;

    public function __construct(
        private readonly ScriptService $scripts,
        private readonly ScriptHookService $hooks,
        private readonly ScriptLineService $lines,
    ) {}

    public function kind(): AiKind
    {
        return AiKind::Scripts;
    }

    public function compose(Brand $brand, Wave $wave, Place $place, Asked $asked): DraftInput
    {
        $script = $place->script;
        $concept = $asked->concept ?? throw AiRefused::nothingToGoOn();
        $persona = WavePersona::query()->where('wave_id', $wave->id)->find($concept->persona_id) ?? throw AiRefused::nothingToGoOn();
        $usps = self::uspsOf($concept);
        $free = self::free($script);
        if ($script === null && $place->slot !== null && ScriptArchive::numberFor(1, ScriptArchive::liveNumbers($wave, $place->slot->creator_id)) === null) {
            throw AiRefused::nothingToDraft();
        }
        $gaps = $free['lines'] ? [] : $free['gaps'];
        if ($free['hooks'] === [] && ! $free['lines'] && $gaps === []) {
            throw AiRefused::nothingToDraft();
        }

        $sizes = [];
        $idea = Fields::row($concept, SentFields::CONCEPT, 'concept', $sizes);
        if (count($idea) < 2 && $usps->isEmpty()) {
            throw AiRefused::nothingToGoOn();   // a title alone would only bring invented claims
        }
        [$line, $lineSize] = Fields::prepare(['product.line' => ProductLine::for($brand, $asked)]);
        $seconds = $script->duration_seconds ?? $asked->seconds();
        $video = ['seconds' => $seconds];
        $sizes['script.duration_seconds'] = strlen((string) $seconds);
        if ($script !== null) {
            $chars = 0;
            $angle = Fields::blanked(ScriptBriefReader::read($script, $place->slot?->persona_id)['angle']['value'], $chars);
            if ($chars > 0) {
                $video['angle'] = $angle;
                $sizes['script.angle'] = $chars;
            }
            $video += Fields::row($script, ['setting'], 'script', $sizes);
        }
        $data = [
            'product_line' => $line['product.line'] ?? '',
            'the_concept' => $idea,
            'the_persona' => Fields::row($persona, SentFields::PERSONAS, 'personas', $sizes),
            'usps' => array_values($usps->map(static function (WaveUsp $u) use (&$sizes): array {
                return Fields::row($u, SentFields::USPS, 'usps', $sizes);
            })->all()),
            'video' => $video,
        ];
        $written = $script === null ? [] : self::written($script, $free, $sizes);
        if ($written !== []) {
            $data['script_so_far'] = $written;
        }
        $answers = [];
        foreach (UspDrafts::answers($brand, ['red_lines', 'legal_constraints']) as $key => $value) {
            $answers['questionnaire.'.$key] = $value;
        }
        [$fromBrand, $brandSizes] = Fields::prepare($answers);
        $data += $fromBrand;

        return new DraftInput(
            request: new AiRequest(Instructions::script(count($free['hooks']), $free['lines'], $seconds, count($gaps), $written !== []), OutgoingText::block($data), self::schema(), self::MAX_OUTPUT),
            sentFields: SentFields::only($this->kind(), $sizes + $lineSize + $brandSizes),
            basisHash: self::basis($concept, $script),
            maxItems: $free['lines'] ? self::MOST_LINES : count($gaps),
            checks: ['own_codes' => InternalCodes::own($data)],
            words: [
                ...array_map(static fn (int $n): string => 'hook_'.$n, $free['hooks']),
                ...($free['lines'] ? ['lines'] : array_map(static fn (string $ulid): string => 'line_'.$ulid, $gaps)),
                ...($script === null ? ['seconds_'.$seconds] : []),
            ],
        );
    }

    public function basisNow(Wave $wave, Place $place, AiRun $run): string
    {
        $concept = $run->concept;

        return $concept === null ? '' : self::basis($concept, $place->script);
    }

    public function read(string $answer, DraftInput $input): array
    {
        $hooks = array_values(array_filter($input->words, static fn (string $w): bool => str_starts_with($w, 'hook_')));
        $body = IncomingText::object(IncomingText::json($answer), ['hooks', 'lines']);
        $content = [];
        foreach ($input->words as $word) {
            if (str_starts_with($word, 'seconds_')) {
                $content['duration_seconds'] = (int) substr($word, 8);
            }
        }

        $items = is_array($body['hooks']) && $body['hooks'] === [] ? [] : IncomingText::items($body['hooks'], StrategyLimits::HOOKS_PER_SCRIPT);
        if (count($items) !== count($hooks)) {
            throw new BadAnswer('wrong_number_of_hooks');
        }
        foreach ($items as $i => $item) {
            $hook = IncomingText::object($item, ['audio', 'overlay', 'visual_description', 'shot_type']);
            $content[$hooks[$i].'_audio'] = IncomingText::text($hook['audio']) ?? throw new BadAnswer('no_hook');
            $content[$hooks[$i].'_overlay'] = IncomingText::text($hook['overlay'], oneLine: true);
            $content[$hooks[$i].'_visual'] = IncomingText::text($hook['visual_description']);
            $content[$hooks[$i].'_shot'] = self::shot($hook['shot_type']);
        }

        $wanted = in_array('lines', $input->words, true);
        $gaps = array_values(array_filter($input->words, static fn (string $w): bool => str_starts_with($w, 'line_')));
        if (! $wanted && $gaps === [] && $body['lines'] !== []) {
            throw new BadAnswer('lines_not_asked');
        }
        $answered = $wanted || $gaps !== [] ? IncomingText::items($body['lines'], $input->maxItems) : [];
        if (! $wanted && count($answered) !== count($gaps)) {
            throw new BadAnswer('wrong_number_of_lines');
        }
        foreach ($answered as $i => $item) {
            $line = IncomingText::object($item, ['text', 'visual_description', 'shot_type', 'cta']);
            $name = $gaps[$i] ?? 'line_'.($i + 1);
            $content[$name.'_text'] = IncomingText::text($line['text']) ?? throw new BadAnswer('no_line');
            $content[$name.'_visual'] = IncomingText::text($line['visual_description']);
            $content[$name.'_shot'] = self::shot($line['shot_type']);
            $content[$name.'_cta'] = is_bool($line['cta']) ? $line['cta'] : throw new BadAnswer('no_cta');
        }

        return [['content' => $content]];
    }

    public function validated(array $content, array $mayBeLong = []): array
    {
        $rules = [];
        $texts = [];
        foreach (array_keys($content) as $field) {
            $max = $this->kind()->lengthOf($field);
            if ($max !== null) {
                $texts[] = $field;
            }
            $rules[$field] = match (true) {
                $max !== null => ['nullable', 'string', ...(in_array($field, $mayBeLong, true) ? [] : ['max:'.$max])],
                str_ends_with($field, '_shot') => ['nullable', 'string', Rule::enum(ShotType::class)],
                str_ends_with($field, '_cta') => ['required', 'boolean:strict'],
                default => ['required', 'integer', Rule::in(StrategyLimits::SCRIPT_DURATIONS)],
            };
        }
        /** @var array<string, mixed> $data */
        $data = Validator::make(StrategyText::cleanInput($content, $texts), $rules)->validate();

        return array_replace($content, $data);
    }

    public function taken(AiDraft $draft): array
    {
        $place = Place::of($draft);
        $free = self::free($place->script);
        $out = [];
        foreach ($draft->content ?? [] as $field => $value) {
            if ($value === null || $draft->kind->lengthOf($field) === null) {
                continue;
            }
            $which = explode('_', $field)[1];
            $there = match (true) {
                str_starts_with($field, 'hook_') => in_array((int) $which, $free['hooks'], true),
                self::isUlid($which) => in_array($which, $free['gaps'], true),
                default => $free['lines'],
            };
            if (! $there) {
                $out[] = $field;
            }
        }

        return $out;
    }

    /** @param  Collection<int, AiDraft>  $drafts */
    public function accept(Brand $brand, Wave $wave, Place $place, User $actor, Collection $drafts): void
    {
        foreach ($drafts as $draft) {
            $text = $this->validated($draft->content ?? []);
            $hooks = self::group($text, 'hook', ['audio', 'overlay']);
            $lines = self::group($text, 'line', ['text']);
            if ($hooks === [] && $lines === []) {
                throw AiRefused::draftEmpty();
            }

            $concept = $draft->run->concept;
            $script = $place->script ?? $this->newScript($brand, $wave, $place, $actor, $text, $concept ?? throw AiRefused::conceptGone());
            if ($script->concept_id === null) {   // a script from before concepts: the draft's concept is its first
                $first = $concept ?? throw AiRefused::conceptGone();
                $script = $this->scripts->updateBrief($brand, $wave, $actor, $script->ulid, ['concept' => $first->ulid], $script->brief_revision);
            }
            $byPerson = $draft->changedByPerson();
            $this->fillHooks($brand, $wave, $actor, $script, $hooks, $byPerson);
            $this->fillLines($brand, $wave, $actor, $script, $lines, $byPerson);
            $draft->became_script_id = $script->id;
        }
    }

    /**
     * What can be drafted in this script: the numbers of its empty hooks, whether all its lines are (no line has a word), and the ulids of its
     * empty lines. For the page, so that it offers only what the server would take.
     *
     * @return array{hooks: list<int>, lines: bool, gaps: list<string>}
     */
    public static function openPlaces(?WaveScript $script): array
    {
        $free = self::free($script);

        return ['gaps' => $free['lines'] ? [] : $free['gaps']] + $free;
    }

    /** @param  array<string, mixed>  $text */
    private function newScript(Brand $brand, Wave $wave, Place $place, User $actor, array $text, WaveConcept $concept): WaveScript
    {
        $slot = $place->slot ?? throw AiRefused::scriptGone();
        $script = $this->scripts->create($brand, $wave, $actor, $slot->ulid, $concept->ulid)->refresh();
        $seconds = $text['duration_seconds'] ?? null;

        return is_int($seconds) && $seconds !== $script->duration_seconds
            ? $this->scripts->updateBrief($brand, $wave, $actor, $script->ulid, ['duration_seconds' => $seconds], $script->brief_revision)
            : $script;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $hooks  the hook's number => its fields
     * @param  list<string>  $byPerson  the fields a person changed in the draft: their words, so without the mark of the AI
     */
    private function fillHooks(Brand $brand, Wave $wave, User $actor, WaveScript $script, array $hooks, array $byPerson): void
    {
        $there = WaveScriptHook::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get()->values();
        foreach ($hooks as $number => $fields) {
            $hook = $there->get((int) $number - 1) ?? throw AiRefused::placeTaken(["hook_{$number}_audio"]);
            $changes = ['texts' => []];
            $own = [];
            foreach ([WaveScriptHookText::AUDIO, WaveScriptHookText::OVERLAY] as $field) {
                if (is_string($fields[$field] ?? null)) {
                    $changes['texts'][$field] = [ScriptLanguages::ENGLISH => $fields[$field]];
                    if (in_array("hook_{$number}_{$field}", $byPerson, true)) {
                        $own[] = $field;
                    }
                }
            }
            $this->hooks->update($brand, $wave, $actor, $script->ulid, $hook->ulid, $changes + self::pictures($hook, $fields), $hook->revision, ScriptTextOrigin::Ai, $own);
        }
    }

    /**
     * An empty line that is named by its ulid is filled where it is. Lines that are all new use the empty ones that are there first, then new ones
     * are added at the end.
     *
     * @param  array<int|string, array<string, mixed>>  $lines
     * @param  list<string>  $byPerson  as in {@see self::fillHooks()}
     */
    private function fillLines(Brand $brand, Wave $wave, User $actor, WaveScript $script, array $lines, array $byPerson): void
    {
        $read = static fn () => WaveScriptLine::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get()->values();
        $there = $read();
        $next = 0;
        foreach ($lines as $which => $fields) {
            $cta = (bool) ($fields['cta'] ?? false);
            if (self::isUlid((string) $which)) {
                $line = $there->firstWhere('ulid', $which) ?? throw AiRefused::placeTaken(["line_{$which}_text"]);
                $cta = $cta || $line->cta;   // a person who set it on the empty line keeps it
            } else {
                if (! $there->has($next)) {
                    $this->lines->add($brand, $wave, $actor, $script->ulid);
                    $there = $read();
                }
                $line = $there->get($next) ?? throw AiRefused::scriptGone();
                $next++;
            }
            $changes = ['texts' => [ScriptLanguages::ENGLISH => (string) $fields['text']], 'cta' => $cta];
            $origin = in_array("line_{$which}_text", $byPerson, true) ? ScriptTextOrigin::Manual : ScriptTextOrigin::Ai;
            $this->lines->update($brand, $wave, $actor, $script->ulid, $line->ulid, $changes + self::pictures($line, $fields), $line->revision, $origin);
        }
    }

    /**
     * The shot and the picture, only where a person has not set them.
     *
     * @param  array<string, mixed>  $fields
     * @return array{shot_type?: string, visual_description?: string}
     */
    private static function pictures(WaveScriptHook|WaveScriptLine $block, array $fields): array
    {
        $out = [];
        if ($block->shot_type === null && is_string($fields['shot'] ?? null)) {
            $out['shot_type'] = $fields['shot'];
        }
        if ($block->visual_description === null && is_string($fields['visual'] ?? null)) {
            $out['visual_description'] = $fields['visual'];
        }

        return $out;
    }

    /**
     * The fields of the hooks, or of the lines, by their number or ulid. One with no words left is not there: a picture alone fills nothing.
     *
     * @param  array<string, mixed>  $text
     * @param  list<string>  $words  the fields that hold its words
     * @return array<int|string, array<string, mixed>>
     */
    private static function group(array $text, string $block, array $words): array
    {
        $out = [];
        foreach ($text as $field => $value) {
            if (preg_match('/^'.$block.'_([0-9A-Za-z]+)_(\w+)$/', $field, $m) === 1) {
                $out[$m[1]][$m[2]] = $value;
            }
        }

        return array_filter($out, static fn (array $fields): bool => array_filter(array_intersect_key($fields, array_flip($words)), 'is_string') !== []);
    }

    private static function isUlid(string $which): bool
    {
        return strlen($which) === 26;
    }

    /**
     * The words a script has already (ruling D1): what is said, on the screen and seen, of each hook and line in its place; a place that is to be
     * written is marked, with the picture a person described for it. English; where a text has none, the first language of the market that has one.
     * B-roll, pictures and notes are not sent.
     *
     * @param  array{hooks: list<int>, lines: bool, gaps: list<string>}  $free
     * @param  array<string, int>  $sizes
     * @return array<string, list<array<string, mixed>>> empty when the script has no words yet
     */
    private static function written(WaveScript $script, array $free, array &$sizes): array
    {
        $local = ScriptLanguages::localOf($script->market_id);
        $hookTexts = WaveScriptHookText::query()->where('script_id', $script->id)->whereIn('language', [ScriptLanguages::ENGLISH, ...$local])->get()->groupBy('hook_id');
        $lineTexts = WaveScriptLineText::query()->where('script_id', $script->id)->whereIn('language', [ScriptLanguages::ENGLISH, ...$local])->get()->groupBy('line_id');
        $put = static function (array &$row, string $name, string $sentAs, ?string $text) use (&$sizes): void {
            $chars = 0;
            $clean = Fields::blanked($text, $chars);
            if ($chars > 0) {
                $row[$name] = $clean;
                $sizes[$sentAs] = ($sizes[$sentAs] ?? 0) + $chars;
            }
        };
        $pick = static fn (mixed $texts): string => ScriptLanguages::pick($texts?->pluck('body', 'language')->all() ?? [], $local);

        $hooks = [];
        foreach (WaveScriptHook::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get()->values() as $i => $hook) {
            $row = ['place' => $i + 1, 'write' => in_array($i + 1, $free['hooks'], true)];
            $put($row, 'audio', 'script.hook_audio', $pick($hookTexts->get($hook->id)?->where('field', WaveScriptHookText::AUDIO)));
            $put($row, 'overlay', 'script.hook_overlay', $pick($hookTexts->get($hook->id)?->where('field', WaveScriptHookText::OVERLAY)));
            $put($row, 'visual_description', 'script.hook_visual', $hook->visual_description);
            $hooks[] = $row;
        }
        $lines = [];
        foreach (WaveScriptLine::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get()->values() as $i => $line) {
            $row = ['place' => $i + 1, 'write' => in_array($line->ulid, $free['gaps'], true), 'cta' => $line->cta];
            $put($row, 'text', 'script.line_text', $pick($lineTexts->get($line->id)));
            $put($row, 'visual_description', 'script.line_visual', $line->visual_description);
            $lines[] = $row;
        }
        $hasWords = static fn (array $row): bool => isset($row['audio']) || isset($row['overlay']) || isset($row['text']) || isset($row['visual_description']);

        return array_filter([...$hooks, ...$lines], $hasWords) === [] ? [] : ['hooks' => $hooks, 'lines' => $lines];
    }

    /**
     * What is empty: the numbers (from 1) of the hooks without a word in any language, whether no line has one, and the ulids of the lines without.
     *
     * @return array{hooks: list<int>, lines: bool, gaps: list<string>}
     */
    private static function free(?WaveScript $script): array
    {
        if ($script === null) {
            return ['hooks' => range(1, StrategyLimits::HOOKS_ON_CREATE), 'lines' => true, 'gaps' => []];
        }
        $written = WaveScriptHookText::query()->where('script_id', $script->id)->pluck('hook_id')->flip();
        $hooks = [];
        foreach (WaveScriptHook::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get()->values() as $i => $hook) {
            if (! $written->has($hook->id)) {
                $hooks[] = $i + 1;
            }
        }

        $spoken = WaveScriptLineText::query()->where('script_id', $script->id)->pluck('line_id')->flip();
        $gaps = [];
        foreach (WaveScriptLine::query()->where('script_id', $script->id)->orderBy('position')->orderBy('id')->get() as $line) {
            if (! $spoken->has($line->id)) {
                $gaps[] = $line->ulid;
            }
        }

        return ['hooks' => $hooks, 'lines' => $spoken->isEmpty(), 'gaps' => $gaps];
    }

    /** @return Collection<int, WaveUsp> the USPs of the concept, in its order */
    private static function uspsOf(WaveConcept $concept): Collection
    {
        $ids = WaveConceptUsp::query()->where('concept_id', $concept->id)->orderBy('position')->orderBy('id')->pluck('usp_id');
        $usps = WaveUsp::query()->whereIn('id', $ids)->get()->keyBy('id');

        return $ids->map(static fn (mixed $id): ?WaveUsp => $usps->get($id))->filter()->values();
    }

    private static function basis(WaveConcept $concept, ?WaveScript $script): string
    {
        $persona = WavePersona::query()->find($concept->persona_id);
        $of = static fn (?object $row, array $fields): array => array_map(static fn (string $f): mixed => $row?->{$f}, $fields);
        $sizes = [];

        return hash('sha256', (string) json_encode([
            $script === null ? [] : self::written($script, self::free($script), $sizes),
            $of($concept, [...SentFields::CONCEPT, 'product']),
            $of($persona, SentFields::PERSONAS),
            self::uspsOf($concept)->map(static fn (WaveUsp $u): array => $of($u, SentFields::USPS))->all(),
            $of($script, ['angle', 'setting', 'duration_seconds']),
        ]));
    }

    private static function shot(mixed $value): string
    {
        return is_string($value) && in_array($value, ShotType::values(), true) ? $value : throw new BadAnswer('unknown_shot');
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        $text = ['type' => 'string'];
        $shot = ['type' => 'string', 'enum' => ShotType::values()];
        $of = static fn (array $properties): array => ['type' => 'array', 'items' => [
            'type' => 'object', 'additionalProperties' => false, 'required' => array_keys($properties), 'properties' => $properties,
        ]];

        return [
            'type' => 'object', 'additionalProperties' => false, 'required' => ['hooks', 'lines'],
            'properties' => [
                'hooks' => $of(['audio' => $text, 'overlay' => $text, 'visual_description' => $text, 'shot_type' => $shot]),
                'lines' => $of(['text' => $text, 'visual_description' => $text, 'shot_type' => $shot, 'cta' => ['type' => 'boolean']]),
            ],
        ];
    }
}
