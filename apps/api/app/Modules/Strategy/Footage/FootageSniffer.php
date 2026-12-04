<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use Closure;

/**
 * PL-6.3: decides from the BYTES whether an uploaded object is an MP4 or a MOV (an ISO base media file: a `ftyp` box first, then
 * boxes up to a `moov` and an `mdat`). The name and the declared type play no part. It never decodes, never reads a codec, a size in
 * pixels or a duration: a clip of any codec (H.264, HEVC, HDR) and any resolution passes; a text file, a picture, a zip, a truncated
 * file or a bare `ftyp` header does not.
 *
 * It reads the file with a few tiny ranged reads (the first box, then one 16-byte read per box header, hopping over the big
 * `mdat`): never the whole file.
 */
final class FootageSniffer
{
    private const int MAX_HOPS = 64;

    private const int MAX_FTYP = 4096;

    /** Major or compatible brands of an MP4 family file (a video container that is not QuickTime). */
    private const array MP4_BRANDS = [
        'isom', 'iso2', 'iso3', 'iso4', 'iso5', 'iso6', 'iso7', 'iso8', 'iso9', 'isoa', 'isob', 'mp41', 'mp42', 'mp71', 'avc1', 'M4V ',
        'dash', 'msdh', 'MSNV', 'f4v ', 'hvc1', 'hev1',
    ];

    /**
     * @param  int  $size  the object's size in bytes
     * @param  Closure(int, int): string  $read  `($start, $length)` => the bytes (fewer at the end of the file)
     * @return string|null `mp4`, `mov`, or null when the bytes are not such a file
     */
    public static function container(int $size, Closure $read): ?string
    {
        if ($size < 32) {
            return null;
        }

        $head = $read(0, 16);
        if (strlen($head) < 16 || substr($head, 4, 4) !== 'ftyp') {
            return null;
        }
        $ftypSize = self::boxSize($head, 0, $size);
        if ($ftypSize === null || $ftypSize < 16 || $ftypSize > self::MAX_FTYP) {
            return null;
        }
        $ftyp = $read(0, $ftypSize);
        if (strlen($ftyp) < $ftypSize) {
            return null;
        }
        $major = substr($ftyp, 8, 4);
        $brands = [$major];
        for ($i = 16; $i + 4 <= $ftypSize; $i += 4) {
            $brands[] = substr($ftyp, $i, 4);
        }
        if ($major === 'qt  ') {
            $container = FootageLimits::MOV;
        } elseif (array_intersect($brands, self::MP4_BRANDS) !== []) {
            $container = FootageLimits::MP4;
        } else {
            return null;
        }

        $seen = ['moov' => false, 'mdat' => false];
        $pos = $ftypSize;
        for ($hop = 0; $hop < self::MAX_HOPS && $pos < $size; $hop++) {
            $header = $read($pos, 16);
            if (strlen($header) < 8) {
                return null;
            }
            $type = substr($header, 4, 4);
            if (preg_match('/\A[\x20-\x7E\xA9]{4}\z/', $type) !== 1) {
                return null;
            }
            $boxSize = self::boxSize($header, $pos, $size);
            if ($boxSize === null || $boxSize < 8 || $pos + $boxSize > $size) {
                return null;   // a box that runs past the end: the file is cut short (or not a file of boxes)
            }
            if (isset($seen[$type])) {
                $seen[$type] = true;
            }
            if ($seen['moov'] && $seen['mdat']) {
                return $container;
            }
            $pos += $boxSize;
        }

        return $seen['moov'] && $seen['mdat'] ? $container : null;
    }

    /** The size of the box whose header starts the string at file offset `$pos` (0 means "to the end of the file"). */
    private static function boxSize(string $header, int $pos, int $fileSize): ?int
    {
        $n = unpack('N', substr($header, 0, 4));
        $size = is_array($n) ? (int) $n[1] : 0;
        if ($size === 0) {
            return $fileSize - $pos;
        }
        if ($size === 1) {
            if (strlen($header) < 16) {
                return null;
            }
            $hi = unpack('N', substr($header, 8, 4));
            $lo = unpack('N', substr($header, 12, 4));
            if (! is_array($hi) || ! is_array($lo) || (int) $hi[1] > 0x7FFFFFFF) {
                return null;
            }

            return ((int) $hi[1] << 32) | (int) $lo[1];
        }

        return $size;
    }
}
