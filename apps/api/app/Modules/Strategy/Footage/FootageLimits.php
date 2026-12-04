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

    public const int NOTE_MAX = 1000;

    public const int FILENAME_MAX = 255;

    /** Container words the bytes can give. */
    public const string MP4 = 'mp4';

    public const string MOV = 'mov';

    /** @var list<string> the declared types the FIRST filter lets through; the bytes decide at the end. */
    public const array DECLARED_MIME = ['video/mp4', 'video/quicktime'];

    /** @var list<string> a device that declares nothing: the file extension then has to be one of these. */
    public const array BLANK_MIME = ['', 'application/octet-stream'];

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
