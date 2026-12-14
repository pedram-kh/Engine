<?php

declare(strict_types=1);

namespace App\Modules\Ai\Console;

use App\Core\Enums\Locale;
use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Provider\AiRequest;
use Illuminate\Console\Command;

/**
 * PL-9 ruling Q12: five invented scripts in three languages, for Pedram to read before PL-9.2. `php artisan ai:translate-samples <file>`, by
 * hand, on a walk stack. It sends ONLY the invented texts below and reads nothing from the database. One request per language.
 *
 * It belongs to no agency, so it goes past the limits and is not on the limits page: the most it can cost is bounded by the fixed texts and
 * {@see self::MAX_OUTPUT}, and what it did cost is printed. It never runs in production.
 */
final class TranslateSampleScripts extends Command
{
    public const MAX_OUTPUT = 8000;

    /** @var list<array{title: string, hook: string, overlay: string, lines: list<string>}> Invented products; no person, no company. */
    public const SCRIPTS = [
        [
            'title' => 'A joke and a turn of phrase (oat breakfast in a cup)',
            'hook' => 'My alarm and I are not on speaking terms. Breakfast, though? Breakfast and I are fine.',
            'overlay' => 'Ready before the bus is',
            'lines' => [
                'Hot water, ninety seconds, done. I have waited longer for a lift.',
                "No pan, no milk, nothing to wash. My sink doesn't even know I ate.",
                'And it keeps me going until lunch, so the biscuit tin gets a day off.',
                'Try one cup. If you miss your bus now, that one is on you.',
            ],
        ],
        [
            'title' => 'Warm and close (night cream)',
            'hook' => 'I used to say sorry for my skin before I even said hello.',
            'overlay' => 'Nobody was asking me to',
            'lines' => [
                "It wasn't a miracle and it didn't happen overnight. It was one quiet habit, every evening.",
                'A small amount, warm hands, and two minutes that belong to nobody but me.',
                "Some days my skin is calm, some days it isn't. I stopped hiding either way.",
                'Be as kind to your face as you would be to a friend.',
            ],
        ],
        [
            'title' => 'Plain facts and numbers (cordless lamp)',
            'hook' => 'Twelve evenings on one charge. I counted.',
            'overlay' => '12 evenings. 1 charge.',
            'lines' => [
                'It weighs 340 grams, so it goes wherever the book goes: sofa, bed, balcony.',
                'Three levels of light. The lowest one is dark enough for a sleeping baby.',
                'It charges by USB-C in two and a half hours, with the cable you already own.',
                'If it is not for you, send it back within 30 days.',
            ],
        ],
        [
            'title' => 'Careful wording (a food supplement: it may not promise anything about health)',
            'hook' => 'Let me tell you what this does not do.',
            'overlay' => 'No promises, just magnesium',
            'lines' => [
                "It won't fix your sleep, your boss or your Monday.",
                'It is magnesium, in a powder that actually tastes of lemon. That is the whole story.',
                "I take it because I don't always eat the way I should. Who does?",
                'A food supplement is no replacement for a varied diet. Read the label, then decide.',
            ],
        ],
        [
            'title' => 'Young and quick, spoken to one person (second-hand clothes app)',
            'hook' => 'Nothing to wear? You have eleven black tops.',
            'overlay' => 'Sell five. Buy one good one.',
            'lines' => [
                'Take a photo, set a price, forget about it. The app nags the buyers so you do not have to.',
                'I sold a jacket I wore exactly once, to a wedding we do not talk about.',
                'Got a coat for it that makes me look like I have my life together.',
                'Go on, open the wardrobe. I will wait.',
            ],
        ],
    ];

    private const MOST_LANGUAGES = 3;

    private const INSTRUCTIONS = <<<'TXT'
        You translate short video ad scripts from English. A creator speaks them to the camera, in everyday language, to one person.

        Translate every script into %s.
        - Write what a native speaker would really say. Where an English joke or turn of phrase does not work, find one that does the same job.
        - Address the viewer the way a friend would in that language, informally, and keep to it through a script.
        - Keep every number, unit and fact. Add no claim and leave none out; where the English is careful, be as careful.
        - The overlay is text on the picture: keep it as short as the English.
        - Keep the number and the order of the scripts and of their lines.
        TXT;

    protected $signature = 'ai:translate-samples {file : The new file to write (Markdown)} {--to=de,sk,hu : Up to three language codes of the app}';

    protected $description = 'Translate five invented scripts with the AI provider and write them to a file to read. Sends only invented texts. Not for production.';

