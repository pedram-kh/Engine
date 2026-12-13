<?php

declare(strict_types=1);

use App\Modules\Ai\Console\SweepAiRuns;
use App\Modules\Ai\Jobs\WriteAiDrafts;
use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Provider\AiRequest;
use App\Modules\Ai\Providers\Anthropic\AnthropicAiProvider;
use App\Modules\Ai\Providers\Fake\FakeAiProvider;
use App\Modules\Ai\Providers\Off\OffAiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Finder\Finder;
use Tests\Support\Pl91Fixtures as AI;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1, ruling Q1 of 2026-12-13: three versions behind one door. NO TEST CALLS A REAL PROVIDER: the web client is faked and every address
 * that is not faked is an error. The key below is a made-up word.
 */

const MADE_UP_KEY = 'made-up-word-not-a-key';

beforeEach(fn () => Http::preventStrayRequests());

function anthropic(string $environment = 'staging', ?string $key = MADE_UP_KEY, ?string $model = 'claude-sonnet-5-5', bool $ruled = false): AnthropicAiProvider
{
    return new AnthropicAiProvider(app(Factory::class), $key, $model, $environment, $ruled);
}

function aiRequest(?string $pdf = null): AiRequest
{
    return new AiRequest('Our instructions.', '<data>{"a":"b"}</data>', ['type' => 'object', 'additionalProperties' => false], 8000, $pdf);
}

/** @param array<string, mixed> $more @return array<string, mixed> */
function anthropicBody(array $more = []): array
{
    return $more + [
        'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => '{"usps":'], ['type' => 'text', 'text' => '[]}']],
        'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 100, 'output_tokens' => 50, 'cache_read_input_tokens' => 7],
    ];
}

it('tests run with the pretend provider; the setting chooses; a word nobody knows is off', function (): void {
    expect(app(AiProvider::class))->toBeInstanceOf(FakeAiProvider::class);
    foreach (['off' => OffAiProvider::class, 'bedrock' => OffAiProvider::class, '' => OffAiProvider::class, 'anthropic' => AnthropicAiProvider::class, 'fake' => FakeAiProvider::class] as $word => $class) {
        config(['integrations.ai.driver' => $word]);
        app()->forgetInstance(AiProvider::class);
        expect(app(AiProvider::class))->toBeInstanceOf($class);
    }
});

it('the real version REFUSES to run in production until the setting says the route was ruled, and sends nothing', function (): void {
    Http::fake();
    $open = anthropic('production');
    expect($open->unavailable())->toBe('production_route_open');
    expect(fn () => $open->complete(aiRequest()))->toThrow(AiProviderFailure::class);
    expect(fn () => $open->countInput(aiRequest()))->toThrow(AiProviderFailure::class);
    Http::assertNothingSent();

    // Controls: ruled, it runs in production; unruled, it runs on staging and on a developer's machine.
    expect(anthropic('production', ruled: true)->unavailable())->toBeNull()->and(anthropic('staging')->unavailable())->toBeNull()->and(anthropic('local')->unavailable())->toBeNull();
});

it('the real version made by the app reads the environment and the setting; only a real "true" counts as ruled', function (): void {
    config(['integrations.ai' => ['driver' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'production_route_ruled' => false, 'anthropic' => ['api_key' => MADE_UP_KEY]]]);
    $made = function (string $environment, mixed $ruled): ?string {
        config(['integrations.ai.production_route_ruled' => $ruled]);
        app()->detectEnvironment(static fn (): string => $environment);
        app()->forgetInstance(AiProvider::class);

        return app(AiProvider::class)->unavailable();
    };
    try {
        expect($made('testing', true))->toBe('automated_test')
            ->and($made('production', false))->toBe('production_route_open')->and($made('production', 'true'))->toBe('production_route_open')
            ->and($made('production', null))->toBe('production_route_open')->and($made('production', true))->toBeNull()->and($made('staging', false))->toBeNull();
    } finally {
        app()->detectEnvironment(static fn (): string => 'testing');
    }
});

it('the real version does not run in automated tests, without a key, without a model, or with a model whose price is unknown', function (): void {
    Http::fake();
    foreach ([
        'automated_test' => anthropic('testing'), 'no_key' => anthropic(key: ' '), 'no_model' => anthropic(model: ''), 'model_price_unknown' => anthropic(model: 'claude-of-tomorrow'),
    ] as $why => $provider) {
        expect($provider->unavailable())->toBe($why);
        expect(fn () => $provider->complete(aiRequest()))->toThrow(AiProviderFailure::class);
    }
    expect(anthropic(key: null)->unavailable())->toBe('no_key')->and(anthropic(model: null)->unavailable())->toBe('no_model');
    Http::assertNothingSent();
});

