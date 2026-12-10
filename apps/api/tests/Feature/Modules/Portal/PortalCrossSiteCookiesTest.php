<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Portal\Events\ClientCodeIssued;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-8 Part P (plan §2.6, reviewer rulings 2c and 2d of 2026-12-09). Two sessions in one browser across real sub-domains of one
 * parent domain: main on app.example.test, the portal on portal.example.test, the API on api.example.test, SESSION_DOMAIN and
 * PORTAL_COOKIE_DOMAIN both `.example.test`. The "browser" is a cookie jar that, like a real one, sends EVERY cookie of the parent
 * domain on every request to the API, whichever page made it.
 */

const XS_API = 'https://api.example.test';
const XS_MAIN = 'https://app.example.test';
const XS_PORTAL = 'https://portal.example.test';
const XS_DOMAIN = '.example.test';

// The jar: name => raw value as the server set it (still encrypted). xsSet: the cookies the last response set.
$GLOBALS['xsJar'] = [];
$GLOBALS['xsSet'] = [];

beforeEach(function (): void {
    $GLOBALS['xsJar'] = [];
    $GLOBALS['xsSet'] = [];
    RateLimiter::for('auth-ip', static fn (Request $request): Limit => Limit::none());
    RateLimiter::for('auth-login-email', static fn (Request $request): Limit => Limit::none());
    config([
        'session.driver' => 'database',
        'session.domain' => XS_DOMAIN,
        'session.secure' => true,
        'portal.cookie_domain' => XS_DOMAIN,
        'portal.url' => XS_PORTAL,
        'portal.code.min_response_ms' => 0,
        'sanctum.stateful' => ['app.example.test'],
        'mail.default' => 'array',
    ]);
    Route::middleware('api')->prefix('api/v1')->group(function (): void {
        Route::post('portal/_xs_write', static fn () => response()->noContent());
        Route::post('_xs_main_write', static fn () => response()->noContent());
    });
});

/**
 * One request from a page at $origin to the API, with the whole jar; the jar keeps what the API sets.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, string>  $headers
 * @param  list<string>|null  $only
 * @return TestResponse<Response>
 */
function xs(string $origin, string $method, string $path, array $data = [], array $headers = [], ?array $only = null): TestResponse
{
    // `call()` takes cookies and headers only as its own arguments (the with* helpers are applied by get()/post(), not by call()).
    // The cookies go exactly as the server set them (still encrypted), as a browser sends them back.
    $cookies = [];
    foreach ($GLOBALS['xsJar'] as $name => $value) {
        if ($only === null || in_array($name, $only, true)) {
            $cookies[$name] = $value;
        }
    }
    $server = ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => $origin];
    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }
    $r = PortalFixtures::current()->call($method, XS_API.$path, $data, $cookies, [], $server);
    $GLOBALS['xsSet'] = [];
    foreach ($r->baseResponse->headers->getCookies() as $c) {
        $GLOBALS['xsSet'][$c->getName()] = $c;
        // A probe with a chosen subset of cookies ($only) does not change the browser's jar.
        if ($only === null) {
            $GLOBALS['xsJar'][$c->getName()] = (string) $c->getValue();
        }
    }

    return $r;
}

/** The cookie the LAST response set, by name, or null. */
function xsSet(string $name): ?Cookie
{
    return $GLOBALS['xsSet'][$name] ?? null;
}

/** The value the page copies into X-XSRF-TOKEN: the cookie's value exactly as the server set it. */
function xsToken(string $name): string
{
    return $GLOBALS['xsJar'][$name] ?? '';
}