    public function handle(AiProvider $provider): int
    {
        if (app()->isProduction()) {
            $this->error('This does not run in production.');

            return self::FAILURE;
        }
        $file = (string) $this->argument('file');
        $codes = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $this->option('to'))))));
        $unknown = array_diff($codes, array_diff(Locale::UI_LOCALES, ['en']));
        if ($codes === [] || count($codes) > self::MOST_LANGUAGES || $unknown !== []) {
            $this->error('Choose one to three languages of the app, for example --to=de,sk,hu.');

            return self::FAILURE;
        }
        if (file_exists($file) || ! is_dir(dirname($file)) || ! is_writable(dirname($file))) {
            $this->error('The file must be new and its folder must exist.');

            return self::FAILURE;
        }

        $this->line('provider: '.$provider->name());
        $why = $provider->unavailable();
        if ($why !== null) {
            $this->error('not ready: '.$why);

            return self::FAILURE;
        }

        $done = [];
        $micros = 0;
        foreach ($codes as $code) {
            $language = Locale::from($code)->name;
            $this->line("{$language}: asking, this can take a few minutes");
            try {
                $answer = $provider->complete(self::request($language));
            } catch (AiProviderFailure $e) {
                $this->error("{$language}: failed: ".$e->failureCode);

                continue;
            }
            $micros += $provider->price()->cost($answer->inputTokens, $answer->outputTokens);
            $scripts = $answer->outcome === AiAnswer::COMPLETE ? self::read($answer->text) : null;
            if ($scripts === null) {
                $this->error("{$language}: failed: ".($answer->outcome === AiAnswer::COMPLETE ? 'answer_unusable' : $answer->outcome));

                continue;
            }
            $done[$language] = $scripts;
            $this->info("{$language}: done");
        }

        $this->line(sprintf('cost: %.2f US dollars at the list price (not counted on the limits page)', $micros / 1_000_000));
        if ($done === []) {
            $this->error('Nothing was written.');

            return self::FAILURE;
        }
        if (file_put_contents($file, self::page($done, $provider)) === false) {
            $this->error('The file could not be written.');

            return self::FAILURE;
        }
        $this->info('written: '.$file);

        return count($done) === count($codes) ? self::SUCCESS : self::FAILURE;
    }

    private static function request(string $language): AiRequest
    {
        $text = ['type' => 'string'];
        $scripts = [];
        foreach (self::SCRIPTS as $i => $s) {
            $scripts[] = ['number' => $i + 1, 'hook' => $s['hook'], 'overlay' => $s['overlay'], 'lines' => $s['lines']];
        }

        return new AiRequest(
            sprintf(self::INSTRUCTIONS, $language),
            (string) json_encode(['scripts' => $scripts], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            [
                'type' => 'object', 'additionalProperties' => false, 'required' => ['scripts'],
                'properties' => ['scripts' => ['type' => 'array', 'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => ['number', 'hook', 'overlay', 'lines'],
                    'properties' => ['number' => ['type' => 'integer'], 'hook' => $text, 'overlay' => $text, 'lines' => ['type' => 'array', 'items' => $text]],
                ]]],
            ],
            self::MAX_OUTPUT,
        );
    }

    /** @return list<array{hook: string, overlay: string, lines: list<string>}>|null null when a script or a line is missing */
    private static function read(string $json): ?array
    {
        $got = json_decode($json, true);
        $got = is_array($got) ? ($got['scripts'] ?? null) : null;
        if (! is_array($got) || count($got) !== count(self::SCRIPTS)) {
            return null;
        }
        $out = [];
        foreach (self::SCRIPTS as $i => $script) {
            $one = $got[$i] ?? null;
            $lines = is_array($one) ? ($one['lines'] ?? null) : null;
            if (! is_array($one) || ($one['number'] ?? null) !== $i + 1 || ! is_array($lines) || count($lines) !== count($script['lines'])) {
                return null;
            }
            $texts = [$one['hook'] ?? null, $one['overlay'] ?? null, ...array_values($lines)];
            if (array_filter($texts, static fn (mixed $t): bool => ! is_string($t) || trim($t) === '') !== []) {
                return null;
            }
            /** @var list<string> $texts */
            $out[] = ['hook' => $texts[0], 'overlay' => $texts[1], 'lines' => array_slice($texts, 2)];
        }

        return $out;
    }

    /** @param  non-empty-array<string, list<array{hook: string, overlay: string, lines: list<string>}>>  $done */
    private static function page(array $done, AiProvider $provider): string
    {
        $out = "# Five invented scripts, translated by the AI\n\n"
            .'Provider: '.$provider->name().'. Model: '.$provider->model().'. '.now()->toDateString().".\n\n"
            ."All products are invented. Read before PL-9.2: does it sound like a person speaking? Are the jokes alive? Is every number right?\n"
            ."Is the careful script (number 4) still careful?\n";
        if ($provider->name() === 'fake') {
            $out .= "\n**These are sample texts of the pretend provider. They say nothing about quality.**\n";
        }
        foreach (self::SCRIPTS as $i => $script) {
            $out .= "\n## ".($i + 1).". {$script['title']}\n\n";
            $out .= self::one('English (the original)', $script);
            foreach ($done as $language => $scripts) {
                $out .= self::one($language, $scripts[$i]);
            }
        }

        return $out;
    }

    /** @param  array{hook: string, overlay: string, lines: list<string>, ...}  $script */
    private static function one(string $language, array $script): string
    {
        $flat = static fn (string $t): string => trim((string) preg_replace('/\s+/u', ' ', $t));
        $out = "### {$language}\n\n- Hook: ".$flat($script['hook'])."\n- On screen: ".$flat($script['overlay'])."\n";
        foreach ($script['lines'] as $n => $line) {
            $out .= '- Line '.($n + 2).': '.$flat($line)."\n";
        }

        return $out."\n";
    }
}
