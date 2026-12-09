<?php

declare(strict_types=1);

use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Services\ClientAdMedia;
use App\Modules\Portal\Features\PortalEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl8Fixtures as P;
use Tests\Support\PortalClient;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 1 (plan §4.2, §5, RQ12): the client's wall. Every portal ads route answers the portal's ONE fixed 404, byte for byte,
| for a foreign brand, another agency, a withdrawn batch, a missing id and junk; with the flag off and with each flag it needs off. The
| client sees the SENT version only: a newer internal version's ulid and object key never appear, and play signs the sent version's key.
*/

const PL8_MISSING = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

/**
 * Every portal ads route, as [method, path, body], for a batch, a creator folder, an item and a client comment.
 *
 * @return list<array{0: string, 1: string, 2: array<string, mixed>}>
 */
function pl8Routes(string $batch, string $creator, string $item, string $comment): array
{
    $rid = static fn (): string => (string) Str::uuid();

    return [
        ['GET', "ads/batches/{$batch}", []],
        ['GET', "ads/batches/{$batch}/creators/{$creator}", []],
        ['GET', "ads/items/{$item}", []],
        ['GET', "ads/items/{$item}/comments", []],
        ['POST', "ads/items/{$item}/play", []],
        ['POST', "ads/items/{$item}/comments", ['request_id' => $rid(), 'at_ms' => 500, 'body' => 'Looks good.']],
        ['POST', "ads/items/{$item}/decision", ['decision' => 'approved', 'note' => null, 'revision' => 0]],
        ['POST', "client-comments/{$comment}/replies", ['request_id' => $rid(), 'body' => 'Agreed.']],
        ['POST', "client-comments/{$comment}/edit", ['body' => 'Edited.']],
        ['POST', "client-comments/{$comment}/delete", []],
    ];
}

/**
 * @param  array{0: string, 1: string, 2: array<string, mixed>}  $r
 * @return TestResponse<Response>
 */
function pl8Call(PortalClient $c, array $r): TestResponse
{
    return $r[0] === 'GET' ? $c->get($r[1]) : $c->post($r[1], $r[2]);
}

