<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdDraft;
use App\Modules\Editing\Models\EditingAdDecision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Pl71Fixtures;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 1 (plan §3.2): the brand's DRAFT decision on one sent ad. One draft per item for the whole brand, with a revision:
| a stale revision is refused (`stale`) so two people never overwrite each other blind. Changes need a note or a comment. Nothing reaches
| the agency before Submit (Part 2): no decision row, no audit row.
*/

/** @return array{w: array<string, mixed>, batch: string, item: ClientAdBatchItem, url: string} */
function pl8Drafts(): array
{
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $item = P::items($batch)[0];

    return ['w' => $w, 'batch' => $batch, 'item' => $item, 'url' => "ads/items/{$item->ulid}/decision"];
}

it('approves with revision 0, then changes with the note at revision 1; the card shows the draft and who set it', function (): void {
    $s = pl8Drafts();
    $z = P::client($s['w']);
    $z->post($s['url'], ['decision' => 'approved', 'note' => 'ignored', 'revision' => 0])->assertOk()->assertJsonPath('data.draft.revision', 1)->assertJsonPath('data.draft.note', null);
    $z->post($s['url'], ['decision' => 'changes_requested', 'note' => 'Shorter intro.', 'revision' => 1])->assertOk()->assertJsonPath('data.draft.revision', 2);
    $card = $z->get("ads/items/{$s['item']->ulid}")->assertOk();
    expect($card->json('data.draft.decision'))->toBe('changes_requested')->and($card->json('data.draft.note'))->toBe('Shorter intro.')->and($card->json('data.draft.by.name'))->toBe('Zelda Quill');
    expect(DB::table('client_ad_drafts')->count())->toBe(1);
});

it('refuses a stale revision (stale): Ben, holding revision 0, cannot overwrite Zelda\'s decision', function (): void {
    $s = pl8Drafts();
    P::client($s['w'])->post($s['url'], ['decision' => 'approved', 'revision' => 0])->assertOk();
    $ben = P::client($s['w'], P::BEN);
    $ben->post($s['url'], ['decision' => 'changes_requested', 'note' => 'No.', 'revision' => 0])->assertStatus(409)->assertJsonPath('errors.0.code', 'stale')->assertJsonPath('errors.0.meta.revision', 1);
    expect(ClientAdDraft::query()->withoutGlobalScopes()->sole()->decision)->toBe('approved');
    $ben->post($s['url'], ['decision' => 'changes_requested', 'note' => 'Now I know.', 'revision' => 1])->assertOk();   // control
});

it('changes need a note or a top-level client comment on the item (decision.needs_note_or_comment)', function (): void {
    $s = pl8Drafts();
    $z = P::client($s['w']);
    $z->post($s['url'], ['decision' => 'changes_requested', 'note' => '   ', 'revision' => 0])->assertStatus(422)->assertJsonPath('errors.0.code', 'decision.needs_note_or_comment');
    expect(DB::table('client_ad_drafts')->count())->toBe(0);
    $z->post("ads/items/{$s['item']->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 300, 'body' => 'Too dark here.'])->assertCreated();
    $z->post($s['url'], ['decision' => 'changes_requested', 'revision' => 0])->assertOk();   // the comment is enough
});

it('clear deletes the draft; an unknown word is refused (422); after a Submit (decision.submitted) and on a superseded item (item.superseded) nothing changes', function (): void {
    $s = pl8Drafts();
    $z = P::client($s['w']);
    $z->post($s['url'], ['decision' => 'approved', 'revision' => 0])->assertOk();
    $z->post($s['url'], ['decision' => 'clear', 'revision' => 1])->assertOk()->assertJsonPath('data.draft', null);
    expect(DB::table('client_ad_drafts')->count())->toBe(0);
    $z->post($s['url'], ['decision' => 'maybe', 'revision' => 0])->assertStatus(422);
    $z->post($s['url'], ['decision' => 'approved', 'revision' => 0])->assertOk();
    P::testOnlySubmission($s['batch']);
    $z->post($s['url'], ['decision' => 'clear', 'revision' => 1])->assertStatus(409)->assertJsonPath('errors.0.code', 'decision.submitted');
    expect(DB::table('client_ad_drafts')->count())->toBe(1);
    DB::table('client_ad_submissions')->delete();
    ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($s['item']->id)->update(['superseded_at' => now()]);
    $z->post($s['url'], ['decision' => 'clear', 'revision' => 1])->assertStatus(409)->assertJsonPath('errors.0.code', 'item.superseded');
});

it('a draft reaches nobody before Submit: no decision row, no audit row, nothing on the agency\'s batch read', function (): void {
    $s = pl8Drafts();
    $before = AuditLog::query()->count();
    $decisions = EditingAdDecision::query()->withoutGlobalScopes()->count();
    P::client($s['w'])->post($s['url'], ['decision' => 'changes_requested', 'note' => 'DRAFT-NOTE-CANARY', 'revision' => 0])->assertOk();
    expect(EditingAdDecision::query()->withoutGlobalScopes()->count())->toBe($decisions);
    expect(AuditLog::query()->where('id', '>', 0)->count() - $before)->toBeLessThanOrEqual(2);   // the sign-in rows only
    expect((string) json_encode(AuditLog::query()->get()->toArray()))->not->toContain('DRAFT-NOTE-CANARY');
    $read = Pl71Fixtures::as($s['w']['manager'])->getJson(P::batchUrl($s['w'], $s['batch']))->assertOk();
    $body = (string) $read->getContent();
    expect([str_contains($body, 'DRAFT-NOTE-CANARY'), str_contains($body, 'changes_requested')])->toBe([false, false]);
});
