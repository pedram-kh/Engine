<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Strategy\Services\ScriptEstimate;

/**
 * The two checks of a translation against its English original (PL-9.2, rulings T3 and T4 of 2026-12-14). Kept with the draft is only what they
 * need: the numbers of each field and, for a line on the screen, how many words it has. Never the original text.
 *
 * WHAT IT CANNOT DO: only numbers in digits are compared. "Ninety seconds" is a word, another in every language, and nobody here checks it.
 * A translation that writes "12" as a word is marked too: a person looks, and may accept it.
 */
final class AgainstOriginal
{
    /** 340; 2.5 and 2,5; 10,000 and 10 000; 7:30. A sign between two digits belongs to the number; a space only before three digits. */
    private const NUMBER = '~(?:(?<!\d)\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3}(?!\d))+|\d+)(?:[.,:\'’]\d+)*~u';

    /** An on-screen line of fewer words cannot be "much shorter": "So good" is one word in many languages. */
    private const ENOUGH_WORDS = 3;

    /**
     * @param  array<string, string>  $originals  field of the draft => the English text
     * @return array{numbers: array<string, list<string>>, words: array<string, int>}
     */
    public static function checks(array $originals): array
    {
        $numbers = [];
        $words = [];
        foreach ($originals as $field => $text) {
            $found = self::numbers($text);
            if ($found !== []) {
                $numbers[$field] = $found;
            }
            if (self::onScreen($field)) {
                $words[$field] = ScriptEstimate::words($text);
            }
        }

        return ['numbers' => $numbers, 'words' => $words];
    }

    /**
     * The numbers of a text as their digits only, so that a comma, a point or a space between them makes no difference.
     *
     * @return list<string>
     */
    public static function numbers(string $text): array
    {
        preg_match_all(self::NUMBER, $text, $found);

        return array_map(static fn (string $n): string => (string) preg_replace('/\D/', '', $n), $found[0]);
    }

    /**
     * T4: the fields where a number of the original is not there as often as it was. A field a person emptied is not judged.
     *
     * @param  array<string, mixed>|null  $checks
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    public static function numbersMissing(?array $checks, array $content): array
    {
        $out = [];
        foreach (is_array($checks['numbers'] ?? null) ? $checks['numbers'] : [] as $field => $wanted) {
            $text = $content[$field] ?? null;
            if (! is_string($text) || ! is_array($wanted)) {
                continue;
            }
            $there = array_count_values(self::numbers($text));
            foreach (array_count_values($wanted) as $number => $times) {
                if (($there[$number] ?? 0) < $times) {
                    $out[] = (string) $field;
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * T3: the on-screen lines to look at: a number is missing, or at most half of the words are left.
     *
     * @param  array<string, mixed>|null  $checks
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    public static function onScreenToCheck(?array $checks, array $content): array
    {
        $out = array_values(array_filter(self::numbersMissing($checks, $content), self::onScreen(...)));
        foreach (is_array($checks['words'] ?? null) ? $checks['words'] : [] as $field => $words) {
            $text = $content[$field] ?? null;
            if (is_string($text) && is_int($words) && $words >= self::ENOUGH_WORDS && 2 * ScriptEstimate::words($text) <= $words) {
                $out[] = (string) $field;
            }
        }

        return array_values(array_unique($out));
    }

    private static function onScreen(string $field): bool
    {
        return str_ends_with($field, '_overlay');
    }
}
