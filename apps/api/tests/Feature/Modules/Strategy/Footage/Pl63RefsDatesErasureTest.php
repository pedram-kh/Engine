<?php

declare(strict_types=1);

use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Subject\SubjectSet;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Handoff\HandoffSweeper;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.3: B-roll refs and what a position-code clip does when a later version brings refs; "date passed" for film-by and upload-by;
 * erasure keeps the footage and scrubs the creator's words.
 */

function brollsOf(array $w): array
{
    return array_values(array_filter(F::slots($w), static fn (array $s): bool => $s['kind'] === 'broll'));
}

it('a B-roll gets a stable ref on a version frozen with the flag on; a version frozen without it carries none', function (): void {
    $w = F::sent(lines: 1, broll: 2);
    $content = WaveScriptVersion::query()->latest('id')->firstOrFail()->content;
    $refs = array_column($content['lines'][0]['broll'] ?? [], 'ref');
    expect($refs)->toHaveCount(2)->and(array_unique($refs))->toHaveCount(2);
    foreach (brollsOf($w) as $slot) {
        expect($refs)->toContain($slot['ref']);
    }
});

it('a B-roll frozen WITHOUT a ref is keyed by its position code; a clip uploaded against it follows its position when a later version carries refs (the slot is adopted, the clip kept, nothing duplicated)', function (): void {
    $w = F::sent(lines: 1, broll: 1, refless: true);
    $before = brollsOf($w);
    expect($before)->toHaveCount(1)->and($before[0]['ref'])->toContain('#');
    F::upload($w, $before[0]['id']);
    $clip = FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->firstOrFail();

    // A later version is frozen with the flag on (the hooks' words change so the client approves a new version).
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'New words for the hook');
    Pl62Fixtures::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();

    $after = brollsOf($w);
    expect($after)->toHaveCount(1)->and($after[0]['id'])->toBe($before[0]['id'])->and($after[0]['ref'])->not->toContain('#')
        ->and($after[0]['state'])->toBe('uploaded')->and(FootageSlot::query()->withoutGlobalScopes()->where('kind', 'broll')->count())->toBe(1)
        ->and(F::clipRow($clip->ulid)->status)->toBe('uploaded');
});

it('"date passed": film-by and upload-by say so ONCE, only while the footage is not submitted; the agency is told about the upload date', function (): void {
    Mail::fake();
    $w = F::sent();
    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    $after = CarbonImmutable::parse($brief->upload_due_on->toDateString().' 09:00:00', 'UTC')->addDays(2);

    $first = app(HandoffSweeper::class)->run($after);
    $again = app(HandoffSweeper::class)->run($after->addHour());
    expect($first['passed'])->toBe(2)->and($again['passed'])->toBe(0)
        ->and(Notification::query()->where('type', 'handoff.footage_creator')->count())->toBe(2)
        ->and(DB::table('handoff_brief_reminders')->whereIn('kind', ['film_passed', 'upload_passed', 'agency_upload_passed'])->count())->toBe(3);
});

it('"date passed" says nothing when the footage was submitted before the date', function (): void {
    Mail::fake();
    $w = F::sent();
    F::fillAndSubmit($w);
    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    $before = Notification::query()->where('type', 'handoff.footage_creator')->count();

    $r = app(HandoffSweeper::class)->run(CarbonImmutable::parse($brief->upload_due_on->toDateString().' 09:00:00', 'UTC')->addDays(2));
    expect($r['passed'])->toBe(0)->and(Notification::query()->where('type', 'handoff.footage_creator')->count())->toBe($before)
        ->and(DB::table('handoff_brief_reminders')->whereIn('kind', ['film_passed', 'upload_passed', 'agency_upload_passed'])->count())->toBe(0);
});

it('erasure KEEPS the footage rows and objects and scrubs her file names and "what I said"; the agency\'s re-film note stays', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id'], null, 'Maria private holiday.mp4');
    F::as($w['user'])->putJson(F::creatorUrl($w, "/slots/{$slots[0]['id']}/said"), ['text' => 'I said my real home address'])->assertOk();
    $keys = array_keys($w['store']->objects);
    expect($keys)->toHaveCount(1);
    DB::table('footage_slots')->where('ulid', $slots[0]['id'])->update(['refilm_note' => 'Agency wrote this']);

    (new ErasureEngine)->run(SubjectSet::resolve($w['user']));

    $slot = FootageSlot::query()->withoutGlobalScopes()->where('ulid', $slots[0]['id'])->firstOrFail();
    $clip = FootageClip::query()->withoutGlobalScopes()->where('slot_id', $slot->id)->firstOrFail();
    expect($slot->said_text)->toBeNull()->and($slot->refilm_note)->toBe('Agency wrote this')
        ->and($clip->original_filename)->toBeNull()->and($clip->file_last_modified)->toBeNull()
        ->and($clip->status)->toBe('uploaded')->and($clip->object_key)->toBe($keys[0])
        ->and(array_keys($w['store']->objects))->toBe($keys);
});

it('the creator\'s own words are capped and cleaned; a too long text is refused plainly', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    F::as($w['user'])->putJson(F::creatorUrl($w, "/slots/{$slot}/said"), ['text' => str_repeat('a', 2001)])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.text_too_long');
    F::as($w['user'])->putJson(F::creatorUrl($w, "/slots/{$slot}/said"), ['text' => "  hello\x00 there  "])->assertOk();
    expect(F::slotRow($slot)->said_text)->toBe('hello there');
    F::as($w['user'])->putJson(F::creatorUrl($w, "/slots/{$slot}/said"), ['text' => null])->assertOk();
    expect(F::slotRow($slot)->said_text)->toBeNull();
});
