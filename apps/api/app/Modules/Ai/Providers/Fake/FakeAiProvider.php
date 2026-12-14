<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers\Fake;

use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiPrice;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Provider\AiRequest;
use App\Modules\Strategy\Enums\ShotType;
use Closure;

/**
 * The pretend provider (PL-9.1): the default, and the only one in automated tests. It sends nothing and costs nothing real; its counts go
 * through the same limits so they can be walked. It writes plain sample texts of the right shape, or what a test put in line with
 * {@see self::then()}. It never runs in production: sample texts must not stand beside a real brand's work.
 */
final class FakeAiProvider implements AiProvider
{
    /** @var list<AiRequest> what was asked, for tests; the last twenty */
    public array $requests = [];

    public ?int $countedInput = null;

    /** @var list<AiAnswer|AiProviderFailure|string|Closure(AiRequest): (AiAnswer|string)> */
    private array $line = [];

    public function __construct(private readonly string $environment = 'testing') {}

    /** @param  AiAnswer|AiProviderFailure|string|Closure(AiRequest): (AiAnswer|string)  ...$answers  one per call, in order; a string is a complete answer */
    public function then(AiAnswer|AiProviderFailure|string|Closure ...$answers): self
    {
        $this->line = [...$this->line, ...array_values($answers)];

        return $this;
    }

    /**
     * A sample answer whose FIRST draft carries one mark, for the tests of the screens and for walks: `then(FakeAiProvider::marked('has_code'))`.
     * Two marks exist only for a translation. "The speaker's gender was not given" needs no answer of its own: ask with `speaker: not_said`.
     *
     * @param  'too_long'|'has_code'|'number_missing'|'check_on_screen'  $mark
     * @return Closure(AiRequest): string
     */
    public static function marked(string $mark): Closure
    {
        return static function (AiRequest $request) use ($mark): string {
            $answer = (array) json_decode(self::sample($request), true);
            $list = (string) array_key_first($answer);
            $field = ['usps' => 'explainer', 'cells' => 'rationale', 'concepts' => 'hook', 'hooks' => 'audio', 'texts' => 'text'][$list];
            $at = $list === 'hooks' && $answer['hooks'] === [] ? ['lines', 'text'] : [$list, $field];
            $screen = array_column(array_filter(self::data($request)['texts'] ?? [], static fn (array $t): bool => $t['kind'] === 'on the screen'), 'n');
            foreach ($answer[$at[0]] as $i => $item) {
                $text = (string) $item[$at[1]];
                $new = match ($mark) {
                    'too_long' => $i === 0 ? $text.str_repeat(' This sample is too long.', 40) : $text,
                    'has_code' => $i === 0 ? $text.' U2 leads here.' : $text,
                    'number_missing' => trim((string) preg_replace(['/\d+(?:[.,:]\d+)*/', '/ {2,}/'], ['', ' '], $text)),
                    'check_on_screen' => in_array($item['n'] ?? 0, $screen, true) ? 'Sample' : $text,
                };
                $answer[$at[0]][$i][$at[1]] = $new;
            }

            return (string) json_encode($answer, JSON_UNESCAPED_UNICODE);
        };
    }

    public function name(): string
    {
        return 'fake';
    }

    public function unavailable(): ?string
    {
        return $this->environment === 'production' ? 'fake_in_production' : null;
    }

    public function model(): string
    {
        return 'sample-texts';
    }

    public function price(): AiPrice
    {
        return new AiPrice(2_000_000, 10_000_000);
    }

    public function countInput(AiRequest $request): int
    {
        return $this->countedInput ?? intdiv($request->maxTextTokens() + strlen((string) $request->pdf), 4);
    }

    public function complete(AiRequest $request): AiAnswer
    {
        $this->requests = [...array_slice($this->requests, -19), $request];
        $next = array_shift($this->line) ?? self::sample($request);
        if ($next instanceof Closure) {
            $next = $next($request);
        }
        if ($next instanceof AiProviderFailure) {
            throw $next;
        }

        return $next instanceof AiAnswer ? $next : new AiAnswer(AiAnswer::COMPLETE, $next, intdiv($request->maxTextTokens(), 4), intdiv(strlen($next), 4) + 1);
    }

