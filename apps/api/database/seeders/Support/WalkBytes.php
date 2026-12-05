<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

/**
 * PL-6X.1: tiny valid files for the walk and staging seeds, built byte by byte (nothing is read from disk, nothing is copied from
 * anywhere, nothing shows a person). They are what the byte sniffer accepts: a JPEG, an M4A, an MP3 and a WAV, and a one-page PDF.
 */
final class WalkBytes
{
    public static function jpg(): string
    {
        return "\xFF\xD8\xFF\xE0".str_repeat("\x11", 200)."\xFF\xD9";
    }

    public static function wav(): string
    {
        return 'RIFF'.pack('V', 4 + 24 + 8 + 400).'WAVE'.'fmt '.pack('V', 16).pack('vvVVvv', 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 400).str_repeat("\x01", 400);
    }

    public static function mp3(): string
    {
        $frame = "\xFF\xFB\x90\x00".str_repeat("\x00", 417 - 4);

        return "ID3\x04\x00\x00\x00\x00\x00\x00".$frame.$frame.$frame;
    }

    public static function m4a(): string
    {
        $pad = str_repeat("\x00", 200);

        return self::box('ftyp', "M4A \x00\x00\x00\x00M4A mp42isom").self::box('moov', $pad).self::box('mdat', $pad);
    }

    public static function pdf(): string
    {
        return "%PDF-1.7\n".str_repeat('a', 100)."\n%%EOF";
    }

    private static function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }
}
