<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Portal\Features\PortalEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2, binding rule: with `client_ad_review_enabled` off, or with `editing_enabled` or `portal_enabled` off under it,
| every NEW route (8 agency, 5 portal) is "not found", and nothing changes: no row, no mail, no bell, no board move. One call per route
| per flag; a positive control per route with the flag back on.
*/

/** @return array{w: array<string, mixed>, batch: string, items: list<ClientAdBatchItem>, sub: string, comment: string} */
function pl8Off(): array
{
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::current($batch);
    $z = P::client($w);
    $comment = (string) $z->post("ads/items/{$items[1]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 300, 'body' => 'Logo late.'])->assertCreated()->json('data.id');
    P::decideAll($z, $batch, [1]);
    $sub = (string) P::submit($z, $batch)->assertOk()->json('data.submission.id');

    return ['w' => $w, 'batch' => $batch, 'items' => $items, 'sub' => $sub, 'comment' => $comment];
}

/** @return array<string, int|string|null> what must not change */
function pl8OffState(array $w): array
{
    return [
        'rows' => DB::table('editing_rounds')->count() + DB::table('editing_comments')->count() + DB::table('client_ad_batch_items')->count()
            + DB::table('editing_ad_decisions')->count() + DB::table('client_ad_submissions')->whereNotNull('forwarded_at')->count(),
        'audit' => DB::table('audit_logs')->count(),
        'bells' => DB::table('notifications')->count(),
        'card' => BoardCard::query()->withoutGlobalScopes()->where('assignment_id', $w['assignment']->id)->value('column_id'),
    ];
}

it('every new AGENCY route is 404 not_found with each flag off; nothing is written, mailed, rung or moved; back on, each answers', function (string $off): void {
    $s = pl8Off();
    $w = $s['w'];
    $item = $s['items'][0]->ulid;
    $calls = [
        ['GET', P::batchUrl($w, $s['batch'], '/feedback'), []],
        ['GET', P::batchUrl($w, $s['batch'], "/items/{$s['items'][1]->ulid}/client-comments"), []],
        ['POST', F::url($w, "/client-comments/{$s['comment']}/replies"), ['request_id' => (string) Str::uuid(), 'body' => 'On it.']],
        ['POST', F::url($w, "/client-submissions/{$s['sub']}/send-to-editor"), ['notes' => []]],
        ['POST', P::batchUrl($w, $s['batch'], '/send-again'), []],
        ['GET', F::url($w, "/brands/{$w['brand']->ulid}/ad-library"), []],
        ['POST', F::url($w, "/ad-library/{$item}/play"), []],
        ['POST', F::url($w, "/ad-library/{$item}/download"), []],
    ];
    Mail::fake();
    $before = pl8OffState($w);
    Feature::deactivate($off);
    foreach ($calls as [$method, $url, $body]) {
        app(TenancyContext::class)->forget();
        expect(Feature::active($off))->toBeFalse();
        // Signed in directly: F::as() would arm the PL-7 flags again.
        $r = $this->actingAs($w['manager'])->json($method, $url, $body);
        expect([$r->getStatusCode(), $r->json('errors.0.code')])->toBe([404, 'not_found'], "{$off} {$method} {$url}");
    }
    expect(pl8OffState($w))->toBe($before);
    Mail::assertNothingSent();
    Feature::activate($off);   // positive control: each route is reached (none is 404)
    foreach ($calls as [$method, $url, $body]) {
        $r = F::as($w['manager'])->json($method, $url, $body);
        expect($r->getStatusCode())->not->toBe(404, "{$off} back on: {$method} {$url}");
    }
})->with([ClientAdReviewEnabled::NAME, EditingEnabled::NAME, PortalEnabled::NAME]);

it('every new PORTAL route is the fixed 404 with each flag off (with the portal off: as any portal route today); back on, each answers', function (string $off): void {
    $s = pl8Off();
    $w = $s['w'];
    $item = $s['items'][0]->ulid;
    $routes = [
        ['POST', "ads/batches/{$s['batch']}/submit", ['send_number' => 1, 'request_id' => (string) Str::uuid()]],
        ['POST', "ads/items/{$item}/download", []],
        ['GET', 'ads/library', []],
        ['POST', "ads/library/{$item}/play", []],
        ['POST', "ads/library/{$item}/download", []],
    ];
    $z = P::client($w);
    $fixed = $z->get('ads/batches/01ZZZZZZZZZZZZZZZZZZZZZZZZ')->getContent();
    Mail::fake();
    $before = pl8OffState($w);
    Feature::deactivate($off);
    app('auth')->forgetGuards();
    $today = $z->get('waves');
    foreach ($routes as [$method, $path, $body]) {
        $res = $method === 'GET' ? $z->get($path) : $z->post($path, $body);
        if ($off === PortalEnabled::NAME) {
            expect([$res->getStatusCode(), $res->json('errors.0.code')])->toBe([$today->getStatusCode(), $today->json('errors.0.code')], "{$off} {$method} {$path}")
                ->and($res->getStatusCode())->not->toBe(200);
        } else {
            expect([$res->getStatusCode(), $res->getContent()])->toBe([404, $fixed], "{$off} {$method} {$path}");
        }
    }
    expect(pl8OffState($w))->toBe($before);
    Mail::assertNothingSent();
    Feature::activate($off);
    app('auth')->forgetGuards();
    if ($off !== PortalEnabled::NAME) {
        foreach ($routes as [$method, $path, $body]) {
            $res = $method === 'GET' ? $z->get($path) : $z->post($path, $body);
            expect($res->getStatusCode())->not->toBe(404, "{$off} back on: {$method} {$path}");
        }
    }
})->with([ClientAdReviewEnabled::NAME, EditingEnabled::NAME, PortalEnabled::NAME]);

it('with the flag off, the PL-7 editor round keeps its PL-7 shape (no client_comments key)', function (): void {
    $s = pl8Off();
    P::sendToEditor($s['w'], $s['sub'])->assertOk();
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    $rev = F::as($s['w']['editor'])->getJson(F::jobUrl($s['w'], $s['w']['job'], '/revisions'))->assertOk();
    expect(Feature::active(ClientAdReviewEnabled::NAME))->toBeFalse();
    foreach ($rev->json('data.ads') as $ad) {
        expect($ad)->not->toHaveKey('client_comments');
    }
    Feature::activate(ClientAdReviewEnabled::NAME);   // control: on, the key is there
    $on = F::as($s['w']['editor'])->getJson(F::jobUrl($s['w'], $s['w']['job'], '/revisions'))->assertOk();
    expect($on->json('data.ads.0'))->toHaveKey('client_comments');
});
