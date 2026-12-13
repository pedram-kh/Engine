<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Strategy\Services\StrategyText;

/**
 * The checks on what comes back (PL-9.1, plan §6). The form is checked, never repaired by guessing: a wrong shape or a text that is too long is
 * a {@see BadAnswer} and the run saves nothing. Links, e-mail addresses, tags and code are taken out of a text; a draft is plain words.
 */
final class IncomingText
{
    /** Also when it is glued to a word. `data:` only as an address (`data:text/html`): "real data: nine of ten" is plain words. */
    private const LINK = '~(?:https?://|ftp://|javascript:|mailto:|data:[a-z]+/|\bwww\.)[^\s<>"]*~iu';

    private const EMAIL = '~[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}\-]+(?:\.[\p{L}\p{N}\-]+)+~u';

    private const TAG = '~</?[a-z!][^>]*>~iu';

    /**
     * @param  list<string>  $keys  exactly these, no other
     * @return array<string, mixed>
     */
    public static function object(mixed $value, array $keys): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new BadAnswer('not_an_object');
        }
        if (array_diff($keys, array_keys($value)) !== [] || array_diff(array_keys($value), $keys) !== []) {
            throw new BadAnswer('wrong_fields');
        }

        return $value;
    }

    /** @return list<mixed> */
    public static function items(mixed $value, int $max): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new BadAnswer('not_a_list');
        }
        if ($value === []) {
            throw new BadAnswer('empty');
        }
        if (count($value) > $max) {
            throw new BadAnswer('too_many');
        }

        return $value;
    }

    /** @return array<string, mixed> */
    public static function json(string $text): array
    {
        $decoded = json_decode(trim($text), true, 16);
        if (! is_array($decoded)) {
            throw new BadAnswer('not_json');
        }

        return $decoded;
    }

    /** Plain text of at most `$max` characters, or null when nothing is left of it. */
    public static function text(mixed $value, int $max, bool $oneLine = false): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            throw new BadAnswer('not_a_text');
        }
        $text = StrategyText::clean($value) ?? '';
        // Taking one thing out can put another together, so until nothing changes; what still looks like one after that is refused.
        for ($i = 0; $i < 5; $i++) {
            $before = $text;
            $text = (string) preg_replace('~!?\[([^\]]*)\]\([^)]*\)~u', '$1', $text);
            $text = str_replace(['```', '`'], '', $text);
            $text = (string) preg_replace([self::TAG, self::LINK, self::EMAIL], '', $text);
            if ($text === $before) {
                break;
            }
        }
        foreach ([self::TAG, self::LINK, self::EMAIL] as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                throw new BadAnswer('not_plain');
            }
        }
        $text = (string) preg_replace($oneLine ? '~\s+~u' : '~[ \t]+~u', ' ', $text);
        $text = StrategyText::clean($text);
        if ($text !== null && mb_strlen($text) > $max) {
            throw new BadAnswer('too_long');
        }

        return $text;
    }
}
