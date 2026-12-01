<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Models\WaveStrategyNote;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S9 (ruling 12): a reply to an internal note is a note with `parent_note_id`, in the notes namespace, for the agency only.
 * The marker canary: the markers of the notes AND of their replies reach no portal read and no portal write response.
 */

it('replies to a note in the same thread, one level deep, with the parent on the wire and the text out of the audit', function (): void {
    $w = S::world();
    $root = S::call($w['staff'], 'POST', S::u($w, 'notes'), ['step' => 'usps', 'body' => 'First note'])->assertCreated()->json('data.id');
    $r = S::call($w['manager'], 'POST', S::u($w, "notes/{$root}/replies"), ['body' => 'SECRET-REPLY-QZ'])->assertCreated();
    expect($r->json('data.attributes.parent'))->toBe($root)->and($r->json('data.attributes.step'))->toBe('usps');

    $thread = S::call($w['staff'], 'GET', S::u($w, 'notes?step=usps'))->assertOk()->json('data');
    expect(array_column(array_column($thread, 'attributes'), 'parent'))->toBe([null, $root]);

    S::call($w['staff'], 'POST', S::u($w, "notes/{$r->json('data.id')}/replies"), ['body' => 'a reply to a reply'])->assertNotFound();
    S::call($w['staff'], 'POST', S::u($w, 'notes/01ARZ3NDEKTSV4RRFFQ69G5FAV/replies'), ['body' => 'x'])->assertNotFound();
    S::call($w['staff'], 'POST', S::u($w, "notes/{$root}/replies"), ['body' => ''])->assertStatus(422);

    $audit = AuditLog::query()->where('action', 'like', 'wave_strategy_note.%')->get()->map(fn (AuditLog $a): string => (string) json_encode($a->metadata))->implode(' ');
    expect($audit)->not->toContain('SECRET')->and($audit)->toContain($root)->and(AuditLog::query()->where('action', 'wave_strategy_note.replied')->count())->toBe(1);
});

it('a reply is in the thread of its note only: another market and another wave never see it, and the root delete takes its replies', function (): void {
    $w = S::world();
    $root = S::call($w['staff'], 'POST', S::u($w, 'notes'), ['step' => 'personas', 'market' => $w['mk']['SK'], 'body' => 'SK note'])->json('data.id');
    S::call($w['staff'], 'POST', S::u($w, "notes/{$root}/replies"), ['body' => 'SK reply'])->assertCreated();
    expect(S::call($w['staff'], 'GET', S::u($w, 'notes?step=personas&market='.$w['mk']['RO']))->json('data'))->toBe([])
        ->and(S::call($w['staff'], 'GET', S::u($w, 'notes?step=personas&market='.$w['mk']['SK']))->json('data'))->toHaveCount(2);
    S::call($w['manager'], 'DELETE', S::u($w, "notes/{$root}"))->assertNoContent();
    expect(WaveStrategyNote::query()->count())->toBe(0);
});

it('canary: no marker of a note or of a note reply reaches any portal read or any portal write response', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    expect(WaveStrategyNote::query()->whereNotNull('parent_note_id')->where('body', 'like', 'CANARY_NOTE_REPLY%')->count())->toBe(1);

    $seen = '';
    $concept = $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk();
    $seen .= $concept->getContent();
    $creators = $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/creators")->assertOk();
    $seen .= $creators->getContent();
    foreach (['', '/usps', "/markets/{$w['sk']}/personas", "/markets/{$w['sk']}/matrix"] as $suffix) {
        $seen .= $w['anna']->get("waves/{$wv}{$suffix}")->assertOk()->getContent();
    }
    $seen .= $w['anna']->get('waves')->getContent();
    $cid = $concept->json('data.0.id');
    $seen .= $w['anna']->get("waves/{$wv}/comments?kind=concept&market={$w['sk']}&concept={$cid}")->assertOk()->getContent();

    // The writes: an answer, a comment, a reply, a resolve, an edit, a delete: each response is read for the markers too.
    $post = $w['anna']->post("waves/{$wv}/comments", ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $cid, 'body' => 'Hello', 'request_id' => (string) Str::uuid()])->assertCreated();
    $seen .= $post->getContent();
    $id = $post->json('data.comment_id');
    $seen .= $w['anna']->post("waves/{$wv}/comments/{$id}/replies", ['body' => 'again', 'request_id' => (string) Str::uuid()])->assertCreated()->getContent();
    $seen .= $w['anna']->post("waves/{$wv}/comments/{$id}/resolve", ['request_id' => (string) Str::uuid()])->assertOk()->getContent();
    $seen .= $w['anna']->post("waves/{$wv}/comments/{$id}/reopen", ['request_id' => (string) Str::uuid()])->assertOk()->getContent();
    $seen .= $w['anna']->post("waves/{$wv}/comments/{$id}/edit", ['body' => 'nope', 'request_id' => (string) Str::uuid()])->getContent();
    $seen .= $w['anna']->post("waves/{$wv}/markets/{$w['sk']}/concepts/{$cid}/answer", ['status' => 'approved', 'copy' => 1, 'request_id' => (string) Str::uuid()])->assertOk()->getContent();
    $seen .= $w['anna']->post("waves/{$wv}/comments/{$id}/delete", ['request_id' => (string) Str::uuid()])->assertOk()->getContent();
    $seen .= $w['anna']->post("waves/{$wv}/comments", ['kind' => 'concept', 'market' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'concept' => $cid, 'body' => 'x', 'request_id' => (string) Str::uuid()])->getContent();

    expect(strlen($seen))->toBeGreaterThan(3000);
    foreach (Pl42WalkSeeder::CANARY as $marker) {
        expect($seen)->not->toContain($marker);
    }
    expect($seen)->not->toContain('CANARY');
});
