<?php

declare(strict_types=1);

use App\Core\Storage\ByteSniffer;

/**
 * PL-6X.1: what each accepted type must look like in its BYTES, and that every kind refuses every other kind's bytes, a cut-short file,
 * an empty file and plain text. Fixtures are built here, byte by byte; nothing is read from disk.
 */
function sn_box(string $type, string $payload): string
{
    return pack('N', 8 + strlen($payload)).$type.$payload;
}

function sn_zip(array $names): string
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
function sn_fixtures(): array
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
        'zip' => sn_zip(['a.txt', 'b.txt']),
        'docx' => sn_zip(['[Content_Types].xml', 'word/document.xml']),
        'xlsx' => sn_zip(['[Content_Types].xml', 'xl/workbook.xml']),
        'm4a' => sn_box('ftyp', "M4A \x00\x00\x00\x00M4A mp42isom").sn_box('moov', $pad).sn_box('mdat', $pad),
        'heic' => sn_box('ftyp', "heic\x00\x00\x00\x00mif1heic").sn_box('meta', $pad).sn_box('mdat', $pad),
        'mp3' => "ID3\x04\x00\x00\x00\x00\x00\x00".$mp3Frame.$mp3Frame.$mp3Frame,
        'wav' => $wav,
    ];
}

function sn_is(string $kind, string $bytes): bool
{
    return ByteSniffer::is($kind, strlen($bytes), static fn (int $start, int $length): string => (string) substr($bytes, $start, $length));
}

it('accepts each kind only for its own bytes', function (): void {
    $fixtures = sn_fixtures();
    foreach ($fixtures as $kind => $bytes) {
        foreach (array_keys($fixtures) as $asked) {
            // A docx and an xlsx are also valid zips: that is what they are.
            $expected = $kind === $asked || ($asked === 'zip' && in_array($kind, ['docx', 'xlsx'], true));
            expect(sn_is($asked, $bytes))->toBe($expected, "bytes of {$kind} asked as {$asked}");
        }
    }
});

it('refuses plain text, an empty file, a html page and a renamed script as every kind', function (): void {
    foreach (array_keys(sn_fixtures()) as $kind) {
        foreach (['', 'hello world', str_repeat('A', 5000), '<html><script>alert(1)</script></html>'.str_repeat(' ', 200), "#!/bin/sh\nrm -rf /\n".str_repeat('#', 200)] as $bytes) {
            expect(sn_is($kind, $bytes))->toBeFalse("text as {$kind}");
        }
    }
});

it('refuses every kind cut short by one byte or by half', function (): void {
    foreach (sn_fixtures() as $kind => $bytes) {
        if ($kind === 'mp3') {
            continue;   // an MP3 has no end marker: a cut is not detectable (see the next test, which pins that honestly)
        }
        expect(sn_is($kind, substr($bytes, 0, -1)))->toBeFalse("{$kind} minus one byte");
        expect(sn_is($kind, substr($bytes, 0, intdiv(strlen($bytes), 2))))->toBeFalse("{$kind} cut in half");
    }
});

it('refuses a zip whose directory is damaged, and a docx without its content types', function (): void {
    $zip = sn_zip(['a.txt']);
    $at = strpos($zip, "PK\x01\x02");
    expect($at)->not->toBeFalse();
    expect(sn_is('zip', substr_replace($zip, 'XX', (int) $at, 2)))->toBeFalse();
    expect(sn_is('docx', sn_zip(['word/document.xml'])))->toBeFalse();
});

it('refuses an mp4 video and a quicktime movie as audio', function (): void {
    $pad = str_repeat("\x00", 200);
    $mp4 = sn_box('ftyp', "isom\x00\x00\x02\x00isomiso2mp41").sn_box('moov', $pad).sn_box('mdat', $pad);
    $mov = sn_box('ftyp', "qt  \x00\x00\x00\x00qt  ").sn_box('moov', $pad).sn_box('mdat', $pad);
    expect(sn_is('m4a', $mp4))->toBeFalse()->and(sn_is('m4a', $mov))->toBeFalse()->and(sn_is('heic', $mp4))->toBeFalse();
});

it('refuses an mp3 frame with a bad header and a wav with an unknown format', function (): void {
    $f = sn_fixtures();
    expect(sn_is('mp3', substr_replace($f['mp3'], "\xFF\xFB\xF0\x00", 10, 4)))->toBeFalse();
    expect(sn_is('wav', substr_replace($f['wav'], pack('v', 99), 20, 2)))->toBeFalse();
});

it('says plainly that a cut-short mp3 is not detectable, while a first frame that is wrong still is', function (): void {
    $mp3 = sn_fixtures()['mp3'];
    expect(sn_is('mp3', substr($mp3, 0, 700)))->toBeTrue()
        ->and(sn_is('mp3', substr($mp3, 0, 60)))->toBeFalse();
});
