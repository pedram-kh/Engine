<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

/**
 * PL-5.1 (ruling 10): the text of a client comment or a reason. Plain text only. The cleaning is `StrategyText::clean` (control
 * characters out, line ends normalised, trimmed) plus the characters that make text lie: the bidirectional overrides and isolates
 * and the zero-width and word-joiner characters. Length in characters, 1 to 1000. Links are text: never fetched, never a link.
 */
final class CommentText
{
    public const int MAX = 1000;

    public static function clean(mixed $value): ?string
    {
        $text = StrategyText::clean($value);
        if ($text === null) {
            return null;
        }
        // U+200B..U+200F (zero width, marks), U+202A..U+202E (embeddings, overrides), U+2060..U+2064, U+2066..U+2069 (isolates), U+FEFF.
        $text = (string) preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text);
        $text = trim($text);

        return $text === '' ? null : $text;
    }

    public static function valid(?string $clean): bool
    {
        return $clean !== null && mb_strlen($clean) <= self::MAX;
    }
}
