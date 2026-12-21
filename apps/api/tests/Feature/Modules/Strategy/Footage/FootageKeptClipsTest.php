<?php

declare(strict_types=1);

use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Subject\SubjectSet;
use App\Modules\Strategy\Footage\FootageSweeper;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveScriptLineText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk C9 (Pedram, 2026-12-21, Q12): the clip the agency asked to re-film stays beside the new one, with the note, until the new
 * one is approved, its block leaves the brief or the creator is erased. A clip the creator replaced on their own goes at once.
 */

/**
 * Everything submitted; the first file asked to be re-filmed with a note.
 *
 * @return array{0: array<string, mixed>, 1: string, 2: string} the world, the file's id, the first clip's id
 */
function refilmAsked(): array
{
    $w = F::sent();
    F::fillAndSubmit($w);
    $slot = (string) F::slots($w)[0]['id'];
    $clip = (string) F::reviewFiles($w)[0]['clip']['id'];
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$clip}/refilm"), ['note' => 'Too dark, please.'])->assertOk();

    return [$w, $slot, $clip];
}

/** @param  array<string, mixed>  $w */
function objectOf(array $w, string $clip): bool
{
    return $w['store']->size(F::clipRow($clip)->object_key) !== null;
}

it('the re-filmed file shows the note and the earlier clip, which can be played but not downloaded, approved or asked for again', function (): void {
    [$w, $slot, $old] = refilmAsked();
    expect(F::reviewFiles($w)[0]['refilmed'])->toBeNull();   // asked, not re-filmed yet
    $new = (string) F::upload($w, $slot)['clip'];
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();

    $files = F::reviewFiles($w);
    expect($files[0]['clip']['id'])->toBe($new)->and($files[0]['refilmed']['note'])->toBe('Too dark, please.')->and($files[0]['refilmed']['clip']['id'])->toBe($old)
        ->and(array_keys($files[0]['refilmed']))->toBe(['note', 'asked_at', 'clip'])->and($files[1]['refilmed'])->toBeNull();
    expect(objectOf($w, $old))->toBeTrue();

    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$old}/play"))->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$old}/download"))->assertNotFound();
    expect(F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$old}/approve"))->getStatusCode())->toBeIn([404, 409]);
    expect(F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$old}/refilm"), ['note' => 'x'])->getStatusCode())->toBeIn([404, 409]);

    // The creator is not shown the kept clip, and it is not one more clip of theirs.
    expect((string) json_encode(F::slots($w)))->not->toContain($old);
});

it('the sweep leaves a kept clip alone; approving the new one lets it go, and the note stays', function (): void {
    [$w, $slot, $old] = refilmAsked();
    $new = (string) F::upload($w, $slot)['clip'];
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();
    $this->travel(3)->days();
    app(FootageSweeper::class)->run();
    expect(objectOf($w, $old))->toBeTrue();

    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$new}/approve"))->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$old}/play"))->assertNotFound();
    app(FootageSweeper::class)->run();
    expect(objectOf($w, $old))->toBeFalse()->and(objectOf($w, $new))->toBeTrue();
    $file = F::reviewFiles($w)[0];
    expect($file['refilmed']['note'])->toBe('Too dark, please.')->and($file['refilmed']['clip'])->toBeNull();
});

it('asked twice: only the newest earlier clip is kept', function (): void {
    [$w, $slot, $first] = refilmAsked();
    $second = (string) F::upload($w, $slot)['clip'];
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$second}/refilm"), ['note' => 'Still dark.'])->assertOk();
    F::upload($w, $slot);
    app(FootageSweeper::class)->run();
    expect(objectOf($w, $first))->toBeFalse()->and(objectOf($w, $second))->toBeTrue()
        ->and(F::reviewFiles($w)[0]['refilmed']['note'])->toBe('Still dark.');
});

it('a clip the creator replaced on their own is still deleted at once', function (): void {
    $w = F::sent();
    $slot = (string) F::slots($w)[0]['id'];
    $a = (string) F::upload($w, $slot)['clip'];
    F::upload($w, $slot);
    expect(objectOf($w, $a))->toBeFalse();
});

it('after a re-film was asked, a second try of the creator\'s own replaces the first one, and the clip that was asked about stays', function (): void {
    [$w, $slot, $asked] = refilmAsked();
    $b = (string) F::upload($w, $slot)['clip'];
    F::upload($w, $slot);   // she filmed it again before sending: her own replacement
    expect(objectOf($w, $b))->toBeFalse()->and(objectOf($w, $asked))->toBeTrue();
});

it('the block leaves the brief while a clip is kept: the next sweep deletes the kept one, the current clip stays', function (): void {
    $w = F::sent(lines: 2);
    F::fillAndSubmit($w);
    $line = WaveScriptLine::query()->where('script_id', $w['script']->id)->where('position', 2)->firstOrFail();
    $slot = FootageSlot::query()->withoutGlobalScopes()->where('kind', 'line')->where('ref', $line->ulid)->where('lane', FootageSlot::VIDEO)->firstOrFail();
    $old = (string) FootageClip::query()->withoutGlobalScopes()->where('slot_id', $slot->id)->where('status', 'uploaded')->value('ulid');
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$old}/refilm"), ['note' => 'Too dark.'])->assertOk();
    $new = (string) F::upload($w, $slot->ulid)['clip'];
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();
    app(FootageSweeper::class)->run();
    expect(objectOf($w, $old))->toBeTrue();   // control: kept until now

    WaveScriptLineText::query()->where('line_id', $line->id)->delete();
    $line->delete();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A different hook text');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
    expect($slot->refresh()->retired_at)->not->toBeNull();
    app(FootageSweeper::class)->run();
    expect(objectOf($w, $old))->toBeFalse()->and(objectOf($w, $new))->toBeTrue();
});

it('a creator whose clip is asked to be re-filmed cannot decline, so a decline never meets a kept clip', function (): void {
    [$w] = refilmAsked();
    F::as($w['user'])->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'x'])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'brief.footage_submitted');
});

it('the creator is erased while a clip is kept: the next sweep deletes the object, the current clips stay', function (): void {
    [$w, $slot, $old] = refilmAsked();
    $new = (string) F::upload($w, $slot)['clip'];
    (new ErasureEngine)->run(SubjectSet::resolve($w['user']));
    expect(F::clipRow($old)->purge_after)->not->toBeNull()->and(F::clipRow($new)->purge_after)->toBeNull();
    app(FootageSweeper::class)->run();
    expect(objectOf($w, $old))->toBeFalse()->and(objectOf($w, $new))->toBeTrue()
        ->and(FootageClip::query()->withoutGlobalScopes()->where('ulid', $old)->value('object_deleted_at'))->not->toBeNull();
});
