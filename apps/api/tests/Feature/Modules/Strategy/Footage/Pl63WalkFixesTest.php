<?php

declare(strict_types=1);

use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Strategy\Models\FootageClip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl63Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.3 walk fixes, server side. A2: no clip can be started before the creator has acknowledged the brief (a plain code), and "Send
 * update" does not take the acknowledgement back. A8: an approved clip can go back to re-film until editing starts; then it is refused.
 */

it('A2: a clip cannot be started before the brief is acknowledged, and nothing is written; after "I have read it" it can', function (): void {
    $w = F::sent(acknowledged: false);
    $slot = F::slots($w)[0]['id'];

    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slot}/uploads"), ['size' => 5000, 'filename' => 'a.mp4', 'mime' => 'video/mp4'])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.not_acknowledged');
    expect(FootageClip::query()->withoutGlobalScopes()->count())->toBe(0)->and($w['store']->uploads)->toBe([]);

    F::as($w['user'])->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/acknowledge")->assertOk();
    F::upload($w, $slot);
    expect(FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->count())->toBe(1);
});

it('A8: an approved clip can go back to "Ask to re-film" (a note is required); the footage then leaves "approved"', function (): void {
    $w = F::sent();
    F::fillAndSubmit($w);
    $slots = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots');
    foreach ($slots as $s) {
        F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$s['clip']['id']}/approve"))->assertOk();
    }
    expect(F::submission($w)->refresh()->state)->toBe('approved');
    $first = $slots[0]['clip']['id'];

    // Approve stays refused on an approved clip; re-film needs a note.
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$first}/approve"))->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.already_decided');
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$first}/refilm"), ['note' => ''])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.note_required');
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$first}/refilm"), ['note' => 'One more take, please.'])->assertOk();

    $submission = F::submission($w)->refresh();
    expect($submission->state)->toBe('refilm_asked')->and($submission->approved_at)->toBeNull();
    $mine = F::slots($w);
    expect($mine[0]['state'])->toBe('refilm_asked')->and($mine[0]['refilm_note'])->toBe('One more take, please.')->and($mine[1]['state'])->toBe('approved');
});

it('A8: once editing has started (the card is in edits or later) a re-film can no longer be asked, in a plain code, and nothing changes', function (): void {
    $w = F::sent();
    F::fillAndSubmit($w);
    $slots = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots');
    foreach ($slots as $s) {
        F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$s['clip']['id']}/approve"))->assertOk();
    }

    foreach (['in_edits', 'client_review', 'approved'] as $stage) {
        $card = BoardCard::query()->where('assignment_id', $w['assignment']->id)->firstOrFail();
        $card->update(['column_id' => BoardColumn::query()->where('board_id', $card->board_id)->where('stage_key', $stage)->firstOrFail()->id]);
        F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slots[0]['clip']['id']}/refilm"), ['note' => 'Too late'])
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');
        expect(F::submission($w)->refresh()->state)->toBe('approved')->and(F::slotRow($slots[0]['id'])->state)->toBe('approved');
    }

    // Before editing (the card still in "submitted") it is allowed.
    $card = BoardCard::query()->where('assignment_id', $w['assignment']->id)->firstOrFail();
    $card->update(['column_id' => BoardColumn::query()->where('board_id', $card->board_id)->where('stage_key', 'submitted')->firstOrFail()->id]);
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slots[0]['clip']['id']}/refilm"), ['note' => 'Fine now'])->assertOk();
});
