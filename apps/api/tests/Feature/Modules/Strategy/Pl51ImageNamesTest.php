<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\ScriptFixtures as SF;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 A5: a reference image whose file name has characters a path or a query would treat as special (`=`, `&`, `#`, `?`, `%`, spaces,
 * the narrow no-break space macOS puts before "AM"/"PM" and before a time, quotes, dots, slashes, a very long name) goes through the
 * whole path: the reservation, the presign, the stored object, the verify. The stored key is made of ulids only and never carries a part
 * of the name.
 */

beforeEach(fn () => Storage::fake('media'));

/** @return list<array{string}> */
function pl51OddNames(): array
{
    return [
        ['portal.localhost_5175_b_wfzsbs3paf9u53yw_w_01M8R3S40ZX50T17R39SRRWXVS_section=concepts&market=01M8R3S40ZX50T17R39SRRWXVS.png'],
        ['Screenshot 2026-12-01 at 19.35.00.png'],
        ["Screenshot 2026-12-01 at 7.35.00\u{202F}PM.png"],
        ['a b  c.png'],
        ['100% real #1 ? yes.png'],
        ['../../etc/passwd.png'],
        ['quo"te\'s <b>x</b>.png'],
        [str_repeat('long-name-', 24).'.png'],
        ["tab\there.png"],
    ];
}

it('A5: concept images accept file names with =, &, spaces, U+202F, %, # and ?; the key never carries the name', function (string $name): void {
    $w = S::world();
    $id = C::make($w, C::persona($w));
    $bytes = C::png();

    $done = C::upload($w, $id, $bytes, 'image/png', $name)->assertCreated();
    expect($done->json('data'))->not->toHaveKey('storage_key')->and($done->json('data'))->not->toHaveKey('thumb_key');

    $row = WaveConceptImage::query()->firstOrFail();
    expect($row->storage_key)->toMatch('#^agencies/[0-9A-Z]{26}/brands/[0-9A-Z]{26}/waves/[0-9A-Z]{26}/concepts/[0-9A-Z]{26}/images/[0-9A-Z]{26}\.png$#')
        ->and($row->original_filename)->not->toBe('')
        ->and(mb_strlen((string) $row->original_filename))->toBeLessThanOrEqual(255);
    Storage::disk('media')->assertExists((string) $row->storage_key);
})->with(pl51OddNames());

it('A5: script images (hook and line) accept the same names: reservation, presign, verify; the key never carries the name', function (string $name): void {
    $w = SF::world();
    $id = SF::api($w);
    $script = WaveScript::query()->where('ulid', $id)->firstOrFail();
    $line = SF::line($script, 0, 'x');
    $hook = SF::hooksOf($script)[0];
    $bytes = SF::png();

    foreach ([['line', $line->ulid], ['hook', $hook->ulid]] as [$block, $owner]) {
        $init = S::call($w['staff'], 'POST', SF::url($w, "{$id}/images/uploads/init"), [
            'block' => $block, 'id' => $owner, 'mime_type' => 'image/png', 'declared_bytes' => strlen($bytes), 'original_filename' => $name,
        ])->assertCreated();
        // The presigned address is the server's own; the object key inside it is ulids, never the name.
        foreach (['portal.localhost', 'Screenshot', 'section='] as $piece) {
            expect(str_contains((string) $init->json('data.upload_url'), $piece))->toBeFalse();
        }
        expect((string) $init->json('data.upload_id'))->toMatch('#^agencies/[0-9A-Z]{26}/.+/scripts/[0-9A-Z]{26}/images/[0-9A-Z]{26}\.png$#');
        Storage::disk('media')->put((string) $init->json('data.upload_id'), $bytes);
        S::call($w['staff'], 'POST', SF::url($w, "{$id}/images/uploads/complete"), ['upload_id' => $init->json('data.upload_id')])->assertCreated();
        SF::rearm();
    }

    expect(WaveScriptImage::query()->where('status', WaveScriptImage::READY)->count())->toBe(2);
    foreach (WaveScriptImage::query()->get() as $row) {
        foreach (['=', '&', ' ', "\u{202F}"] as $piece) {
            expect(str_contains((string) $row->storage_key, $piece))->toBeFalse();
        }
    }
})->with(pl51OddNames());

it('A5: the start-up check of the object store refuses the local-files driver in plain words (a browser upload cannot reach it)', function (): void {
    $this->artisan('media:check-store')
        ->expectsOutputToContain('local-files driver')
        ->assertExitCode(1);
});