    private static function sample(AiRequest $request): string
    {
        $properties = $request->schema['properties'] ?? [];
        if (isset($properties['usps'])) {
            preg_match('/exactly (\d+)/', $request->instructions, $m);
            $usps = [];
            for ($i = 1; $i <= max(1, (int) ($m[1] ?? 1)); $i++) {
                $usps[] = [
                    'title' => "Sample reason {$i}", 'explainer' => "A sample text from the pretend AI, number {$i}. It was not written from the answers.",
                    'creative_angle' => "Sample angle {$i}", 'copy_seed' => "Sample line {$i}",
                ];
            }

            return (string) json_encode(['usps' => $usps]);
        }

        if (isset($properties['concepts'])) {
            preg_match('/exactly (\d+)/', $request->instructions, $m);
            $data = self::data($request);
            $personas = array_column($data['personas'] ?? [], 'persona');
            $usps = array_column($data['usps'] ?? [], 'usp');
            $concepts = [];
            for ($i = 1; $i <= max(1, (int) ($m[1] ?? 1)); $i++) {
                $concepts[] = [
                    'persona' => $personas[($i - 1) % max(1, count($personas))] ?? 'P1', 'usps' => array_slice($usps, 0, 2), 'title' => "Sample idea {$i}",
                    'funnel_stage' => ['tofu', 'mofu', 'bofu'][($i - 1) % 3], 'product' => $data['questionnaire.products'][0] ?? null,
                    'angle' => "A sample angle from the pretend AI, number {$i}", 'primary_message' => "Sample message {$i}", 'hypothesis' => 'A sample reason. Nobody thought about it.',
                    'hook' => "Sample hook {$i}", 'format_visual' => "Sample pictures {$i}", 'key_points' => ['Sample point one', 'Sample point two', 'Sample point three'],
                    'payoff' => "Sample ending {$i}", 'cta' => "Sample call {$i}",
                ];
            }

            return (string) json_encode(['concepts' => $concepts]);
        }

        if (isset($properties['hooks'])) {
            preg_match('/hooks: exactly (\d+)/', $request->instructions, $m);
            $hooks = [];
            for ($i = 1; $i <= (int) ($m[1] ?? 0); $i++) {
                $hooks[] = ['audio' => "Sample opening {$i}, from the pretend AI.", 'overlay' => "Sample words {$i}", 'visual_description' => "Sample picture {$i}", 'shot_type' => ShotType::cases()[$i - 1]->value];
            }
            $lines = [];
            $names = match (true) {
                str_contains($request->instructions, 'lines: an empty list') => [],
                preg_match('/lines: exactly (\d+)/', $request->instructions, $m) === 1 => array_map(static fn (int $i): string => "missing (number {$i})", range(1, (int) $m[1])),
                default => ['first', 'second', 'third', 'last'],
            };
            foreach ($names as $which) {
                $lines[] = ['text' => "The {$which} sample line. Nobody thought about it.", 'visual_description' => 'A sample picture', 'shot_type' => ShotType::CreatorToCamera->value, 'cta' => $which === 'last'];
            }

            return (string) json_encode(['hooks' => $hooks, 'lines' => $lines]);
        }

        if (isset($properties['texts'])) {
            // The English behind the name of the language: clearly no translation, and with every number and word of the original.
            $data = self::data($request);
            $texts = array_filter($data['texts'] ?? [], static fn (array $t): bool => $t['translate'] === true);

            return (string) json_encode(['texts' => array_values(array_map(static fn (array $t): array => ['n' => $t['n'], 'text' => "{$data['language']}: {$t['text']}"], $texts))], JSON_UNESCAPED_UNICODE);
        }

        if (isset($properties['scripts'])) {
            $scripts = json_decode($request->data, true)['scripts'] ?? [];

            return (string) json_encode(['scripts' => array_map(static fn (array $s): array => [
                'number' => $s['number'], 'hook' => "Sample hook {$s['number']}", 'overlay' => "Sample overlay {$s['number']}",
                'lines' => array_map(static fn (int $n): string => "Sample line {$n}", range(1, count($s['lines']))),
            ], is_array($scripts) ? $scripts : [])]);
        }

        $cells = [];
        $data = self::data($request);
        $open = $data['cells_to_fill'] ?? [];
        // By their titles, as the real model is told to: a mark of ours in a text would be called an internal code.
        $usps = array_column($data['usps'] ?? [], 'title', 'usp');
        $personas = array_column($data['personas'] ?? [], 'title', 'persona');
        $levels = ['priority', 'support', 'low'];
        foreach (is_array($open) ? array_values($open) : [] as $i => $cell) {
            $level = $levels[$i % 3];
            $cells[] = [
                'persona' => $cell['persona'], 'usp' => $cell['usp'], 'level' => $level,
                'message_line' => $level === 'low' ? null : "Sample: {$usps[$cell['usp']]}, said for {$personas[$cell['persona']]}", 'rationale' => 'A sample reason from the pretend AI.',
            ];
        }

        return (string) json_encode(['cells' => $cells]);
    }

    /** @return array<string, mixed> the data block of a request, read back */
    private static function data(AiRequest $request): array
    {
        preg_match('/<data>(.*)<\/data>/s', $request->data, $m);
        $data = json_decode($m[1] ?? '', true);

        return is_array($data) ? $data : [];
    }
}
