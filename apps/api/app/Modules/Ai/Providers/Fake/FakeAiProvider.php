<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers\Fake;

use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiPrice;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Provider\AiRequest;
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

        if (isset($properties['scripts'])) {
            $scripts = json_decode($request->data, true)['scripts'] ?? [];

            return (string) json_encode(['scripts' => array_map(static fn (array $s): array => [
                'number' => $s['number'], 'hook' => "Sample hook {$s['number']}", 'overlay' => "Sample overlay {$s['number']}",
                'lines' => array_map(static fn (int $n): string => "Sample line {$n}", range(1, count($s['lines']))),
            ], is_array($scripts) ? $scripts : [])]);
        }

        $cells = [];
        preg_match('/<data>(.*)<\/data>/s', $request->data, $m);
        $data = json_decode($m[1] ?? '', true);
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
}
