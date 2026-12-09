<?php

declare(strict_types=1);

use App\Modules\Portal\Http\Middleware\UsePortalSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.1 S2 spike. The portal gets its own cookie, table and 30-day lifetime on `api/v1/portal/*` for that request only; every
 * other path behaves as before. Sessions run on the database driver here so the tables can be read.
 */

const PORTAL_ORIGIN = 'https://portal.example.test';
const MAIN_ORIGIN = 'http://127.0.0.1:5173';

beforeEach(function (): void {
    config([
        'session.driver' => 'database',
        'session.domain' => '.example.test', // the main app's setting; the portal cookie must ignore it
        'portal.url' => PORTAL_ORIGIN,
    ]);
    Route::middleware('api')->prefix('api/v1')->group(function (): void {
        Route::post('portal/_spike', static fn () => response()->noContent());
        Route::post('_spike_main', static fn () => response()->noContent());
        Route::get('_spike_cfg', static fn () => response()->json([
            'cookie' => config('session.cookie'), 'table' => config('session.table'), 'lifetime' => config('session.lifetime'),
            'driver' => config('session.driver'), 'domain' => config('session.domain'),
        ]));
    });
});

function cookieOf($response, string $name): ?Cookie
{
    foreach ($response->headers->getCookies() as $cookie) {
        if ($cookie->getName() === $name) {
            return $cookie;
        }
    }

    return null;
}

function cookieOrFail($response, string $name): Cookie
{
    return cookieOf($response, $name) ?? throw new RuntimeException("No cookie {$name}.");
}

/** What the browser sends back: the cookie value exactly as the server set it (still encrypted). */
function rawCookie($response, string $name): string
{
    $cookie = cookieOf($response, $name);

    return $cookie === null ? '' : (string) $cookie->getValue();
}

it('a portal request gets its own cookie, table, 30 days and a host-only cookie', function (): void {
    $r = $this->withHeaders(['Origin' => PORTAL_ORIGIN])->get('/api/v1/portal/csrf-cookie');

    $r->assertNoContent();
    $session = cookieOrFail($r->baseResponse, 'catalyst_portal_session');
    // PL-8 Part P: PORTAL_COOKIE_DOMAIN unset -> host-only (null), as in PL-4.1; the anti-forgery cookie has the portal's own name.
    expect($session)->not->toBeNull()
        ->and(cookieOf($r->baseResponse, 'catalyst_main_session'))->toBeNull()
        ->and($session->getDomain())->toBeNull()
        ->and($session->isHttpOnly())->toBeTrue()
        ->and(strtolower($session->getSameSite() ?? ''))->toBe('lax')
        ->and(cookieOf($r->baseResponse, 'PORTAL-XSRF-TOKEN'))->not->toBeNull()
        ->and(cookieOrFail($r->baseResponse, 'PORTAL-XSRF-TOKEN')->getDomain())->toBeNull()
        ->and(cookieOf($r->baseResponse, 'XSRF-TOKEN'))->toBeNull()
        // 30 days, give or take the seconds the request took
        ->and(abs($session->getExpiresTime() - (time() + 43200 * 60)))->toBeLessThan(120)
        ->and(DB::table('portal_sessions')->count())->toBe(1)
        ->and(DB::table('sessions')->count())->toBe(0);
});

it('the next request to any other path is unchanged: config restored, main cookie, main table, 120 minutes', function (): void {
    $before = config('session');
    $this->withHeaders(['Origin' => PORTAL_ORIGIN])->get('/api/v1/portal/csrf-cookie')->assertNoContent();
    expect(config('session'))->toBe($before);

    $r = $this->withHeaders(['Origin' => MAIN_ORIGIN])->get('/sanctum/csrf-cookie');
    $main = cookieOrFail($r->baseResponse, 'catalyst_main_session');

    expect($main)->not->toBeNull()
        ->and($main->getDomain())->toBe('.example.test')
        ->and(abs($main->getExpiresTime() - (time() + 120 * 60)))->toBeLessThan(120)
        ->and(cookieOf($r->baseResponse, 'catalyst_portal_session'))->toBeNull()
        ->and(DB::table('sessions')->count())->toBe(1)
        ->and(DB::table('portal_sessions')->count())->toBe(1);
});

