<?php

declare(strict_types=1);

use Tests\TestCase;

uses(TestCase::class);

/*
 * PL-6.1 audit. In Pest, a negated matcher given several things passes unless ALL of them hold:
 * `->not->toContain('a', 'b')` and `->not->toHaveKeys(['a', 'b'])` cannot fail when only one is present, and
 * `->not->toHaveKey('a', $x)` / `->not->toContain($needle, 'a message')` read the extra argument as a value. A
 * "must not appear" test written that way can never fail. Write one negation per value instead:
 * `->not->toHaveKey('a')->not->toHaveKey('b')`.
 */

/** @return list<string> the top-level arguments of the call that starts at $offset (just after the opening parenthesis) */
function negationArguments(string $source, int $offset): array
{
    $args = [];
    $current = '';
    $depth = 0;
    $quote = null;
    for ($i = $offset, $n = strlen($source); $i < $n; $i++) {
        $c = $source[$i];
        if ($quote !== null) {
            $current .= $c;
            if ($c === '\\') {
                $current .= $source[++$i];
            } elseif ($c === $quote) {
                $quote = null;
            }

            continue;
        }
        if ($c === '"' || $c === "'") {
            $quote = $c;
            $current .= $c;
        } elseif (in_array($c, ['(', '[', '{'], true)) {
            $depth++;
            $current .= $c;
        } elseif (in_array($c, [')', ']', '}'], true)) {
            if ($depth === 0) {
                break;
            }
            $depth--;
            $current .= $c;
        } elseif ($c === ',' && $depth === 0) {
            $args[] = trim($current);
            $current = '';
        } else {
            $current .= $c;
        }
    }
    if (trim($current) !== '') {
        $args[] = trim($current);
    }

    return $args;
}

/** @return list<string> "file:line matcher" for every negation that can never fail */
function vacuousNegations(string $source, string $label): array
{
    $hits = [];
    preg_match_all('/->not->(toContain|toHaveKey|toHaveKeys|toHaveProperty)\(/', $source, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[1] as $i => [$matcher]) {
        $end = $matches[0][$i][1] + strlen($matches[0][$i][0]);
        $args = negationArguments($source, $end);
        if ($matcher === 'toHaveKeys' || count($args) >= 2) {
            $hits[] = $label.':'.(substr_count($source, "\n", 0, $matches[0][$i][1]) + 1).' '.$matcher;
        }
    }

    return $hits;
}

it('finds the pattern it guards against (so the guard cannot go blind)', function (): void {
    $bad = '<?php expect($x)->not->toContain(\'a\', \'b\'); expect($y)->not->toHaveKeys([\'a\']); expect($z)->not->toHaveKey(\'k\', 1);';
    expect(vacuousNegations($bad, 'sample'))->toHaveCount(3);

    $good = '<?php expect($x)->not->toContain(\'a\')->not->toContain(\'b\'); expect($y)->not->toHaveKey(\'a\')->not->toHaveKey(array_key_first([1]));';
    expect(vacuousNegations($good, 'sample'))->toBe([]);
});

it('has no negated matcher in the test tree that can never fail', function (): void {
    $hits = [];
    $root = base_path('tests');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php' || $file->getRealPath() === __FILE__) {
            continue;
        }
        array_push($hits, ...vacuousNegations((string) file_get_contents($file->getPathname()), str_replace($root.'/', '', $file->getPathname())));
    }

    expect($hits)->toBe([]);
});
