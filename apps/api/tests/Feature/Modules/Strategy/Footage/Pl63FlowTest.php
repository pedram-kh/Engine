<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl63Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.3: the happy path, end to end, on the in-memory store: slots appear, a clip goes up in parts, is checked by its bytes, the
 * creator submits, the agency sees it, approves, and the footage is approved.
 */

it('goes from nothing to approved: upload, submit, review, approve', function (): void {
    $w = F::sent();

    $slots = F::slots($w);
    expect($slots)->not->toBeEmpty()->and(array_unique(array_column($slots, 'state')))->toBe(['empty']);

    F::fillAndSubmit($w);

    $sub = F::submission($w);
    expect($sub->state)->toBe('submitted')->and(FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->count())->toBeGreaterThan(0);

    $review = F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk()->json('data');
    expect($review['state'])->toBe('submitted');
    foreach (F::reviewFiles($w) as $slot) {
        if ($slot['clip'] !== null && $slot['state'] === 'uploaded') {
            F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slot['clip']['id']}/approve"))->assertOk();
        }
    }
    expect(F::submission($w)->refresh()->state)->toBe('approved')
        ->and(FootageSlot::query()->withoutGlobalScopes()->where('state', 'uploaded')->count())->toBe(0);
});

it('refuses a file that is not a video by its bytes, whatever its name or declared type', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $bytes = str_repeat('hello world ', 100);
    $start = F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slot}/uploads"), ['size' => strlen($bytes), 'filename' => 'fine.mp4', 'mime' => 'video/mp4'])->assertCreated();
    $clip = $start->json('data.clip');
    $w['store']->putPart(array_key_last($w['store']->uploads), 1, $bytes);

    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.not_a_video');
    expect(F::clipRow($clip)->status)->toBe('aborted')->and($w['store']->objects)->toBe([]);
});
