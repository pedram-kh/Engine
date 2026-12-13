<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers\Anthropic;

use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiPrice;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Provider\AiRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;

/**
 * Anthropic's Claude models through Anthropic's own API (PL-9.1, ruling Q1 of 2026-12-13). THE ONLY FOLDER THAT NAMES THEM.
 *
 * For building, walks and staging, with INVENTED TEST DATA ONLY. The route for production is not ruled, so this version REFUSES to run when
 * the environment is production until `AI_PRODUCTION_ROUTE_RULED` says it was. It refuses in automated tests too: no test may call a
 * provider. The environment is a constructor argument so that a test can look at the request with a faked web client.
 *
 * One plain web request, no package. No tools, no stored files, no beta features, no fallback to another model (a fallback would have
 * another price, and the limit could not be kept). What goes wrong comes out as a code; the key, the request and the provider's message
 * never reach a log, an exception or a job.
 *
 * Read on 2026-12-13: https://platform.claude.com/docs/en/api/messages (shape), .../api/errors, .../api/versioning,
 * .../build-with-claude/structured-outputs, .../build-with-claude/pdf-support, .../build-with-claude/token-counting.
 */
final class AnthropicAiProvider implements AiProvider
{
    /** Seconds for one answer. Two of these and a pause must stay under the job's own timeout (a spec pins it). */
    public const TIMEOUT = 240;

    private const BASE = 'https://api.anthropic.com/v1/messages';

    private const VERSION = '2026-10-21';

    /**
     * List prices per million tokens in millionths of a US dollar, read on 2026-12-13 on
     * https://platform.claude.com/docs/en/about-claude/models/overview. A model that is not here is refused: without its price the limit
     * cannot be kept.
     *
     * @var array<string, array{int, int}>
     */
    private const PRICES = [
        'claude-sonnet-5-5' => [2_000_000, 10_000_000],
        'claude-opus-5-5' => [4_000_000, 20_000_000],
    ];

    public function __construct(
        private readonly Factory $http,
        #[\SensitiveParameter] private readonly ?string $key,
        private readonly ?string $model,
        private readonly string $environment,
        private readonly bool $productionRouteRuled,
    ) {}

    /**
     * What a dump or an error page may show of this object: never the key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['model' => $this->model, 'environment' => $this->environment, 'key' => $this->key === null ? 'none' : 'hidden'];
    }

    public function name(): string
    {
        return 'anthropic';
    }

    public function unavailable(): ?string
    {
        return match (true) {
            $this->environment === 'testing' => 'automated_test',
            $this->environment === 'production' && ! $this->productionRouteRuled => 'production_route_open',
            $this->key === null || trim($this->key) === '' => 'no_key',
            $this->model === null || trim($this->model) === '' => 'no_model',
            ! isset(self::PRICES[$this->model]) => 'model_price_unknown',
            default => null,
        };
    }

    public function model(): ?string
    {
        return $this->model;
    }

    public function price(): AiPrice
    {
        [$in, $out] = self::PRICES[(string) $this->model] ?? throw new AiProviderFailure(AiProviderFailure::UNAVAILABLE);

        return new AiPrice($in, $out);
    }

    public function countInput(AiRequest $request): int
    {
        $tokens = $this->send(self::BASE.'/count_tokens', $this->common($request), billed: false)->json('input_tokens');
        if (! is_int($tokens)) {
            throw new AiProviderFailure(AiProviderFailure::ANSWER);
        }

        // The shape of the answer is sent with the real request and is not part of this count: its bytes and a margin are added.
        return $tokens + strlen((string) json_encode($request->schema)) + 1000;
    }

    public function complete(AiRequest $request): AiAnswer
    {
        $response = $this->send(self::BASE, $this->common($request) + [
            'max_tokens' => $request->maxOutputTokens,
            'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $request->schema]],
        ], billed: true);

        $body = $response->json();
        $usage = is_array($body) ? ($body['usage'] ?? null) : null;
        if (! is_array($body) || ! is_array($body['content'] ?? null) || ! is_array($usage) || ! is_int($usage['input_tokens'] ?? null) || ! is_int($usage['output_tokens'] ?? null)) {
            throw new AiProviderFailure(AiProviderFailure::ANSWER, maybeBilled: true);
        }

        $text = '';
        foreach ($body['content'] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }
        $outcome = match ($body['stop_reason'] ?? null) {
            'end_turn', 'stop_sequence' => AiAnswer::COMPLETE,
            'refusal' => AiAnswer::REFUSED,
            default => AiAnswer::CUT,
        };
        $input = $usage['input_tokens'] + (int) ($usage['cache_creation_input_tokens'] ?? 0) + (int) ($usage['cache_read_input_tokens'] ?? 0);

        return new AiAnswer($outcome, $text, $input, $usage['output_tokens']);
    }

    /** @return array<string, mixed> */
    private function common(AiRequest $request): array
    {
        $content = [];
        if ($request->pdf !== null) {
            $content[] = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($request->pdf)]];
        }
        $content[] = ['type' => 'text', 'text' => $request->data];

        return ['model' => $this->model, 'system' => $request->instructions, 'messages' => [['role' => 'user', 'content' => $content]]];
    }

    /** @param  array<string, mixed>  $body */
    private function send(string $url, array $body, bool $billed): Response
    {
        // The wall again, at the last moment: whoever calls, whatever was asked before, nothing leaves when this version may not run.
        if ($this->unavailable() !== null) {
            throw new AiProviderFailure(AiProviderFailure::UNAVAILABLE);
        }

        try {
            $response = $this->http->withHeaders(['x-api-key' => (string) $this->key, 'anthropic-version' => self::VERSION])
                ->acceptJson()->asJson()->connectTimeout(10)->timeout(self::TIMEOUT)->withoutRedirecting()->post($url, $body);
        } catch (ConnectionException $e) {
            $timedOut = str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'cURL error 28');

            throw new AiProviderFailure($timedOut ? AiProviderFailure::TIMEOUT : AiProviderFailure::DOWN, retryable: true, maybeBilled: $billed);
        }

        $status = $response->status();
        if ($status === 200) {
            return $response;
        }

        throw match (true) {
            $status === 401, $status === 403 => new AiProviderFailure(AiProviderFailure::KEY),
            $status === 402 => new AiProviderFailure(AiProviderFailure::BILLING),
            $status === 413 => new AiProviderFailure(AiProviderFailure::TOO_LARGE),
            $status === 429 => new AiProviderFailure(AiProviderFailure::BUSY, retryable: true),
            $status === 504 => new AiProviderFailure(AiProviderFailure::TIMEOUT, retryable: true, maybeBilled: $billed),
            $status >= 500 => new AiProviderFailure(AiProviderFailure::DOWN, retryable: true, maybeBilled: $billed),
            default => new AiProviderFailure(AiProviderFailure::REJECTED),
        };
    }
}