it('the pretend version never runs in production, the off version nowhere', function (): void {
    expect((new FakeAiProvider('production'))->unavailable())->toBe('fake_in_production')->and((new FakeAiProvider('staging'))->unavailable())->toBeNull()
        ->and((new OffAiProvider)->unavailable())->toBe('off');
    app()->instance(AiProvider::class, new OffAiProvider);
    $w = AI::world();
    AI::call($w, 'POST', 'usps')->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.not_set_up');
    AI::call($w, 'GET')->assertOk()->assertJsonPath('data.available', false);
});

it('the request: the documented address, version and shape, our words and theirs apart, no tool, no setting the models refuse', function (): void {
    Http::fake(['api.anthropic.com/v1/messages' => Http::response(anthropicBody())]);
    $answer = anthropic()->complete(aiRequest('%PDF-1.7 x'));

    expect($answer)->toEqual(new AiAnswer(AiAnswer::COMPLETE, '{"usps":[]}', 107, 50));
    Http::assertSentCount(1);
    Http::assertSent(function (Request $r): bool {
        expect($r->url())->toBe('https://api.anthropic.com/v1/messages')->and($r->header('anthropic-version'))->toBe(['2026-10-21'])->and($r->header('x-api-key'))->toBe([MADE_UP_KEY]);
        $body = $r->data();
        expect(array_keys($body))->toEqualCanonicalizing(['model', 'system', 'messages', 'max_tokens', 'output_config'])
            ->and($body['model'])->toBe('claude-sonnet-5-5')->and($body['max_tokens'])->toBe(8000)->and($body['system'])->toBe('Our instructions.')
            ->and($body['output_config'])->toBe(['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => ['type' => 'object', 'additionalProperties' => false]]])
            ->and($body['messages'])->toHaveCount(1)->and($body['messages'][0]['role'])->toBe('user')
            ->and($body['messages'][0]['content'][0])->toBe(['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode('%PDF-1.7 x')]])
            ->and($body['messages'][0]['content'][1])->toBe(['type' => 'text', 'text' => '<data>{"a":"b"}</data>']);

        return true;
    });
});

it('counting: the same words and file go to the counting address, and the shape of the answer is added by us', function (): void {
    Http::fake(['api.anthropic.com/v1/messages/count_tokens' => Http::response(['input_tokens' => 4321])]);
    expect(anthropic()->countInput(aiRequest()))->toBeGreaterThan(4321 + 1000)->toBeLessThan(4321 + 1200);
    Http::assertSent(static fn (Request $r): bool => array_keys($r->data()) === ['model', 'system', 'messages']);
});

it('a refusal and a cut answer are told apart from a whole one', function (string $stop, string $outcome): void {
    Http::fake(['*' => Http::response(anthropicBody(['stop_reason' => $stop]))]);
    expect(anthropic()->complete(aiRequest())->outcome)->toBe($outcome);
})->with([['end_turn', 'complete'], ['refusal', 'refused'], ['max_tokens', 'cut'], ['model_context_window_exceeded', 'cut'], ['tool_use', 'cut'], ['something_new', 'cut']]);

it('every error becomes a code: whether to try again, and whether it may be billed', function (int $status, string $code, bool $retry, bool $billed): void {
    Http::fake(['*' => Http::response(['error' => ['message' => 'SECRET DETAIL '.MADE_UP_KEY]], $status)]);
    try {
        anthropic()->complete(aiRequest());
        $this->fail('no failure');
    } catch (AiProviderFailure $e) {
        expect([$e->failureCode, $e->retryable, $e->maybeBilled])->toBe([$code, $retry, $billed])
            ->and((string) $e->getMessage())->toBe($code)->and($e->getPrevious())->toBeNull();
    }
})->with([
    [400, 'provider_rejected_request', false, false], [401, 'provider_key_refused', false, false], [402, 'provider_billing', false, false], [403, 'provider_key_refused', false, false],
    [404, 'provider_rejected_request', false, false], [413, 'provider_too_large', false, false], [429, 'provider_busy', true, false], [500, 'provider_down', true, true],
    [504, 'provider_timeout', true, true], [529, 'provider_down', true, true], [302, 'provider_rejected_request', false, false],
]);

it('a lost connection and an answer nobody can read are codes too, with no address, key or text in them', function (): void {
    $fail = static function (Closure $answer): AiProviderFailure {
        app()->forgetInstance(Factory::class);
        Http::clearResolvedInstance(Factory::class);
        Http::preventStrayRequests();
        Http::fake(['*' => $answer]);
        try {
            anthropic()->complete(aiRequest());
        } catch (AiProviderFailure $e) {
            return $e;
        }
        throw new RuntimeException('no failure');
    };
    $timeout = $fail(static fn () => throw new ConnectionException('cURL error 28: Operation timed out for https://api.anthropic.com/v1/messages'));
    expect($timeout->getMessage())->toBe('provider_timeout')->and($timeout->maybeBilled)->toBeTrue()->and($timeout->getPrevious())->toBeNull();
    $down = $fail(static fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));
    expect($down->getMessage())->toBe('provider_down')->and($down->retryable)->toBeTrue();
    foreach ([Http::response('not json'), Http::response(['content' => []]), Http::response(['usage' => ['input_tokens' => 1, 'output_tokens' => 1]])] as $bad) {
        $e = $fail(static fn () => $bad);
        expect($e->getMessage())->toBe('provider_answer_unreadable')->and($e->maybeBilled)->toBeTrue()->and($e->retryable)->toBeFalse();
    }
});

it('the key is not in a dump, a print or an exception trace of the provider', function (): void {
    Http::fake(['*' => Http::response([], 500)]);
    try {
        anthropic()->complete(aiRequest());
    } catch (AiProviderFailure $e) {
        expect($e->getTraceAsString())->not->toContain(MADE_UP_KEY);
    }
    $p = new ReflectionMethod(AnthropicAiProvider::class, '__construct');
    expect($p->getParameters()[1]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $printed = print_r(anthropic(), true);
    expect($printed)->toContain('claude-sonnet-5-5');   // control: it really printed the provider
    AI::lacks($printed, MADE_UP_KEY);
    ob_start();
    var_dump(anthropic());
    $dumped = (string) ob_get_clean();
    expect($dumped)->toContain('claude-sonnet-5-5');
    AI::lacks($dumped, MADE_UP_KEY);
});

it('the price of a run is the list price, rounded up', function (): void {
    $price = anthropic()->price();
    expect([$price->inputPerMillion, $price->outputPerMillion])->toBe([2_000_000, 10_000_000])->and($price->cost(1_000_000, 0))->toBe(2_000_000)->and($price->cost(0, 1))->toBe(10)->and($price->cost(1, 0))->toBe(2);
    $opus = anthropic(model: 'claude-opus-5-5')->price();
    expect([$opus->inputPerMillion, $opus->outputPerMillion])->toBe([4_000_000, 20_000_000]);
});

it('one folder names the real provider: no other file of the app does, except the one that chooses it', function (): void {
    $found = [];
    $scanned = 0;
    foreach ((new Finder)->files()->in([app_path(), config_path(), base_path('routes'), base_path('bootstrap'), database_path()])->exclude('cache')->name('*.php') as $file) {
        $scanned++;
        if (preg_match('/anthropic|claude/i', $file->getContents()) === 1) {
            $found[] = str_replace(base_path().'/', '', $file->getPathname());
        }
    }
    sort($found);
    expect($scanned)->toBeGreaterThan(1000)->and($found)->toBe([
        'app/Modules/Ai/AiServiceProvider.php', 'app/Modules/Ai/Providers/Anthropic/AnthropicAiProvider.php', 'config/integrations.php',
    ]);
});

it('no AI package was added: the one web client of the framework is enough', function (): void {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
    expect(implode(' ', array_keys($composer['require'] + $composer['require-dev'])))->not->toMatch('/anthropic|openai|bedrock|llm|prism/i');
});

it('two answers and the pause fit in the job\'s time, and the queue waits longer than the job may take', function (): void {
    expect(2 * AnthropicAiProvider::TIMEOUT + 60)->toBeLessThan(WriteAiDrafts::TIMEOUT)
        ->and((int) config('queue.connections.database_ai.retry_after'))->toBeGreaterThan(WriteAiDrafts::TIMEOUT)
        ->and(config('queue.connections.database_ai.queue'))->toBe(WriteAiDrafts::QUEUE)
        ->and(SweepAiRuns::AFTER_MINUTES * 60)->toBeGreaterThan((int) config('queue.connections.database_ai.retry_after'));
    $job = new WriteAiDrafts(7);
    expect([$job->connection, $job->queue, $job->tries, $job->timeout])->toBe(['database_ai', 'ai', 1, 600]);
});

it('ai:check says "worked" or the kind of the error, and never the key or a text', function (): void {
    $run = function (AiProvider $p): array {
        app()->instance(AiProvider::class, $p);
        $code = Artisan::call('ai:check');

        return [$code, Artisan::output()];
    };
    Http::fake(['*/count_tokens' => Http::sequence()->push(['input_tokens' => 12])->push(['error' => ['message' => 'bad key '.MADE_UP_KEY]], 401)]);
    [$code, $out] = $run(anthropic());
    expect($code)->toBe(0)->and($out)->toContain('worked');
    AI::lacks($out, MADE_UP_KEY);
    [$code, $out] = $run(anthropic());
    expect($code)->toBe(1)->and($out)->toContain('failed: provider_key_refused');
    AI::lacks($out, MADE_UP_KEY);
    [$code, $out] = $run(anthropic(key: null));
    expect($code)->toBe(1)->and($out)->toContain('not ready: no_key');
});
