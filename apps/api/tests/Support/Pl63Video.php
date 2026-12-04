<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * PL-6.3: tiny REAL ISO base media files, written box by box (no ffmpeg, nothing copied from anywhere): an `ftyp`, a `moov` holding a
 * movie header, an `mdat` of filler. They are what the sniffer accepts and what a browser's file picker would call a video file;
 * they do not play (no tracks): tests and the sniffer need the boxes, not pictures.
 */
final class Pl63Video
{
    public static function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }

    /** @param  'mp4'|'mov'  $kind */
    public static function bytes(string $kind = 'mp4', int $mdatBytes = 2048, bool $moovFirst = false): string
    {
        $ftyp = $kind === 'mov'
            ? self::box('ftyp', 'qt  '.pack('N', 0).'qt  ')
            : self::box('ftyp', 'isom'.pack('N', 512).'isomiso2avc1mp41');
        $mvhd = self::box('mvhd', str_repeat("\0", 100));
        $moov = self::box('moov', $mvhd);
        $mdat = self::box('mdat', str_repeat('x', $mdatBytes));

        return $ftyp.($moovFirst ? $moov.$mdat : $mdat.$moov);
    }

    /** The same file padded with an `free` box to exactly this many bytes (for part-size tests). */
    /** @param  'mp4'|'mov'  $kind */
    public static function ofSize(int $size, string $kind = 'mp4'): string
    {
        $base = self::bytes($kind, 16);
        $pad = $size - strlen($base) - 8;
        if ($pad < 0) {
            throw new \InvalidArgumentException('size too small');
        }

        return substr($base, 0, strlen($base) - strlen(self::box('moov', self::box('mvhd', str_repeat("\0", 100))))).self::box('free', str_repeat('p', $pad))
            .self::box('moov', self::box('mvhd', str_repeat("\0", 100)));
    }
}