it('a path that merely starts like the portal prefix is not the portal', function (): void {
    foreach (['api/v1/portalx', 'api/v1/portal-admin', 'api/v1/admin/portal', 'api/v1/me'] as $path) {
        expect(UsePortalSession::shouldApply(Request::create('/'.$path)))->toBeFalse($path);
    }
    foreach (['api/v1/portal', 'api/v1/portal/csrf-cookie', 'api/v1/portal/entry/abc'] as $path) {
        expect(UsePortalSession::shouldApply(Request::create('/'.$path)))->toBeTrue($path);
    }
});

it('starts the session exactly once on a portal request (one read, no second store)', function (): void {
    $first = $this->withHeaders(['Origin' => PORTAL_ORIGIN])->get('/api/v1/portal/csrf-cookie');
    $cookie = rawCookie($first->baseResponse, 'catalyst_portal_session');

    $reads = 0;
    DB::listen(function ($q) use (&$reads): void {
        if (preg_match('/^\s*select .* from [`"]?portal_sessions[`"]?/i', $q->sql) === 1) {
            $reads++;
        }
    });
    $this->withHeaders(['Origin' => PORTAL_ORIGIN])->withUnencryptedCookie('catalyst_portal_session', $cookie)->get('/api/v1/portal/csrf-cookie')->assertNoContent();

    expect($reads)->toBe(1)
        ->and(DB::table('portal_sessions')->count())->toBe(1);
});

it('CSRF holds on a portal POST: 419 without the token, 204 with it', function (): void {
    $first = $this->withHeaders(['Origin' => PORTAL_ORIGIN])->get('/api/v1/portal/csrf-cookie');
    $session = rawCookie($first->baseResponse, 'catalyst_portal_session');
    // The browser copies the (encrypted) PORTAL-XSRF-TOKEN cookie value into the header (PL-8 Part P: the portal's own name).
    $xsrf = rawCookie($first->baseResponse, 'PORTAL-XSRF-TOKEN');
    expect($xsrf)->not->toBe('');

    // Laravel skips the CSRF check while APP_ENV is `testing`; run this one as a real environment.
    app()['env'] = 'staging';
    $with = fn () => $this->withHeaders(['Origin' => PORTAL_ORIGIN])->withUnencryptedCookie('catalyst_portal_session', $session);

    $with()->post('/api/v1/portal/_spike', [], ['Accept' => 'application/json'])->assertStatus(419);
    $res = $with()->withHeaders(['X-XSRF-TOKEN' => $xsrf])->post('/api/v1/portal/_spike', [], ['Accept' => 'application/json']);
    $res->assertNoContent();
});

it('PL-8 Part P: with PORTAL_COOKIE_DOMAIN set, both portal cookies carry that domain and are Secure; SESSION_DOMAIN is not used', function (): void {
    config(['portal.cookie_domain' => '.portal-parent.example.test']);
    $r = $this->withHeaders(['Origin' => PORTAL_ORIGIN])->get('/api/v1/portal/csrf-cookie');

    $session = cookieOrFail($r->baseResponse, 'catalyst_portal_session');
    $xsrf = cookieOrFail($r->baseResponse, 'PORTAL-XSRF-TOKEN');
    expect($session->getDomain())->toBe('.portal-parent.example.test')
        ->and($session->isSecure())->toBeTrue()
        ->and($session->isHttpOnly())->toBeTrue()
        ->and($xsrf->getDomain())->toBe('.portal-parent.example.test')
        ->and($xsrf->isSecure())->toBeTrue()
        ->and($xsrf->isHttpOnly())->toBeFalse()
        ->and(strtolower($xsrf->getSameSite() ?? ''))->toBe('lax')
        ->and(cookieOf($r->baseResponse, 'XSRF-TOKEN'))->toBeNull()
        // and the main app's setting is back for the next request
        ->and(config('session.domain'))->toBe('.example.test');
});

