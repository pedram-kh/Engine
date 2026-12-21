<?php

declare(strict_types=1);

use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Portal\Models\ClientReplyRead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\Support\Pl8Fixtures as P;
use Tests\Support\Pl8xFixtures as X;
use Tests\Support\PortalClient;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk C14 and C15 (Pedram, 2026-12-21, Q8 and Q11): the client sees that the agency replied on an ad, with a mark until this person
 * opened it; and when every ad of the wave is approved by the client, everybody is told with the date and the downloads.
 */

/**
 * Zelda wrote a comment on the first ad, asked for changes on it and submitted; the agency answered.
 *
 * @return array{w: array<string, mixed>, batch: string, item: ClientAdBatchItem, zelda: PortalClient, top: string, reply: string}
 */
function repliedAd(): array
{
    $w = P::approved();
    $w['manager']->forceFill(['name' => 'Jess Marlow'])->save();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $z = P::client($w);
    $item = P::items($batch)[0];
    $top = (string) $z->post("ads/items/{$item->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 1200, 'body' => 'Brighter start?'])->assertCreated()->json('data.id');
    P::decideAll($z, $batch, [0]);
    P::submit($z, $batch)->assertOk();
    $reply = agencyReplies($w, $top, 'CANARY_REPLY_TEXT');

    return ['w' => $w, 'batch' => $batch, 'item' => $item, 'zelda' => $z, 'top' => $top, 'reply' => $reply];
}

/** @param  array<string, mixed>  $w */
function agencyReplies(array $w, string $comment, string $body): string
{
    return (string) F::as($w['manager'])->postJson(F::url($w, "/client-comments/{$comment}/replies"), ['request_id' => (string) Str::uuid(), 'body' => $body])->assertCreated()->json('data.id');
}

/** @return array<string, mixed> the batch's page: the fold of the creator, the first card, the list for Home */
function adPage(PortalClient $c, string $batch): array
{
    app('auth')->forgetGuards();
    $o = $c->get("ads/batches/{$batch}")->assertOk();
    $folder = $o->json('data.creators.0');

    return ['overview' => $o, 'folder' => $folder, 'card' => $c->get("ads/batches/{$batch}/creators/{$folder['id']}")->assertOk()->json('data.items.0')];
}

it('the card counts the replies and marks a new one; the folder and the batch name it; opening it clears it for that person only', function (): void {
    $s = repliedAd();
    $page = adPage($s['zelda'], $s['batch']);
    expect($page['card']['id'])->toBe($s['item']->ulid)->and($page['card']['replies'])->toBe(['count' => 1, 'unread' => true])
        ->and($page['folder']['unread_replies'])->toBe(1)
        ->and($page['overview']->json('data.unread_replies'))->toBe([['item' => $s['item']->ulid, 'label' => $s['item']->client_label]]);
    foreach (['CANARY_REPLY_TEXT', 'Marlow', 'Jess'] as $never) {
        expect((string) $page['overview']->getContent().json_encode($page['card']))->not->toContain($never);
    }

    $s['zelda']->post("ads/items/{$s['item']->ulid}/replies-read", ['reply' => $s['reply']])->assertOk()->assertJsonPath('data', ['read' => true]);
    $after = adPage($s['zelda'], $s['batch']);
    expect($after['card']['replies'])->toBe(['count' => 1, 'unread' => false])->and($after['folder']['unread_replies'])->toBe(0)->and($after['overview']->json('data.unread_replies'))->toBe([]);
    expect(adPage(P::client($s['w'], P::BEN), $s['batch'])['card']['replies'])->toBe(['count' => 1, 'unread' => true]);

    $newer = agencyReplies($s['w'], $s['top'], 'One more thing.');
    $z = P::client($s['w']);
    expect(adPage($z, $s['batch'])['card']['replies'])->toBe(['count' => 2, 'unread' => true]);

    // A removed reply is neither counted nor new.
    EditingComment::query()->withoutGlobalScopes()->where('ulid', $newer)->update(['body' => null, 'deleted_at' => now()]);
    expect(adPage($z, $s['batch'])['card']['replies'])->toBe(['count' => 1, 'unread' => false]);
});

it('a colleague\'s reply is not the agency\'s: it is neither counted nor marked', function (): void {
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $z = P::client($w);
    $item = P::items($batch)[0];
    $top = (string) $z->post("ads/items/{$item->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 1200, 'body' => 'Brighter start?'])->assertCreated()->json('data.id');
    P::client($w, P::BEN)->post("client-comments/{$top}/replies", ['request_id' => (string) Str::uuid(), 'body' => 'I agree.'])->assertCreated();
    $page = adPage(P::client($w), $batch);
    expect($page['card']['replies'])->toBe(['count' => 0, 'unread' => false])->and($page['overview']->json('data.unread_replies'))->toBe([]);
});

it('only a real agency reply of that ad can be marked: the client\'s own comment, another ad, another brand and a made-up id are the same 404', function (): void {
    $s = repliedAd();
    $other = P::items($s['batch'])[1]->ulid;
    $z = P::client($s['w']);
    $z->post("ads/items/{$s['item']->ulid}/replies-read", ['reply' => $s['top']])->assertNotFound();
    $z->post("ads/items/{$other}/replies-read", ['reply' => $s['reply']])->assertNotFound();
    $z->post("ads/items/{$s['item']->ulid}/replies-read", ['reply' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])->assertNotFound();
    $z->post("ads/items/{$s['item']->ulid}/replies-read", [])->assertStatus(422);
    $x = P::strangers($s['w']);
    P::client($s['w'], 'otto@second.example.test', $x['keyB'])->post("ads/items/{$s['item']->ulid}/replies-read", ['reply' => $s['reply']])->assertNotFound();
    expect(ClientReplyRead::query()->withoutGlobalScopes()->count())->toBe(0);
    P::client($s['w'])->post("ads/items/{$s['item']->ulid}/replies-read", ['reply' => $s['reply']])->assertOk();   // control
});

it('every ad approved by the client: the team\'s two pages and the client\'s list say how many and when, with the downloads', function (): void {
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $n = count(P::items($batch));
    $read = static function () use ($w): array {
        $progress = X::progress($w)->assertOk()->json('data');
        $deliverables = A::deliverables($w, $w['staff'])->assertOk()->json('data');

        return [$progress['client_approved'], $deliverables['client_approved'], P::client($w)->get('ads/batches')->assertOk()->json('data.approved_waves')];
    };
    expect($read())->toBe([null, null, []]);

    X::clientAnswers($w, $batch);
    [$a, $b, $waves] = $read();
    expect($a)->toBe($b)->and(array_keys($a))->toBe(['count', 'approved_at'])->and($a['count'])->toBe($n);
    expect($waves)->toHaveCount(1)->and(array_keys($waves[0]))->toBe(['wave', 'count', 'approved_at', 'downloads'])->and($waves[0]['wave'])->toBe(['id' => $w['wave']->ulid, 'name' => $w['wave']->name])
        ->and($waves[0]['count'])->toBe($n)->and($waves[0]['downloads'])->toHaveCount($n)->and(array_keys($waves[0]['downloads'][0]))->toBe(['id', 'label']);

    // The editor's own read-only page has no such line, and with the client's review off nobody has.
    expect(A::deliverables($w, $w['editor'])->assertOk()->json('data'))->not->toHaveKey('client_approved');
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    expect(A::deliverables($w, $w['staff'])->assertOk()->json('data'))->not->toHaveKey('client_approved')
        ->and(X::progress($w)->assertOk()->json('data'))->not->toHaveKey('client_approved');
});

it('no line while one ad was sent back, or another creator of the wave has no approved ads yet; downloads off: the line without files', function (): void {
    $w = P::approved();
    $batch = (string) P::send($w, downloads: false)->assertCreated()->json('data.id');
    X::clientAnswers($w, $batch, [0]);
    expect(X::progress($w)->json('data.client_approved'))->toBeNull();

    $w = P::approved();
    $batch = (string) P::send($w, downloads: false)->assertCreated()->json('data.id');
    X::clientAnswers($w, $batch);
    $waves = P::client($w)->get('ads/batches')->json('data.approved_waves');
    expect($waves)->toHaveCount(1)->and($waves[0]['downloads'])->toBe([]);

    X::creator($w, 'Second Creator', 'briefed');
    expect(X::progress($w)->json('data.client_approved'))->toBeNull()->and(P::client($w)->get('ads/batches')->json('data.approved_waves'))->toBe([]);
});
