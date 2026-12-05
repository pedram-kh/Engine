<?php

declare(strict_types=1);

namespace App\Core\Storage;

use App\Modules\Strategy\Footage\FootageSniffer;
use Closure;

/**
 * PL-6X.1: decides from the BYTES what a stored object is. The file name and the declared type play no part. Every method answers true or
 * false for ONE kind; none decodes media, reads a codec or a duration, and none reads the whole file: a few small ranged reads (the
 * head, the tail, one header per box or chunk). The footage sniffer ({@see FootageSniffer}) keeps MP4 and MOV.
 *
 * `$read` is `($start, $length)` => the bytes (fewer at the end of the file); `$size` is the object's size in bytes.
 * What each check proves and does not prove is written on the method: these are structure checks, not a virus scan.
 */
final class ByteSniffer
{
    private const int MAX_HOPS = 64;

    /** A zip's central directory is read whole up to this size; a bigger one is refused (it is not a document). */
    private const int MAX_ZIP_DIRECTORY = 1_048_576;

    /** @var list<string> */
    private const array M4A_BRANDS = ['M4A ', 'M4B '];

    /** @var list<string> */
    private const array HEIC_BRANDS = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'mif1', 'msf1'];

    /** @param  Closure(int, int): string  $read */
    public static function is(string $kind, int $size, Closure $read): bool
    {
        return match ($kind) {
            'pdf' => self::pdf($size, $read),
            'jpg' => self::jpeg($size, $read),
            'png' => self::png($size, $read),
            'gif' => self::gif($size, $read),
            'webp' => self::webp($size, $read),
            'zip' => self::zipEntries($size, $read) !== null,
            'docx' => self::zipHas($size, $read, 'word/document.xml'),
            'xlsx' => self::zipHas($size, $read, 'xl/workbook.xml'),
            'm4a' => self::isoBmff($size, $read, self::M4A_BRANDS, ['moov', 'mdat']),
            'heic' => self::isoBmff($size, $read, self::HEIC_BRANDS, ['meta', 'mdat']),
            'mp3' => self::mp3($size, $read),
            'wav' => self::wav($size, $read),
            default => false,
        };
    }

    /** `%PDF-` at the start and an `%%EOF` marker in the last 1 KiB. */
    public static function pdf(int $size, Closure $read): bool
    {
        if ($size < 16 || $read(0, 5) !== '%PDF-') {
            return false;
        }

        return str_contains($read(max(0, $size - 1024), 1024), '%%EOF');
    }

    /** `FF D8 FF` at the start and an end-of-image marker `FF D9` in the last 256 KiB (a camera may append data after it). */
    public static function jpeg(int $size, Closure $read): bool
    {
        if ($size < 125 || $read(0, 3) !== "\xFF\xD8\xFF") {
            return false;
        }

        return str_contains($read(max(0, $size - 262144), 262144), "\xFF\xD9");
    }

    /** The 8-byte signature and the 12-byte `IEND` chunk at the very end. */
    public static function png(int $size, Closure $read): bool
    {
        if ($size < 67 || $read(0, 8) !== "\x89PNG\r\n\x1A\n") {
            return false;
        }

        return $read($size - 12, 12) === "\x00\x00\x00\x00IEND\xAE\x42\x60\x82";
    }

    /** `GIF87a` or `GIF89a` at the start and the `;` trailer byte at the very end. */
    public static function gif(int $size, Closure $read): bool
    {
        if ($size < 14 || ! in_array($read(0, 6), ['GIF87a', 'GIF89a'], true)) {
            return false;
        }

        return $read($size - 1, 1) === ';';
    }

    /** `RIFF`, a size, `WEBP`; the RIFF size must fit inside the file. */
    public static function webp(int $size, Closure $read): bool
    {
        if ($size < 30) {
            return false;
        }
        $h = $read(0, 12);
        if (strlen($h) < 12 || substr($h, 0, 4) !== 'RIFF' || substr($h, 8, 4) !== 'WEBP') {
            return false;
        }
        $n = unpack('V', substr($h, 4, 4));

        return is_array($n) && (int) $n[1] + 8 <= $size && (int) $n[1] >= 22;
    }

    /**
     * The file names of a zip, read from its central directory (the last 64 KiB hold the end record). Null when it is not a zip, is
     * cut short, or has a directory too large to be a document. Proves a well-formed zip directory; it does not unpack anything.
     *
     * @param  Closure(int, int): string  $read
     * @return list<string>|null
     */
    public static function zipEntries(int $size, Closure $read): ?array
    {
        if ($size < 22 || $read(0, 2) !== 'PK') {
            return null;
        }
        $tailLen = min($size, 65557);
        $tail = $read($size - $tailLen, $tailLen);
        $at = strrpos($tail, "PK\x05\x06");
        if ($at === false || strlen($tail) - $at < 22) {
            return null;
        }
        $eocd = unpack('vdisk/vcdisk/vonDisk/vtotal/VcdSize/VcdOffset/vcommentLen', substr($tail, $at + 4, 18));
        if (! is_array($eocd) || $eocd['disk'] !== 0 || $eocd['cdisk'] !== 0 || $eocd['total'] === 0xFFFF || $eocd['cdOffset'] === 0xFFFFFFFF) {
            return null;
        }
        $cdSize = (int) $eocd['cdSize'];
        $cdOffset = (int) $eocd['cdOffset'];
        if ($cdSize < 46 || $cdSize > self::MAX_ZIP_DIRECTORY || $cdOffset + $cdSize > $size) {
            return null;
        }
        $cd = $read($cdOffset, $cdSize);
        if (strlen($cd) < $cdSize) {
            return null;
        }
        $names = [];
        $p = 0;
        while ($p + 46 <= $cdSize) {
            if (substr($cd, $p, 4) !== "PK\x01\x02") {
                return null;
            }
            $f = unpack('vnameLen/vextraLen/vcommentLen', substr($cd, $p + 28, 6));
            if (! is_array($f)) {
                return null;
            }
            $names[] = substr($cd, $p + 46, (int) $f['nameLen']);
            $p += 46 + (int) $f['nameLen'] + (int) $f['extraLen'] + (int) $f['commentLen'];
        }

        return $p === $cdSize && count($names) === (int) $eocd['total'] ? $names : null;
    }

    /**
     * MP3 has no end marker, so a cut-short MP3 is NOT detectable here (only a bad or missing first frame is refused).
     * MP3: an optional ID3v2 tag, then an MPEG audio frame (layer III) whose length is valid and which is followed by another frame
     * header, or by at most 256 bytes (a trailing tag). Proves a real first frame; it does not decode audio.
     */
    public static function mp3(int $size, Closure $read): bool
    {
        if ($size < 128) {
            return false;
        }
        $pos = 0;
        $head = $read(0, 10);
        if (strlen($head) === 10 && str_starts_with($head, 'ID3')) {
            $s = array_map('ord', str_split(substr($head, 6, 4)));
            if (($s[0] | $s[1] | $s[2] | $s[3]) & 0x80 || ord($head[3]) === 0xFF) {
                return false;
            }
            $pos = 10 + (($s[0] << 21) | ($s[1] << 14) | ($s[2] << 7) | $s[3]);
        }
        $len = self::mp3FrameLength($read($pos, 4));
        if ($len === null || $pos + $len > $size) {
            return false;
        }
        $rest = $size - ($pos + $len);
        if ($rest <= 256) {
            return true;
        }

        return self::mp3FrameLength($read($pos + $len, 4)) !== null;
    }

    /** WAV: `RIFF`, a size, `WAVE`, then a `fmt ` chunk of a known audio format and a `data` chunk, hopped chunk by chunk. */
    public static function wav(int $size, Closure $read): bool
    {
        if ($size < 44) {
            return false;
        }
        $h = $read(0, 12);
        if (strlen($h) < 12 || substr($h, 0, 4) !== 'RIFF' || substr($h, 8, 4) !== 'WAVE') {
            return false;
        }
        $fmt = false;
        $pos = 12;
        for ($hop = 0; $hop < self::MAX_HOPS && $pos + 8 <= $size; $hop++) {
            $c = $read($pos, 8);
            if (strlen($c) < 8) {
                return false;
            }
            $id = substr($c, 0, 4);
            $n = unpack('V', substr($c, 4, 4));
            $len = is_array($n) ? (int) $n[1] : 0;
            if ($id === 'fmt ') {
                $f = $read($pos + 8, 2);
                $tag = strlen($f) === 2 ? unpack('v', $f) : false;
                if ($len < 16 || ! is_array($tag) || ! in_array((int) $tag[1], [1, 3, 0xFFFE, 0x55], true)) {
                    return false;
                }
                $fmt = true;
            } elseif ($id === 'data') {
                // A recorder that streams writes 0xFFFFFFFF; otherwise the chunk must fit inside the file (a cut-short upload does not).
                return $fmt && $len > 0 && ($len === 0xFFFFFFFF || $pos + 8 + $len <= $size);
            }
            $pos += 8 + $len + ($len & 1);
        }

        return false;
    }

    /** @param  Closure(int, int): string  $read */
    private static function zipHas(int $size, Closure $read, string $entry): bool
    {
        $names = self::zipEntries($size, $read);

        return $names !== null && in_array('[Content_Types].xml', $names, true) && in_array($entry, $names, true);
    }

    /**
     * An ISO base media file (`ftyp` first, the major or a compatible brand in `$brands`) whose top-level boxes include every box in
     * `$need` and none runs past the end of the file. Used for M4A audio (`moov` + `mdat`) and HEIC pictures (`meta` + `mdat`).
     *
     * @param  list<string>  $brands
     * @param  list<string>  $need
     * @param  Closure(int, int): string  $read
     */
    private static function isoBmff(int $size, Closure $read, array $brands, array $need): bool
    {
        if ($size < 32) {
            return false;
        }
        $head = $read(0, 16);
        if (strlen($head) < 16 || substr($head, 4, 4) !== 'ftyp') {
            return false;
        }
        $ftypSize = self::boxSize($head, 0, $size);
        if ($ftypSize === null || $ftypSize < 16 || $ftypSize > 4096) {
            return false;
        }
        $ftyp = $read(0, $ftypSize);
        if (strlen($ftyp) < $ftypSize) {
            return false;
        }
        $found = [substr($ftyp, 8, 4)];
        for ($i = 16; $i + 4 <= $ftypSize; $i += 4) {
            $found[] = substr($ftyp, $i, 4);
        }
        if (array_intersect($found, $brands) === []) {
            return false;
        }
        $seen = array_fill_keys($need, false);
        $pos = $ftypSize;
        for ($hop = 0; $hop < self::MAX_HOPS && $pos < $size; $hop++) {
            $header = $read($pos, 16);
            if (strlen($header) < 8) {
                return false;
            }
            $type = substr($header, 4, 4);
            if (preg_match('/\A[\x20-\x7E\xA9]{4}\z/', $type) !== 1) {
                return false;
            }
            $len = self::boxSize($header, $pos, $size);
            if ($len === null || $len < 8 || $pos + $len > $size) {
                return false;
            }
            if (array_key_exists($type, $seen)) {
                $seen[$type] = true;
            }
            if (! in_array(false, $seen, true)) {
                return true;
            }
            $pos += $len;
        }

        return ! in_array(false, $seen, true);
    }

    private static function mp3FrameLength(string $h): ?int
    {
        if (strlen($h) < 4) {
            return null;
        }
        $b1 = ord($h[1]);
        $b2 = ord($h[2]);
        if (ord($h[0]) !== 0xFF || ($b1 & 0xE0) !== 0xE0) {
            return null;
        }
        $version = ($b1 >> 3) & 3;     // 0 = 2.5, 1 = reserved, 2 = 2, 3 = 1
        $layer = ($b1 >> 1) & 3;       // 1 = layer III
        $bitrateIx = ($b2 >> 4) & 15;
        $rateIx = ($b2 >> 2) & 3;
        if ($version === 1 || $layer !== 1 || $bitrateIx === 0 || $bitrateIx === 15 || $rateIx === 3) {
            return null;
        }
        $mpeg1 = [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320];
        $mpeg2 = [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
        $rates = $version === 3 ? [44100, 48000, 32000] : ($version === 2 ? [22050, 24000, 16000] : [11025, 12000, 8000]);
        $bitrate = ($version === 3 ? $mpeg1 : $mpeg2)[$bitrateIx] * 1000;
        $pad = ($b2 >> 1) & 1;

        return (int) floor(($version === 3 ? 144 : 72) * $bitrate / $rates[$rateIx]) + $pad;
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