/** Sign in to main (password) and to the portal (code), the way the two web apps do it, in one jar. */
function xsSignInBoth(): void
{
    $user = User::factory()->createOne(['email' => 'main-person@example.test']);
    xs(XS_MAIN, 'GET', '/sanctum/csrf-cookie');
    xs(XS_MAIN, 'POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => 'password-12chars'], ['X-XSRF-TOKEN' => xsToken('XSRF-TOKEN')])->assertOk();

    $world = PortalFixtures::world();
    PortalFixtures::armed();
    $key = (string) app(BrandPortalAddress::class)->ensure($world['brand'])->public_key;
    PortalFixtures::person($world['brand'], 'Cross Site', 'cross@client.example.test', 'active');
    $codes = [];
    Event::listen(ClientCodeIssued::class, function (ClientCodeIssued $e) use (&$codes): void {
        $codes[] = $e->code();
    });
    xs(XS_PORTAL, 'GET', '/api/v1/portal/csrf-cookie')->assertNoContent();
    xs(XS_PORTAL, 'POST', '/api/v1/portal/code/request', ['key' => $key, 'email' => 'cross@client.example.test'], ['X-XSRF-TOKEN' => xsToken('PORTAL-XSRF-TOKEN')])->assertStatus(202);
    xs(XS_PORTAL, 'POST', '/api/v1/portal/code/verify', ['key' => $key, 'email' => 'cross@client.example.test', 'code' => (string) end($codes)], ['X-XSRF-TOKEN' => xsToken('PORTAL-XSRF-TOKEN')])->assertOk();
    app('auth')->forgetGuards();
}

it('(1) both signed in: the jar holds the four cookies, each on the parent domain, and each side reads its own person', function (): void {
    xsSignInBoth();

    foreach (['catalyst_main_session', 'catalyst_portal_session', 'XSRF-TOKEN', 'PORTAL-XSRF-TOKEN'] as $name) {
        expect($GLOBALS['xsJar'])->toHaveKey($name);
    }
    $portal = xs(XS_PORTAL, 'GET', '/api/v1/portal/me');
    $portal->assertOk();
    expect(xsSet('PORTAL-XSRF-TOKEN')?->getDomain())->toBe(XS_DOMAIN)
        ->and(xsSet('catalyst_portal_session')?->getDomain())->toBe(XS_DOMAIN)
        ->and(xsSet('catalyst_portal_session')?->isSecure())->toBeTrue();
    $main = xs(XS_MAIN, 'GET', '/api/v1/me');
    $main->assertOk();
    expect(xsSet('XSRF-TOKEN')?->getDomain())->toBe(XS_DOMAIN)
        ->and(xsSet('catalyst_main_session')?->getDomain())->toBe(XS_DOMAIN);
});

it('(2) a portal write with the portal token succeeds and leaves main\'s XSRF-TOKEN alone; (6) no portal response sets XSRF-TOKEN', function (): void {
    xsSignInBoth();
    $mainToken = $GLOBALS['xsJar']['XSRF-TOKEN'];
    app()['env'] = 'staging'; // Laravel skips the CSRF check while APP_ENV is `testing`

    xs(XS_PORTAL, 'POST', '/api/v1/portal/_xs_write', [], ['X-XSRF-TOKEN' => xsToken('PORTAL-XSRF-TOKEN')])->assertNoContent();
    expect(xsSet('XSRF-TOKEN'))->toBeNull()
        ->and(xsSet('PORTAL-XSRF-TOKEN'))->not->toBeNull()
        ->and($GLOBALS['xsJar']['XSRF-TOKEN'])->toBe($mainToken);
    xs(XS_PORTAL, 'GET', '/api/v1/portal/me')->assertOk();
    expect(xsSet('XSRF-TOKEN'))->toBeNull();
});

it('(3) a main write with main\'s token succeeds and leaves the portal token and the portal session alone', function (): void {
    xsSignInBoth();
    $portalToken = $GLOBALS['xsJar']['PORTAL-XSRF-TOKEN'];
    $portalSession = $GLOBALS['xsJar']['catalyst_portal_session'];
    $portalRows = DB::table('portal_sessions')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    app()['env'] = 'staging';

    xs(XS_MAIN, 'POST', '/api/v1/_xs_main_write', [], ['X-XSRF-TOKEN' => xsToken('XSRF-TOKEN')])->assertNoContent();
    expect(xsSet('PORTAL-XSRF-TOKEN'))->toBeNull()
        ->and(xsSet('catalyst_portal_session'))->toBeNull()
        ->and($GLOBALS['xsJar']['PORTAL-XSRF-TOKEN'])->toBe($portalToken)
        ->and($GLOBALS['xsJar']['catalyst_portal_session'])->toBe($portalSession)
        ->and(DB::table('portal_sessions')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all())->toBe($portalRows);
    xs(XS_PORTAL, 'GET', '/api/v1/portal/me')->assertOk();
});

it('(4) a portal write with main\'s token is refused 419, and a main write with the portal\'s token too', function (): void {
    xsSignInBoth();
    app()['env'] = 'staging';

    xs(XS_PORTAL, 'POST', '/api/v1/portal/_xs_write', [], ['X-XSRF-TOKEN' => xsToken('XSRF-TOKEN')])->assertStatus(419);
    xs(XS_MAIN, 'POST', '/api/v1/_xs_main_write', [], ['X-XSRF-TOKEN' => xsToken('PORTAL-XSRF-TOKEN')])->assertStatus(419);
    // positive controls, same jar, right tokens
    xs(XS_PORTAL, 'POST', '/api/v1/portal/_xs_write', [], ['X-XSRF-TOKEN' => xsToken('PORTAL-XSRF-TOKEN')])->assertNoContent();
    xs(XS_MAIN, 'POST', '/api/v1/_xs_main_write', [], ['X-XSRF-TOKEN' => xsToken('XSRF-TOKEN')])->assertNoContent();
});

it('(5) main\'s session cookie alone signs no one in on a portal path, and the portal\'s alone signs no one in on a main path', function (): void {
    xsSignInBoth();

    xs(XS_PORTAL, 'GET', '/api/v1/portal/me', only: ['catalyst_main_session', 'XSRF-TOKEN'])->assertStatus(401);
    xs(XS_MAIN, 'GET', '/api/v1/me', only: ['catalyst_portal_session', 'PORTAL-XSRF-TOKEN'])->assertStatus(401);
    // positive controls
    xs(XS_PORTAL, 'GET', '/api/v1/portal/me', only: ['catalyst_portal_session'])->assertOk();
    xs(XS_MAIN, 'GET', '/api/v1/me', only: ['catalyst_main_session'])->assertOk();
});

it('(7) with PORTAL_COOKIE_DOMAIN unset both portal cookies are host-only, while main keeps SESSION_DOMAIN', function (): void {
    config(['portal.cookie_domain' => null]);
    xs(XS_PORTAL, 'GET', '/api/v1/portal/csrf-cookie')->assertNoContent();
    expect(xsSet('catalyst_portal_session'))->not->toBeNull()
        ->and(xsSet('catalyst_portal_session')?->getDomain())->toBeNull()
        ->and(xsSet('PORTAL-XSRF-TOKEN')?->getDomain())->toBeNull();
    xs(XS_MAIN, 'GET', '/sanctum/csrf-cookie');
    expect(xsSet('XSRF-TOKEN')?->getDomain())->toBe(XS_DOMAIN);
});

it('ruling 2c: the portal\'s token address is a portal path; the shared sanctum address with the portal\'s Origin signs no one in and writes no portal cookie', function (): void {
    // The portal web app fetches its token from `<API>/api/v1/portal/csrf-cookie` (portalApi.ts ensureCsrf): a portal path.
    expect(route('portal.csrf-cookie', [], false))->toBe('/api/v1/portal/csrf-cookie');
    xs(XS_PORTAL, 'GET', '/api/v1/portal/csrf-cookie')->assertNoContent();
    expect(xsSet('PORTAL-XSRF-TOKEN'))->not->toBeNull(); // positive control: the portal path does write the portal's cookies
    $GLOBALS['xsJar'] = [];
    $rowsBefore = DB::table('portal_sessions')->count();

    xs(XS_PORTAL, 'GET', '/sanctum/csrf-cookie');
    expect(xsSet('catalyst_portal_session'))->toBeNull()
        ->and(xsSet('PORTAL-XSRF-TOKEN'))->toBeNull()
        ->and(DB::table('portal_sessions')->count())->toBe($rowsBefore);
    // Whatever it did set (a MAIN anonymous session and main's token, as for any caller of the shared address) signs no one in.
    xs(XS_PORTAL, 'GET', '/api/v1/portal/me')->assertStatus(401);
    xs(XS_MAIN, 'GET', '/api/v1/me')->assertStatus(401);
});

it('ruling 2d, tightened by R.5.1 (2026-12-10): a valid portal session cookie on a portal path with the MAIN app\'s Origin is refused', function (): void {
    xsSignInBoth();

    // PIN CHANGED ON PURPOSE (Part 1 recorded 200 here; R.5.1 rules it refused): 403 `portal.origin_refused`, before any cookie is read.
    xs(XS_MAIN, 'GET', '/api/v1/portal/me', only: ['catalyst_portal_session'])->assertStatus(403)->assertJsonPath('errors.0.code', 'portal.origin_refused');
    expect(xsSet('catalyst_portal_session'))->toBeNull()->and(xsSet('PORTAL-XSRF-TOKEN'))->toBeNull();
    // ... and a write with the portal's own token from the main origin is refused the same way.
    xs(XS_MAIN, 'POST', '/api/v1/portal/_xs_write', [], ['X-XSRF-TOKEN' => xsToken('PORTAL-XSRF-TOKEN')], ['catalyst_portal_session', 'PORTAL-XSRF-TOKEN'])->assertStatus(403);
    // positive control: the same cookie from the portal's own Origin is signed in
    xs(XS_PORTAL, 'GET', '/api/v1/portal/me', only: ['catalyst_portal_session'])->assertOk();
    // an origin that is neither: refused by the same rule
    xs('https://elsewhere.example.test', 'GET', '/api/v1/portal/me', only: ['catalyst_portal_session'])->assertStatus(403);
    // main's own paths are not touched by the rule: main's session from main's origin still answers
    xs(XS_MAIN, 'GET', '/api/v1/me', only: ['catalyst_main_session'])->assertOk();
});