it('a portal cookie sent to a non-portal path is just an unknown cookie, and a main cookie sent to the portal is not read', function (): void {
    $p = $this->withHeaders(['Origin' => PORTAL_ORIGIN])->get('/api/v1/portal/csrf-cookie');
    $m = $this->withHeaders(['Origin' => MAIN_ORIGIN])->get('/sanctum/csrf-cookie');
    $portalCookie = rawCookie($p->baseResponse, 'catalyst_portal_session');
    $mainCookie = rawCookie($m->baseResponse, 'catalyst_main_session');
    $mainRow = DB::table('sessions')->first();

    // main cookie on a portal request: the portal reads only its own cookie, so a NEW portal session starts
    $r = $this->withHeaders(['Origin' => PORTAL_ORIGIN])->withUnencryptedCookie('catalyst_main_session', $mainCookie)->get('/api/v1/portal/csrf-cookie');
    expect(cookieOf($r->baseResponse, 'catalyst_portal_session'))->not->toBeNull()
        ->and(DB::table('portal_sessions')->count())->toBe(2)
        ->and((array) DB::table('sessions')->first())->toBe((array) $mainRow);

    // portal cookie on a main request: ignored (a new main session starts, the portal one is untouched)
    $portalRow = (array) DB::table('portal_sessions')->where('id', '!=', '')->orderBy('id')->first();
    $r2 = $this->withHeaders(['Origin' => MAIN_ORIGIN])->withUnencryptedCookie('catalyst_portal_session', $portalCookie)->get('/sanctum/csrf-cookie');
    expect(cookieOf($r2->baseResponse, 'catalyst_main_session'))->not->toBeNull()
        ->and((array) DB::table('portal_sessions')->orderBy('id')->first())->toBe($portalRow);
});

it('an existing main session is byte-for-byte unaffected by portal traffic in between', function (): void {
    $m = $this->withHeaders(['Origin' => MAIN_ORIGIN])->get('/sanctum/csrf-cookie');
    $mainCookie = rawCookie($m->baseResponse, 'catalyst_main_session');
    $before = (array) DB::table('sessions')->first();

    foreach (range(1, 3) as $_) {
        $this->withHeaders(['Origin' => PORTAL_ORIGIN])->get('/api/v1/portal/csrf-cookie')->assertNoContent();
    }
    expect((array) DB::table('sessions')->first())->toBe($before)->and(DB::table('sessions')->count())->toBe(1);

    // The main cookie still opens the same main session afterwards.
    $again = $this->withHeaders(['Origin' => MAIN_ORIGIN])->withUnencryptedCookie('catalyst_main_session', $mainCookie)->get('/api/v1/_spike_cfg');
    $again->assertOk()->assertJson(['cookie' => 'catalyst_main_session', 'table' => 'sessions', 'lifetime' => 120, 'driver' => 'database']);
    expect(DB::table('sessions')->count())->toBe(1)
        ->and(DB::table('sessions')->where('id', $before['id'])->exists())->toBeTrue();
});

it('a request with no portal Origin or Referer is not stateful: no portal session starts', function (): void {
    $r = $this->withHeader('Origin', '')->get('/api/v1/portal/csrf-cookie');

    expect(cookieOf($r->baseResponse, 'catalyst_portal_session'))->toBeNull()
        ->and(DB::table('portal_sessions')->count())->toBe(0);
});

it('the portal origin is stateful only on portal paths', function (): void {
    $r = $this->withHeaders(['Origin' => PORTAL_ORIGIN])->get('/api/v1/_spike_cfg');

    expect(cookieOf($r->baseResponse, 'catalyst_main_session'))->toBeNull()
        ->and(cookieOf($r->baseResponse, 'catalyst_portal_session'))->toBeNull();
});
