<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * PL-6X.1: tiny valid files, built byte by byte (nothing is read from disk), for the tests that upload through the storage fake.
 * The same builders as tests/Unit/Core/Storage/ByteSnifferTest.php.
 */
final class ByteFixtures
{
    public static function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }

    public static function zip(array $names): string
    {
        $out = '';
        $cd = '';
        foreach ($names as $name) {
            $data = 'x';
            $crc = crc32($data);
            $local = "PK\x03\x04".pack('vvvvvVVVvv', 20, 0, 0, 0, 0, $crc, 1, 1, strlen($name), 0).$name.$data;
            $cd .= "PK\x01\x02".pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 0, 0, 0, $crc, 1, 1, strlen($name), 0, 0, 0, 0, 0, strlen($out)).$name;
            $out .= $local;
        }

        return $out.$cd."PK\x05\x06".pack('vvvvVVv', 0, 0, count($names), count($names), strlen($cd), strlen($out), 0);
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        $pad = str_repeat("\x00", 200);
        $mp3Frame = "\xFF\xFB\x90\x00".str_repeat("\x00", 417 - 4);   // MPEG1 layer III, 128 kbit/s, 44.1 kHz: 417 bytes
        $wav = 'RIFF'.pack('V', 4 + 24 + 8 + 400).'WAVE'.'fmt '.pack('V', 16).pack('vvVVvv', 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 400).str_repeat("\x01", 400);

        return [
            'pdf' => "%PDF-1.7\n".str_repeat('a', 100)."\n%%EOF",
            'jpg' => "\xFF\xD8\xFF\xE0".str_repeat("\x11", 200)."\xFF\xD9",
            'png' => "\x89PNG\r\n\x1A\n".str_repeat("\x22", 80)."\x00\x00\x00\x00IEND\xAE\x42\x60\x82",
            'gif' => 'GIF89a'.str_repeat("\x33", 20).';',
            'webp' => 'RIFF'.pack('V', 4 + 30).'WEBP'.str_repeat("\x44", 30),
            'zip' => self::zip(['a.txt', 'b.txt']),
            'docx' => self::zip(['[Content_Types].xml', 'word/document.xml']),
            'xlsx' => self::zip(['[Content_Types].xml', 'xl/workbook.xml']),
            'm4a' => self::box('ftyp', "M4A \x00\x00\x00\x00M4A mp42isom").self::box('moov', $pad).self::box('mdat', $pad),
            'heic' => self::box('ftyp', "heic\x00\x00\x00\x00mif1heic").self::box('meta', $pad).self::box('mdat', $pad),
            'mp3' => "ID3\x04\x00\x00\x00\x00\x00\x00".$mp3Frame.$mp3Frame.$mp3Frame,
            'wav' => $wav,
        ];
    }
}
