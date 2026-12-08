<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

/**
 * PL-7.2 (ruling R3): the one frame the editor's browser captures at upload, as a small picture. Never made on the server.
 *
 * FORMAT: **JPEG only** (`canvas.toBlob('image/jpeg')` works in every browser we serve, Safari included; WebP does not encode in Safari).
 * SIZE: at most {@see self::MAX_BYTES} (256 KiB). DIMENSIONS: each side from {@see self::MIN_SIDE} to {@see self::MAX_SIDE} pixels.
 *
 * {@see self::inspect()} decides from the BYTES: the file starts with a JPEG start-of-image marker, its segments are well formed up to
 * the first start-of-frame header (which carries the height and the width), and it ends with the end-of-image marker. It never decodes the
 * picture. The declared type and the name play no part.
 */
final class AdThumbnail
{
    public const int MAX_BYTES = 262_144;

    public const int MIN_SIDE = 16;

    public const int MAX_SIDE = 640;

    public const string MIME = 'image/jpeg';

    /** A link to show the frame lives as long as a play link. */
    public const int LINK_MINUTES = 15;

    /** An unfinished thumbnail upload is cleaned by the sweeper after this long. */
    public const int IDLE_HOURS = 24;

    /** @return array{width: int, height: int}|null the picture's size, or null when the bytes are not an acceptable JPEG */
    public static function inspect(string $bytes): ?array
    {
        $len = strlen($bytes);
        if ($len < 4 || $len > self::MAX_BYTES || substr($bytes, 0, 3) !== "\xFF\xD8\xFF" || substr($bytes, -2) !== "\xFF\xD9") {
            return null;
        }
        $pos = 2;
        for ($guard = 0; $guard < 512 && $pos + 4 <= $len; $guard++) {
            if ($bytes[$pos] !== "\xFF") {
                return null;
            }
            while ($pos < $len && $bytes[$pos] === "\xFF") {
                $pos++;   // fill bytes
            }
            if ($pos >= $len) {
                return null;
            }
            $marker = ord($bytes[$pos]);
            $pos++;
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue;   // markers with no length
            }
            if ($marker === 0xD9 || $marker === 0xDA) {
                return null;   // end of image, or the picture data, before any frame header
            }
            if ($pos + 2 > $len) {
                return null;
            }
            $segment = (ord($bytes[$pos]) << 8) | ord($bytes[$pos + 1]);
            if ($segment < 2 || $pos + $segment > $len) {
                return null;
            }
            $isFrame = $marker >= 0xC0 && $marker <= 0xCF && ! in_array($marker, [0xC4, 0xC8, 0xCC], true);
            if ($isFrame) {
                if ($segment < 8) {
                    return null;
                }
                $height = (ord($bytes[$pos + 3]) << 8) | ord($bytes[$pos + 4]);
                $width = (ord($bytes[$pos + 5]) << 8) | ord($bytes[$pos + 6]);
                foreach ([$width, $height] as $side) {
                    if ($side < self::MIN_SIDE || $side > self::MAX_SIDE) {
                        return null;
                    }
                }

                return ['width' => $width, 'height' => $height];
            }
            $pos += $segment;
        }

        return null;
    }
}
