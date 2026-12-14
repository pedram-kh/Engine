<?php

declare(strict_types=1);

use App\Modules\Ai\Console\TranslateSampleScripts as Samples;
use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Providers\Fake\FakeAiProvider;
use App\Modules\Ai\Providers\Off\OffAiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Pl91Fixtures as AI;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9 ruling Q12: `ai:translate-samples`, five invented scripts into three languages, for Pedram to read. The pretend provider answers here;
 * what the real one writes is first seen by Pedram.
 */

beforeEach(fn () => Http::preventStrayRequests());
afterEach(function (): void {
    if (is_file(samplesFile())) {
        unlink(samplesFile());
    }
});

/** One new name per process: the command wants a file that does not exist. */
function samplesFile(): string
{
    static $name = null;

    return $name ??= sys_get_temp_dir().'/pl91-samples-'.bin2hex(random_bytes(6)).'.md';
}

/** @return array{int, string} */
function samples(string $file, string $to = 'de,sk,hu'): array
{
    $code = Artisan::call('ai:translate-samples', ['file' => $file, '--to' => $to]);

    return [$code, Artisan::output()];
}

/** @param  ?Closure(array<int, array<string, mixed>>): array<int, array<string, mixed>>  $change */
function translated(string $mark, ?Closure $change = null): string
{
    $scripts = [];
    foreach (Samples::SCRIPTS as $i => $s) {
        $scripts[] = ['number' => $i + 1, 'hook' => "{$mark} hook {$i}", 'overlay' => "{$mark} overlay {$i}", 'lines' => array_map(static fn (int $n): string => "{$mark} line {$i}.{$n}", array_keys($s['lines']))];
    }

    return (string) json_encode(['scripts' => $change === null ? $scripts : $change($scripts)]);
}

it('sends only the five invented scripts, one request per language, and writes every language beside the English', function (): void {
    AI::world();   // a brand and a wave exist; nothing of them may leave
    $fake = AI::fake()->then(translated('DE'), translated('SK'), translated('HU'));
    $queries = [];
    DB::listen(function ($q) use (&$queries): void {
        $queries[] = $q->sql;
    });
    [$code, $out] = samples(samplesFile());

    expect($code)->toBe(0)->and($out)->toContain('German: done')->toContain('Slovak: done')->toContain('Hungarian: done')->toContain('not counted on the limits page')
        ->and($queries)->toBe([])->and($fake->requests)->toHaveCount(3);
    $sent = [];
    foreach (Samples::SCRIPTS as $i => $s) {
        $sent[] = ['number' => $i + 1, 'hook' => $s['hook'], 'overlay' => $s['overlay'], 'lines' => $s['lines']];
    }
    foreach ($fake->requests as $n => $r) {
        expect(json_decode($r->data, true))->toBe(['scripts' => $sent])->and($r->pdf)->toBeNull()->and($r->instructions)->toContain('into '.['German', 'Slovak', 'Hungarian'][$n].'.')
            ->and($r->maxOutputTokens)->toBe(Samples::MAX_OUTPUT);
    }

    $page = (string) file_get_contents(samplesFile());
    foreach (Samples::SCRIPTS as $i => $s) {
        expect($page)->toContain($s['title'])->toContain($s['hook'])->toContain("DE hook {$i}")->toContain("SK overlay {$i}")->toContain("HU line {$i}.3");
    }
});

it('a language that fails, is refused, is cut or lacks a line is named and left out; the others are written; the result is not a success', function (AiAnswer|AiProviderFailure|string $bad, string $said): void {
    AI::fake()->then(translated('DE'), $bad, translated('HU'));
    [$code, $out] = samples(samplesFile());
    $page = (string) file_get_contents(samplesFile());
    expect($code)->toBe(1)->and($out)->toContain("Slovak: failed: {$said}")->and($page)->toContain('DE hook 0')->toContain('HU hook 0');
    expect(str_contains($page, '### Slovak'))->toBeFalse();
})->with([
    'the provider is down' => [fn () => new AiProviderFailure(AiProviderFailure::DOWN), 'provider_down'],
    'refused' => [fn () => new AiAnswer(AiAnswer::REFUSED, translated('SK'), 10, 1), 'refused'],
    'cut, even where it happens to be readable' => [fn () => new AiAnswer(AiAnswer::CUT, translated('SK'), 10, 1), 'cut'],
    'a line is missing' => [fn () => translated('SK', function (array $s): array {
        array_pop($s[2]['lines']);

        return $s;
    }), 'answer_unusable'],
    'a text is empty' => [fn () => translated('SK', function (array $s): array {
        $s[4]['hook'] = ' ';

        return $s;
    }), 'answer_unusable'],
    'a script is missing' => [fn () => translated('SK', fn (array $s): array => array_slice($s, 1)), 'answer_unusable'],
    'not JSON' => [fn () => 'Here you are!', 'answer_unusable'],
]);

it('nothing is asked for a language the app does not have, for more than three, over a file that exists, or without a provider', function (): void {
    $fake = AI::fake();
    foreach (['de,sk,hu,pl', 'en', 'xx', ''] as $to) {
        expect(samples(samplesFile(), $to)[0])->toBe(1, $to);
    }
    file_put_contents(samplesFile(), 'mine');
    expect(samples(samplesFile())[0])->toBe(1)->and(file_get_contents(samplesFile()))->toBe('mine');
    unlink(samplesFile());
    expect(samples('/no/such/folder/x.md')[0])->toBe(1)->and($fake->requests)->toBe([]);

    app()->instance(AiProvider::class, new OffAiProvider);
    [$code, $out] = samples(samplesFile());
    expect($code)->toBe(1)->and($out)->toContain('not ready: off')->and(is_file(samplesFile()))->toBeFalse();
});

it('it does not run in production, whatever the provider', function (): void {
    $fake = AI::fake();
    app()->detectEnvironment(static fn (): string => 'production');
    try {
        [$code, $out] = samples(samplesFile());
    } finally {
        app()->detectEnvironment(static fn (): string => 'testing');
    }
    expect($code)->toBe(1)->and($out)->toContain('production')->and($fake->requests)->toBe([])->and(is_file(samplesFile()))->toBeFalse();
    expect(samples(samplesFile(), 'pl')[0])->toBe(0);   // control: the same command, not in production
});

it('with the pretend provider it writes sample texts and says so', function (): void {
    expect(app(AiProvider::class))->toBeInstanceOf(FakeAiProvider::class);
    [$code] = samples(samplesFile(), 'fi');
    expect($code)->toBe(0)->and((string) file_get_contents(samplesFile()))->toContain('They say nothing about quality')->toContain('### Finnish')->toContain('Sample hook 5');
});

it('the invented scripts hold no link, no address and no name of the walk', function (): void {
    $all = (string) json_encode(Samples::SCRIPTS);
    expect($all)->not->toMatch('/https?:|www\.|@/')->and(count(Samples::SCRIPTS))->toBe(5);
});
