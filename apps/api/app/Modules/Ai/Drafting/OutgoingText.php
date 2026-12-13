<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

/**
 * What is done to free text before it is sent (PL-9.1, plan §6): e-mail addresses, links and phone numbers are blanked. Names of people in free
 * text CANNOT be found reliably and can go out; the privacy text has to say so.
 */
final class OutgoingText
{
    public static function blank(string $text): string
    {
        // Links first: one can hold an address (mailto:) or a long number. Access links in particular must not leave.
        $text = (string) preg_replace('~(?:https?://|ftp://|mailto:|\bwww\.)[^\s<>"]+~iu', '[link]', $text);
        $text = (string) preg_replace('~[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}\-]+(?:\.[\p{L}\p{N}\-]+)+~u', '[email]', $text);

        // Nine digits or more, written together or with the usual separators. Years, prices and "10 000 000" stay.
        return (string) preg_replace_callback('~(?<![\p{L}\p{N}])\+?\(?\d(?:[\s().\-/]{0,3}\d){8,}(?!\p{N})~u', static fn (array $m): string => '[number]', $text);
    }

    /** The labelled block a model reads as data. A client's text cannot close it: every `<` and `>` inside is written as a code. */
    public static function block(mixed $data): string
    {
        return '<data>'.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR).'</data>';
    }
}