/** @return array{w: array<string, mixed>, batch: string, creator: string, item: string, comment: string, zelda: PortalClient} */
function pl8Sent(): array
{
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $zelda = P::client($w);
    $creator = (string) $zelda->get("ads/batches/{$batch}")->assertOk()->json('data.creators.0.id');
    $item = P::items($batch)[0]->ulid;
    $comment = (string) $zelda->post("ads/items/{$item}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 100, 'body' => 'First note.'])->assertCreated()->json('data.id');

    return ['w' => $w, 'batch' => $batch, 'creator' => $creator, 'item' => $item, 'comment' => $comment, 'zelda' => $zelda];
}

it('positive control: the brand\'s own person reads the list, the batch, the folder, the item and the comments, and plays the ad', function (): void {
    $s = pl8Sent();
    $z = $s['zelda'];
    expect($z->get('ads/batches')->assertOk()->json('data.batches.0.id'))->toBe($s['batch']);
    foreach (pl8Routes($s['batch'], $s['creator'], $s['item'], $s['comment']) as $r) {
        if (str_contains($r[1], '/delete') || str_contains($r[1], '/decision')) {
            continue;   // writes with their own tests; delete would remove the comment the others need
        }
        expect(pl8Call($z, $r)->getStatusCode())->toBeIn([200, 201], "{$r[0]} {$r[1]}");
    }
    expect($z->get("ads/batches/{$s['batch']}")->headers->get('Cache-Control'))->toContain('no-store');
});

it('a person of another brand of the same agency, and of another agency, gets the same fixed 404 bytes as a missing and a junk id on every route', function (): void {
    $s = pl8Sent();
    $fixed = $s['zelda']->get('ads/batches/'.PL8_MISSING)->assertNotFound()->getContent();
    foreach ([PL8_MISSING, 'junk'] as $id) {
        foreach (pl8Routes($id, $id, $id, $id) as $r) {
            expect(pl8Call($s['zelda'], $r)->getContent())->toBe($fixed, "missing {$r[0]} {$r[1]}");
        }
    }
    // Each stranger signs in on a fresh client and walks every route before the next one signs in (one test "browser").
    $x = P::strangers($s['w']);
    foreach (['otto' => ['otto@second.example.test', $x['keyB']], 'olga' => ['olga@far.example.test', $x['keyOther']]] as $who => [$email, $key]) {
        $c = P::client($s['w'], $email, $key);
        expect($c->get('ads/batches')->assertOk()->json('data.batches'))->toBe([], $who);
        foreach (pl8Routes($s['batch'], $s['creator'], $s['item'], $s['comment']) as $r) {
            $res = pl8Call($c, $r);
            expect($res->getStatusCode())->toBe(404, "{$who} {$r[0]} {$r[1]}");
            expect($res->getContent())->toBe($fixed, "{$who} {$r[0]} {$r[1]}");
        }
    }
    // Nothing was written by the strangers' posts (the one comment is Zelda's own).
    expect(DB::table('editing_comments')->where('audience', 'client')->count())->toBe(1);
    expect(DB::table('client_ad_drafts')->count())->toBe(0);
});

it('a withdrawn batch is the fixed 404 on every route and leaves the list', function (): void {
    $s = pl8Sent();
    $fixed = $s['zelda']->get('ads/batches/'.PL8_MISSING)->getContent();
    F::as($s['w']['manager'])->postJson(P::batchUrl($s['w'], $s['batch'], '/withdraw'))->assertOk();
    $z = P::client($s['w']);
    expect($z->get('ads/batches')->assertOk()->json('data.batches'))->toBe([]);
    foreach (pl8Routes($s['batch'], $s['creator'], $s['item'], $s['comment']) as $r) {
        expect(pl8Call($z, $r)->getContent())->toBe($fixed, "{$r[0]} {$r[1]}");
    }
});

it('with the flag off, or with editing or the portal off under it, every ads route is the fixed 404; nothing is read or written', function (string $off): void {
    $s = pl8Sent();
    $fixed = $s['zelda']->get('ads/batches/'.PL8_MISSING)->getContent();
    $routes = [['GET', 'ads/batches', []], ...pl8Routes($s['batch'], $s['creator'], $s['item'], $s['comment'])];
    Feature::deactivate($off);
    app('auth')->forgetGuards();
    // With the portal itself off, the portal answers every signed-in route as it does today (the PL-4 route `waves` is the yardstick).
    $today = $s['zelda']->get('waves');
    foreach ($routes as $r) {
        $res = pl8Call($s['zelda'], $r);
        if ($off === PortalEnabled::NAME) {
            expect([$res->getStatusCode(), $res->json('errors.0.code')])->toBe([$today->getStatusCode(), $today->json('errors.0.code')], "{$off} {$r[0]} {$r[1]}");
            expect($res->getStatusCode())->not->toBe(200);
        } else {
            expect($res->getStatusCode())->toBe(404, "{$off} {$r[0]} {$r[1]}");
            expect($res->getContent())->toBe($fixed, "{$off} {$r[0]} {$r[1]}");
        }
    }
    expect(DB::table('editing_comments')->where('audience', 'client')->count())->toBe(1);
    expect(DB::table('client_ad_drafts')->count())->toBe(0);
    Feature::activate($off);   // positive control: back on, the same session reads again
    app('auth')->forgetGuards();
    if ($off !== PortalEnabled::NAME) {
        $s['zelda']->get("ads/batches/{$s['batch']}")->assertOk();
    }
})->with([ClientAdReviewEnabled::NAME, EditingEnabled::NAME, PortalEnabled::NAME]);

it('the client sees the SENT version only: a newer internal version\'s ulid and keys never appear, and play signs the sent version\'s key', function (): void {
    $s = pl8Sent();
    $item = P::items($s['batch'])[0];
    $sent = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->firstOrFail();
    $newer = P::testOnlyNewVersion($item, 'pl8-newer-canary');
    $z = $s['zelda'];
    $bodies = [];
    foreach ([['GET', 'ads/batches', []], ...pl8Routes($s['batch'], $s['creator'], $s['item'], $s['comment'])] as $r) {
        if ($r[0] === 'POST' && ! str_contains($r[1], '/play')) {
            continue;
        }
        $bodies[] = (string) pl8Call($z, $r)->getContent();
    }
    $all = implode("\n", $bodies);
    expect([str_contains($all, $newer->ulid), str_contains($all, 'pl8-newer-canary'), str_contains($all, $sent->ulid)])->toBe([false, false, false]);
    $play = $z->post("ads/items/{$s['item']}/play")->assertOk();
    $url = (string) $play->json('data.url');
    expect([str_contains($url, $sent->object_key), str_contains($url, 'pl8-newer-canary')])->toBe([true, false]);
    expect($z->get("ads/items/{$s['item']}")->json('data.version.number'))->toBe((int) $sent->number);
});

it('RQ12: the play link lives 15 minutes, inline; thumbnails 15; downloads (Part 2) 5', function (): void {
    expect(ClientAdMedia::PLAY_SECONDS)->toBe(900)->and(ClientAdMedia::THUMBNAIL_SECONDS)->toBe(900)->and(ClientAdMedia::DOWNLOAD_SECONDS)->toBe(300);
    $s = pl8Sent();
    $play = $s['zelda']->post("ads/items/{$s['item']}/play")->assertOk();
    expect($play->json('data.expires_in'))->toBe(900);
    expect((string) $play->json('data.url'))->toContain('expires=15')->toContain('cd=inline');
    expect($play->headers->get('Cache-Control'))->toContain('no-store');
});

it('RQ12: no signed link is ever written to the log, the audit table, a notification or a stored row', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.json_encode($e->context);
    });
    $s = pl8Sent();
    $z = $s['zelda'];
    expect((string) $z->post("ads/items/{$s['item']}/play")->assertOk()->getContent())->toContain(FakeFootageStorage::CANARY);   // control
    $z->get("ads/batches/{$s['batch']}/creators/{$s['creator']}")->assertOk();
    $z->get("ads/items/{$s['item']}")->assertOk();
    foreach (['audit_logs', 'notifications', 'client_ad_batches', 'client_ad_batch_items', 'client_ad_drafts', 'client_ad_submissions', 'editing_comments', 'portal_sessions'] as $table) {
        if (! Schema::hasTable($table)) {
            continue;
        }
        $dump = (string) json_encode(DB::table($table)->get());
        expect(str_contains($dump, FakeFootageStorage::CANARY) || str_contains($dump, 'X-Amz-Signature'))->toBeFalse($table);
    }
    $log = implode("\n", $logged);
    expect([str_contains($log, FakeFootageStorage::CANARY), str_contains($log, 'X-Amz-Signature')])->toBe([false, false]);
});
