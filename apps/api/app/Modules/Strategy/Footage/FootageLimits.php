<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

/**
 * PL-6.3: every number of the footage upload, in one place. A clip is up to 2 GiB (2,147,483,648 bytes, so the "2 GB" a phone shows is
 * never refused), sent in 16 MiB parts straight to the object store; a part's link lives 15 minutes; an upload nobody touched for seven
 * days is abandoned; a link to PLAY lives 15 minutes and a link to DOWNLOAD five.
 */
final class FootageLimits
{
    public const int MAX_BYTES = 2_147_483_648;

    public const int PART_BYTES = 16_777_216;

    /** The object store's own minimum for every part but the last. */
    public const int MIN_PART_BYTES = 5_242_880;

    public const int MAX_PARTS = 10_000;

    /** Part links asked for in one call. */
    public const int SIGN_BATCH = 10;

    public const int PART_URL_MINUTES = 15;

    public const int PLAY_URL_MINUTES = 15;

    public const int DOWNLOAD_URL_MINUTES = 5;

    public const int IDLE_DAYS = 7;

    /** A `completing` row older than this is picked up by the sweeper (the process that set it died). */
    public const int STUCK_MINUTES = 30;

    public const int SAID_MAX = 2000;

    /** PL-6X.1: extra files per script, and the note that goes with one. */
    public const int EXTRAS_PER_SCRIPT = 30;

    public const int EXTRA_NOTE_MAX = 300;

    public const int NOTE_MAX = 1000;

    public const int FILENAME_MAX = 255;

    /** Container words the bytes can give. */
    public const string MP4 = 'mp4';

    public const string MOV = 'mov';

    /** PL-6X.1: the audio words the bytes can give (a hook or a line only; never a B-roll shot). */
    public const string M4A = 'm4a';

    public const string MP3 = 'mp3';

    public const string WAV = 'wav';

    /** @var array<string, string> declared audio type => the container word it must turn out to be */
    public const array AUDIO_MIME = [
        'audio/mp4' => self::M4A, 'audio/x-m4a' => self::M4A, 'audio/m4a' => self::M4A,
        'audio/mpeg' => self::MP3, 'audio/mp3' => self::MP3,
        'audio/wav' => self::WAV, 'audio/x-wav' => self::WAV, 'audio/wave' => self::WAV, 'audio/vnd.wave' => self::WAV,
    ];

    /** @var list<string> */
    public const array AUDIO = [self::M4A, self::MP3, self::WAV];

    /** @var list<string> the declared types the FIRST filter lets through; the bytes decide at the end. */
    public const array DECLARED_MIME = ['video/mp4', 'video/quicktime'];

    /** @var list<string> a device that declares nothing: the file extension then has to be one of these. */
    public const array BLANK_MIME = ['', 'application/octet-stream'];

    /**
     * PL-6X.1: the audio kind a file DECLARES (by its type, or by its extension when the device declares nothing). The bytes decide at the
     * end; this only chooses which check the bytes get. Null: it declares video (or nothing we accept).
     */
    public static function audioKind(string $mime, ?string $name): ?string
    {
        $mime = strtolower(trim($mime));
        if (isset(self::AUDIO_MIME[$mime])) {
            return self::AUDIO_MIME[$mime];
        }
        $ext = $name === null ? '' : strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($mime, self::BLANK_MIME, true) && in_array($ext, self::AUDIO, true) ? $ext : null;
    }

    public static function isAudio(?string $container): bool
    {
        return $container !== null && in_array($container, self::AUDIO, true);
    }

    /** The type a link to a stored clip is served as. */
    public static function mimeOf(?string $container): string
    {
        return match ($container) {
            self::MOV => 'video/quicktime',
            self::M4A => 'audio/mp4',
            self::MP3 => 'audio/mpeg',
            self::WAV => 'audio/wav',
            default => 'video/mp4',
        };
    }

    public static function partCount(int $bytes): int
    {
        return max(1, (int) ceil($bytes / self::PART_BYTES));
    }

    /** The byte length of part $number (1-based) of a file of $bytes. */
    public static function partLength(int $bytes, int $number): int
    {
        $count = self::partCount($bytes);
        if ($number < $count) {
            return self::PART_BYTES;
        }

        return $bytes - (($count - 1) * self::PART_BYTES);
    }
}
