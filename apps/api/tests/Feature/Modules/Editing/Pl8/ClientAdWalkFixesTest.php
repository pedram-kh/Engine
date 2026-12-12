<?php

declare(strict_types=1);

use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingRound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\Support\PortalClient;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 walk fixes (Pedram's rulings of 2026-12-12, plan R.6.1 to R.6.17), the backend side:
|   F2  internal comments on the approved, sent version while the brand's changes wait; HELD until "Send to editor"
|   F4  the review names the batch that holds the job (team only)
|   F5  the batch's status word through the whole loop;  F10 the brand's word and the order of the list
|   F7  Hook A, B, C everywhere, after a send again too;  F15 the approved ads to download on the overview;  F16 the library's groups
|   F9  "Preview as client": the portal's own payload, no draft, nothing written
*/

/** @return array{w: array<string, mixed>, batch: string, items: list<ClientAdBatchItem>, sub: string, v: string, v2: string, z: PortalClient} the brand asked to change Hook A (item 0) only */
function p8wWaiting(): array
{
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::current($batch);
    $z = P::client($w);
    $z->post("ads/items/{$items[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 700, 'body' => 'The logo comes too late.'])->assertCreated();
    P::decideAll($z, $batch, [0], 'Show the logo sooner.');
    $sub = (string) P::submit($z, $batch)->assertOk()->json('data.submission.id');
    $ulid = static fn (int $n): string => (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey($items[$n]->ad_version_id)->value('ulid');

    return ['w' => $w, 'batch' => $batch, 'items' => $items, 'sub' => $sub, 'v' => $ulid(0), 'v2' => $ulid(1), 'z' => $z];
}

/** @param  array{w: array<string, mixed>, batch: string}  $s */
function p8wStatus(array $s): string
{
    $one = (string) F::as($s['w']['manager'])->getJson(P::batchUrl($s['w'], $s['batch']))->assertOk()->json('data.status');
    $list = F::as($s['w']['manager'])->getJson(F::url($s['w'], "/waves/{$s['w']['wave']->ulid}/client-batches"))->assertOk()->json('data.batches');
    expect(P::row($list, 'id', $s['batch'])['status'])->toBe($one);   // the card and the page never disagree

    return $one;
}

/** @param  array{w: array<string, mixed>, batch: string, z: PortalClient}  $s */
function p8wClientStatus(array $s): string
{
    return (string) P::row($s['z']->get('ads/batches')->assertOk()->json('data.batches'), 'id', $s['batch'])['status'];
}

it('F2: with the brand\'s changes waiting, the agency writes internal comments with a drawing on the locked ad; the editor reads them only after Send to editor, in the round', function (): void {
    $s = p8wWaiting();
    $w = $s['w'];
    $drawing = ['v' => 1, 'shapes' => [['type' => 'rect', 'color' => 'red', 'width' => 2, 'points' => [[0.1, 0.1], [0.4, 0.4]]]]];
    $r = R::comment($w, $s['v'], 900, 'Move the logo to second one.', null, ['drawing' => $drawing])->assertCreated();
    $id = (string) $r->json('data.id');
    expect($r->json('data.drawing'))->not->toBeNull()->and($r->json('data.can.edit'))->toBeTrue()->and($r->json('data.can.reply'))->toBeTrue();
    // Staff are reviewers too, and a colleague replies under it.
    F::as($w['staff'])->postJson(F::url($w, "/comments/{$id}/replies"), ['request_id' => (string) Str::uuid(), 'body' => 'Yes, the short logo.'])->assertCreated();

    // Before the send: no answer of the editor holds either text (control: the agency's does).
    expect((string) R::comments($w, $s['v'])->assertOk()->getContent())->toContain('Move the logo to second one.');
    $before = R::comments($w, $s['v'], $w['editor'])->assertOk()->getContent().R::review($w, $w['editor'])->assertOk()->getContent().R::revisions($w, $w['editor'])->assertOk()->getContent();
    expect($before)->not->toContain('Move the logo');
    expect($before)->not->toContain('the short logo');
    expect(P::row(R::review($w, $w['editor'])->json('data.ads'), 'id', $w['ads'][0])['versions'][0]['comment_count'])->toBe(0);

    P::sendToEditor($w, $s['sub'])->assertOk();
    $round = EditingRound::query()->withoutGlobalScopes()->where('reason', EditingRound::REASON_CLIENT)->sole();
    $rows = EditingComment::query()->withoutGlobalScopes()->where('audience', 'internal')->get();
    expect($rows)->toHaveCount(2)->and($rows->pluck('round_id')->unique()->all())->toBe([$round->id])->and($rows->pluck('held_submission_id')->filter()->all())->toBe([]);
    $ad = P::row(R::revisions($w, $w['editor'])->assertOk()->json('data.ads'), 'id', $w['ads'][0]);
    expect($ad['comments'])->toHaveCount(1)->and($ad['comments'][0]['body'])->toBe('Move the logo to second one.')
        ->and($ad['comments'][0]['drawing'])->not->toBeNull()->and($ad['comments'][0]['round'])->toBe($round->number)
        ->and($ad['comments'][0]['replies'][0]['body'])->toBe('Yes, the short logo.')
        ->and($ad['comments'][0]['can']['tick'])->toBeTrue();   // the editor works it off like any comment of the round
});

it('F2: a held reply under an older comment rings nobody and stays hidden; the author edits and removes a held comment, never an older one', function (): void {
    Mail::fake();
    $w = P::approved();
    // An internal comment from the PL-7 review: made while the ad was open, read by the editor.
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $item = P::current($batch)[0];
    $old = P::testOnlyComment($item, ['audience' => 'internal', 'batch_item_id' => null, 'author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'body' => 'An older note.']);
    $z = P::client($w);
    P::decideAll($z, $batch, [0]);
    P::submit($z, $batch)->assertOk();
    $v = (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->value('ulid');
    $bells = static fn (): int => DB::table('notifications')->where('recipient_user_id', $w['editor']->id)->count();
    $before = $bells();

    F::as($w['manager'])->postJson(F::url($w, "/comments/{$old->ulid}/replies"), ['request_id' => (string) Str::uuid(), 'body' => 'A held reply.'])->assertCreated();
    expect($bells())->toBe($before);
    $seen = (string) R::comments($w, $v, $w['editor'])->assertOk()->getContent();
    expect($seen)->toContain('An older note.');   // control: the editor still reads what was already theirs
    expect($seen)->not->toContain('A held reply.');

    $held = (string) R::comment($w, $v, 900, 'First words.')->assertCreated()->json('data.id');
    F::as($w['manager'])->patchJson(F::url($w, "/comments/{$held}"), ['body' => 'Better words.', 'drawing' => null])->assertOk()->assertJsonPath('data.can.edit', true);
    F::as($w['manager'])->deleteJson(F::url($w, "/comments/{$held}"))->assertOk();
    $row = P::row(R::comments($w, $v)->json('data.comments'), 'id', $old->ulid);
    expect($row['can'])->toBe(['edit' => false, 'remove' => false, 'tick' => false, 'reply' => true]);
    F::as($w['manager'])->patchJson(F::url($w, "/comments/{$old->ulid}"), ['body' => 'Rewritten.', 'drawing' => null])->assertStatus(409);
    F::as($w['manager'])->deleteJson(F::url($w, "/comments/{$old->ulid}"))->assertStatus(409);
});

it('F2: the locked ad opens for nothing else: not before the Submit, not on an ad the brand approved, not for the editor, not after the send, not with the flag off', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $v = (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey(P::current($batch)[0]->ad_version_id)->value('ulid');
    R::comment($w, $v)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.round_closed');   // sent, not submitted

    $s = p8wWaiting();
    $w = $s['w'];
    $open = static fn (int $n): bool => (bool) P::row(F::as($w['manager'])->getJson(P::batchUrl($w, $s['batch']))->json('data.items'), 'id', $s['items'][$n]->ulid)['internal_open'];
    expect($open(0))->toBeTrue()->and($open(1))->toBeFalse();
    R::comment($w, $s['v2'])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.round_closed');   // the brand approved this one
    R::comment($w, $s['v'], 900, 'By the editor.', $w['editor'])->assertStatus(409);
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    $this->actingAs($w['manager'])->postJson(F::url($w, "/versions/{$s['v']}/comments"), ['request_id' => (string) Str::uuid(), 'at_ms' => 5, 'body' => 'Flag off.'])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.round_closed');
    Feature::activate(ClientAdReviewEnabled::NAME);
    R::comment($w, $s['v'])->assertCreated();   // control: the same call by the team, waiting, flag on
    P::sendToEditor($w, $s['sub'])->assertOk();
    expect($open(0))->toBeFalse();
    R::comment($w, $s['v'])->assertCreated();   // in the open round it is an ordinary PL-7 comment: not held
    expect(EditingComment::query()->withoutGlobalScopes()->whereNotNull('held_submission_id')->count())->toBe(0);
});

it('F2: the brand never receives a held comment or its reply, on any of its pages, before or after the send', function (): void {
    $s = p8wWaiting();
    $w = $s['w'];
    $id = (string) R::comment($w, $s['v'], 900, 'HELD-MARK comment')->assertCreated()->json('data.id');
    F::as($w['manager'])->postJson(F::url($w, "/comments/{$id}/replies"), ['request_id' => (string) Str::uuid(), 'body' => 'HELDREPLY-MARK'])->assertCreated();
    $read = static function () use ($s): string {
        $z = $s['z'];
        $out = '';
        foreach (['ads/batches', "ads/batches/{$s['batch']}", "ads/items/{$s['items'][0]->ulid}", "ads/items/{$s['items'][0]->ulid}/comments", 'ads/library'] as $path) {
            $out .= $z->get($path)->assertOk()->getContent();
        }

        return $out;
    };
    $before = $read();
    P::sendToEditor($w, $s['sub'])->assertOk();
    $after = $read();
    foreach ([$before, $after] as $text) {
        expect($text)->toContain('The logo comes too late.');   // control: the brand's own comment is there
        expect($text)->not->toContain('HELD-MARK');
        expect($text)->not->toContain('HELDREPLY-MARK');
    }
    $count = $s['z']->get("ads/items/{$s['items'][0]->ulid}")->json('data.comment_count');
    expect($count)->toBe(1);   // and its count holds its own comment only
});

it('F4: the review names the batch that holds the job for the team; the editor is never told; with the flag off the key is absent', function (): void {
    $s = p8wWaiting();
    $w = $s['w'];
    expect(R::review($w)->assertOk()->json('data.client_batch'))->toBe(['id' => $s['batch'], 'name' => 'Spring ads']);
    expect(R::review($w, $w['editor'])->assertOk()->json('data'))->not->toHaveKey('client_batch');
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    expect($this->actingAs($w['manager'])->getJson(F::jobUrl($w, $w['job'], '/review'))->assertOk()->json('data'))->not->toHaveKey('client_batch');
    P::allFlags();
    $t = P::approved();
    expect(R::review($t)->assertOk()->json('data.client_batch'))->toBeNull();   // approved, in no batch
});

it('F17, F2: the review marks the changes the client asked for; a round the agency opened itself is not marked; the feedback names the cut the brand judged', function (): void {
    $s = p8wWaiting();
    $w = $s['w'];
    $sent = P::row(F::as($w['manager'])->getJson(P::batchUrl($w, $s['batch'], '/feedback'))->json('data.submissions.0.items'), 'item', $s['items'][0]->ulid);
    expect($sent['sent_version']['id'])->toBe($s['v'])->and($sent['sent_version']['number'])->toBe(1);
    P::sendToEditor($w, $s['sub'])->assertOk();
    $d = P::row(R::review($w)->assertOk()->json('data.ads'), 'id', $w['ads'][0])['decisions'][0];
    expect($d['decision'])->toBe('changes_requested')->and($d['from_client'])->toBeTrue()->and($d['decided_by']['name'])->toBe($w['manager']->name);
    $v2 = R::reupload($w, $w['ads'][0]);
    R::resubmit($w)->assertOk();
    R::changes($w, $w['ads'][0], $v2)->assertOk();   // now the agency itself asks
    $d = P::row(R::review($w)->assertOk()->json('data.ads'), 'id', $w['ads'][0])['decisions'][0];
    expect($d['version_number'])->toBe(2)->and($d)->not->toHaveKey('from_client');
});

it('F5, F10: the status word names the next action through the whole loop, for the agency and for the brand', function (): void {
    Mail::fake();
    $w = P::approved();
    $s = ['w' => $w, 'batch' => (string) P::send($w)->assertCreated()->json('data.id'), 'z' => P::client($w)];
    $z = $s['z'];
    expect([p8wStatus($s), p8wClientStatus($s)])->toBe(['with_client', 'to_review']);
    P::decideAll($z, $s['batch'], [0]);
    expect([p8wStatus($s), p8wClientStatus($s)])->toBe(['with_client', 'to_review']);   // drafts are the brand's own
    $sub = (string) P::submit($z, $s['batch'])->assertOk()->json('data.submission.id');
    expect([p8wStatus($s), p8wClientStatus($s)])->toBe(['feedback', 'feedback_sent']);
    P::sendToEditor($w, $sub)->assertOk();
    expect([p8wStatus($s), p8wClientStatus($s)])->toBe(['with_editor', 'feedback_sent']);
    R::reupload($w, $w['ads'][0]);
    expect(p8wStatus($s))->toBe('with_editor');   // uploaded, not resubmitted: still the editor's
    R::resubmit($w)->assertOk();
    expect([p8wStatus($s), p8wClientStatus($s)])->toBe(['new_version', 'feedback_sent']);
    R::approveAll($w);
    expect([p8wStatus($s), p8wClientStatus($s)])->toBe(['send_again', 'feedback_sent']);
    P::sendAgain($w, $s['batch'])->assertOk();
    expect([p8wStatus($s), p8wClientStatus($s)])->toBe(['with_client', 'new_version']);
    P::decideAll($z, $s['batch']);
    P::submit($z, $s['batch'])->assertOk();
    expect([p8wStatus($s), p8wClientStatus($s)])->toBe(['approved', 'approved']);
});

it('F5: a withdrawn batch says so; F10: the batches to review come first, whatever was sent last', function (): void {
    Mail::fake();
    $w = P::approved();
    $first = (string) P::send($w, 'First')->assertCreated()->json('data.id');
    F::as($w['manager'])->postJson(P::batchUrl($w, $first, '/withdraw'))->assertOk()->assertJsonPath('data.status', 'withdrawn');
    $old = (string) P::send($w, 'Older')->assertCreated()->json('data.id');
    // A second batch of the same brand, sent later and already answered: the same items re-pointed by the test.
    $this->travel(5)->minutes();
    $z = P::client($w);
    $row = (array) DB::table('client_ad_batches')->where('ulid', $old)->first();
    unset($row['id']);
    DB::table('client_ad_batches')->insert(['ulid' => (string) Str::ulid(), 'name' => 'Newer, answered', 'sent_at' => now()] + $row);
    $newer = (int) DB::table('client_ad_batches')->where('name', 'Newer, answered')->value('id');
    DB::table('client_ad_submissions')->insert(['ulid' => (string) Str::ulid(), 'agency_id' => $w['agency']->id, 'batch_id' => $newer, 'send_number' => 1, 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $list = P::rows($z->get('ads/batches')->assertOk()->json('data.batches'));
    expect($list->pluck('name')->all())->toBe(['Older', 'Newer, answered'])->and($list->pluck('status')->all())->toBe(['to_review', 'feedback_sent']);
});

it('F7: after a send again the folder, the overview\'s downloads, the agency\'s batch, its feedback and both libraries still list Hook A first', function (): void {
    $s = p8wWaiting();
    $w = $s['w'];
    $want = array_map(static fn (ClientAdBatchItem $i): string => $i->client_label, $s['items']);
    expect(count($want))->toBeGreaterThanOrEqual(2);
    P::sendToEditor($w, $s['sub'])->assertOk();
    R::reupload($w, $w['ads'][0]);
    R::resubmit($w)->assertOk();
    R::approveAll($w);
    P::sendAgain($w, $s['batch'])->assertOk();
    $ids = ClientAdBatchItem::query()->withoutGlobalScopes()->whereNull('superseded_at')->orderBy('id')->pluck('client_label')->all();
    expect($ids)->not->toBe($want);   // control: by id alone the order IS wrong (what Pedram saw)

    $z = P::client($w);
    $folder = (string) $z->get("ads/batches/{$s['batch']}")->json('data.creators.0.id');
    expect(P::rows($z->get("ads/batches/{$s['batch']}/creators/{$folder}")->assertOk()->json('data.items'))->pluck('label')->all())->toBe($want);
    // F15: sent again and not submitted: nothing to download here, although the carried-over ads are approved.
    expect($z->get("ads/batches/{$s['batch']}")->json('data.counts.approved'))->toBeGreaterThan(0)
        ->and($z->get("ads/batches/{$s['batch']}")->json('data.downloads'))->toBe([]);
    P::decideAll($z, $s['batch']);
    P::submit($z, $s['batch'])->assertOk();
    $o = $z->get("ads/batches/{$s['batch']}")->assertOk();
    expect(P::rows($o->json('data.downloads'))->pluck('label')->all())->toBe($want);
    expect(P::rows($z->get('ads/library')->json('data.items'))->pluck('label')->all())->toBe($want);
    expect(P::rows(F::as($w['manager'])->getJson(P::batchUrl($w, $s['batch']))->json('data.items'))->pluck('label')->all())->toBe($want);
    expect(P::rows(F::as($w['manager'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->json('data.items'))->pluck('label')->all())->toBe($want);
    $subs = F::as($w['manager'])->getJson(P::batchUrl($w, $s['batch'], '/feedback'))->json('data.submissions');
    expect(P::rows($subs[1]['items'])->pluck('label')->all())->toBe($want);
});

it('F15: the overview lists the approved ads to download only once submitted and while downloads are on', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::current($batch);
    $z = P::client($w);
    $read = static fn (): array => P::rows($z->get("ads/batches/{$batch}")->assertOk()->json('data.downloads'))->pluck('id')->all();
    P::decideAll($z, $batch, [0]);
    expect($read())->toBe([]);   // decided, not submitted
    P::submit($z, $batch)->assertOk();
    $approved = array_map(static fn (ClientAdBatchItem $i): string => $i->ulid, array_slice($items, 1));
    expect($read())->toBe($approved);   // never the one asked to change
    foreach ($approved as $id) {
        $z->post("ads/items/{$id}/download")->assertOk();   // what is listed does download
    }
    F::as($w['manager'])->putJson(P::batchUrl($w, $batch, '/downloads'), ['enabled' => false, 'revision' => P::batch($batch)->revision])->assertOk();
    expect($read())->toBe([]);
});

it('F16: a library row carries the wave and the creator folder to group by, on both sides, and nothing new else', function (): void {
    $s = p8wWaiting();
    $w = $s['w'];
    $folder = (string) $s['z']->get("ads/batches/{$s['batch']}")->json('data.creators.0.id');
    $portal = $s['z']->get('ads/library')->assertOk()->json('data.items.0');
    $agency = F::as($w['manager'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->assertOk()->json('data.items.0');
    foreach ([$portal, $agency] as $row) {
        expect($row['wave'])->toBe(['id' => $w['wave']->ulid, 'name' => $w['wave']->name])->and($row['creator']['id'])->toBe($folder);
        expect(array_keys($row))->toEqualCanonicalizing(['id', 'label', 'wave', 'creator', 'version', 'thumbnail_url', 'approved_in', 'downloadable']);
    }
});

it('F9: the preview of a sent batch is the portal\'s own payload, card by card, without the brand\'s unsent drafts; it writes nothing', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w, 'Spring ads', null, true, null, 'Please look at the endings.')->assertCreated()->json('data.id');
    $items = P::current($batch);
    $z = P::client($w);
    $folder = (string) $z->get("ads/batches/{$batch}")->json('data.creators.0.id');
    $portalFolder = $z->get("ads/batches/{$batch}/creators/{$folder}")->assertOk()->json('data');
    $portalItem = $z->get("ads/items/{$items[0]->ulid}")->assertOk()->json('data');
    // The brand drafts after that read: the agency's preview must not tell.
    $z->post("ads/items/{$items[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 700, 'body' => 'DRAFT-MARK'])->assertCreated();
    P::decideAll($z, $batch, [0], 'DRAFTNOTE-MARK');

    $counts = static fn (): array => array_map(static fn (string $t): int => DB::table($t)->count(), ['audit_logs', 'client_ad_batches', 'client_ad_batch_items', 'client_ad_drafts', 'notifications', 'editing_comments']);
    $before = $counts();
    $r = F::as($w['staff'])->getJson(P::batchUrl($w, $batch, '/preview'))->assertOk();
    expect($counts())->toBe($before);
    expect($r->headers->get('Cache-Control'))->toContain('no-store');
    $c = $r->json('data.preview.creators.0');
    expect($r->json('data.preview.batch'))->toBe($portalFolder['batch'])->and([$c['id'], $c['name'], $c['market']])->toBe(array_values($portalFolder['creator']));
    foreach ($portalFolder['items'] as $n => $card) {
        expect(array_diff_key($c['items'][$n], ['script' => 1, 'details' => 1]))->toBe($card);
    }
    expect($c['items'][0]['script'])->toBe($portalItem['script'])->and($c['items'][0]['details'])->toBe($portalItem['details']);
    expect($r->json("data.play.{$items[0]->ulid}"))->toBe($w['versions'][0]);
    $raw = (string) $r->getContent();
    expect($raw)->toContain('Please look at the endings.');   // control
    expect($raw)->not->toContain('DRAFT-MARK');
    expect($raw)->not->toContain('DRAFTNOTE-MARK');
    expect($raw)->not->toContain('Yorick');
    F::as($w['manager'])->postJson(P::batchUrl($w, $batch, '/withdraw'))->assertOk();
    F::as($w['manager'])->getJson(P::batchUrl($w, $batch, '/preview'))->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.withdrawn');
});

it('F9: the preview before sending shows the ticked creators as the brand would get them, then Send gives the same; only who may send may ask', function (): void {
    Mail::fake();
    $w = P::approved();
    $url = F::url($w, "/waves/{$w['wave']->ulid}/client-batches/preview");
    $body = ['name' => 'Spring ads', 'jobs' => [$w['job']->ulid], 'downloads_enabled' => false, 'note' => 'Hello.'];
    $p = F::as($w['manager'])->postJson($url, $body)->assertOk();
    expect(DB::table('client_ad_batches')->count())->toBe(0)->and(DB::table('client_ad_batch_items')->count())->toBe(0);
    Mail::assertNothingSent();
    P::send($w, 'Spring ads', null, false, null, 'Hello.')->assertCreated();
    $batch = (string) DB::table('client_ad_batches')->value('ulid');
    $sent = F::as($w['manager'])->getJson(P::batchUrl($w, $batch, '/preview'))->assertOk();
    $strip = static function (array $preview): array {
        unset($preview['batch']['id'], $preview['batch']['sent_at']);
        foreach ($preview['creators'] as &$c) {
            foreach ($c['items'] as &$i) {
                unset($i['id'], $i['sent_at']);
            }
        }

        return $preview;
    };
    expect($strip($p->json('data.preview')))->toBe($strip($sent->json('data.preview')))->and(array_values($p->json('data.play')))->toBe($w['versions']);

    F::as($w['staff'])->postJson($url, $body)->assertNotFound();
    F::as($w['editor'])->postJson($url, $body)->assertNotFound();
    F::as($w['manager'])->postJson($url, ['jobs' => []] + $body)->assertStatus(422)->assertJsonPath('errors.0.code', 'batch.empty');
    F::as($w['manager'])->postJson($url, ['jobs' => [(string) Str::ulid()]] + $body)->assertNotFound();
    EditingAd::query()->withoutGlobalScopes()->where('ulid', $w['ads'][0])->update(['state' => EditingAd::IN_REVIEW]);
    F::as($w['manager'])->postJson($url, $body)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.job_not_approved');
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    $this->actingAs($w['manager'])->postJson($url, $body)->assertNotFound();
    $this->actingAs($w['manager'])->getJson(P::batchUrl($w, $batch, '/preview'))->assertNotFound();
});
