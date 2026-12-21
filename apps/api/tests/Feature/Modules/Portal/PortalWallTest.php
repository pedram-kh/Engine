<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Middleware\UseAdminSessionCookie;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouterRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalWorld;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.1 S7 — THE WALL. Two directions, over EVERY route the router knows (not a sample).
 *
 *   A. A valid, active client session, presented four ways (under the portal cookie, under the main cookie, under the admin
 *      cookie, as a bearer token), on every route outside `api/v1/portal`: every route that needs a login answers 401; every
 *      other route is on a pinned public list with its reason. A route in neither group fails the test.
 *   B. A valid agency session, a valid platform-admin session and a valid creator (cookie and bearer), on every route under
 *      `api/v1/portal`: every route that needs a person answers 401; the open ones answer what an anonymous browser gets.
 */

const WALL_MAIN_ORIGIN = 'http://127.0.0.1:5173';
const WALL_ADMIN_ORIGIN = 'http://127.0.0.1:5174';
const WALL_ULID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

/**
 * Routes with no login that are NOT under `api/v1/portal`, each with the reason it is open. Adding a route that has no `auth`
 * middleware means adding it here on purpose; the reverse (a stale entry) fails too.
 *
 * @return array<string, string> "METHOD uri" => reason
 */
function wallPublicRoutes(): array
{
    $mock = 'Mock vendor page for local and CI flows; reads a vendor session id, not a login.';
    $hook = 'Vendor webhook; authenticated by the vendor signature, not a session.';
    $test = 'TestHelpers: registered only in local and testing (TestHelpersServiceProvider), guarded by a token; not sent here because they change process state (clock, queue, flags).';

    return [
        'GET sanctum/csrf-cookie' => 'Sanctum CSRF preflight; starts an anonymous session.',
        'GET api/v1/agencies/{agency}/invitations/preview' => 'Invitation preview by signed token (the invitee has no account yet).',
        'POST api/v1/agencies/{agency}/invitations/create-account' => 'Invitation sign-up by token.',
        'GET api/v1/creators/invitations/preview' => 'Creator invitation preview by token.',
        'POST api/v1/webhooks/kyc' => $hook,
        'POST api/v1/webhooks/esign' => $hook,
        'POST api/v1/webhooks/stripe' => $hook,
        'GET _mock-vendor/kyc/{session}' => $mock,
        'POST _mock-vendor/kyc/{session}/complete' => $mock,
        'GET _mock-vendor/esign/{session}' => $mock,
        'POST _mock-vendor/esign/{session}/complete' => $mock,
        'GET _mock-vendor/stripe/{session}' => $mock,
        'POST _mock-vendor/stripe/{session}/complete' => $mock,
        'POST api/v1/auth/login' => 'Agency and creator sign-in (password).',
        'POST api/v1/auth/token' => 'Creator app token sign-in (password).',
        'POST api/v1/auth/forgot-password' => 'Password reset request.',
        'POST api/v1/auth/reset-password' => 'Password reset by token.',
        'POST api/v1/auth/sign-up' => 'Creator sign-up.',
        'POST api/v1/auth/verify-email' => 'Email verification by token.',
        'POST api/v1/auth/resend-verification' => 'Verification mail resend (neutral answer).',
        'POST api/v1/auth/impersonation/claim' => 'Impersonation claim by one-time token.',
        'POST api/v1/admin/auth/login' => 'Platform admin sign-in.',
        'GET api/v1/ping' => 'Liveness.',
        'GET up' => 'Framework health route.',
        'GET /' => 'The API root page.',
        'GET health' => 'Health probe.',
        'GET storage/{path}' => 'Public disk files (signed or public by design; no session involved).',
    ];
}

/** @return list<array{key: string, method: string, uri: string, auth: bool, test: bool, route: RouterRoute}> */
function wallRoutes(bool $portal): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        $isPortal = $uri === 'api/v1/portal' || str_starts_with($uri, 'api/v1/portal/');
        if ($isPortal !== $portal) {
            continue;
        }
        $mw = array_map(static fn ($m): string => is_string($m) ? $m : 'closure', $route->gatherMiddleware());
        $auth = array_filter($mw, static fn (string $m): bool => str_starts_with($m, 'auth') || str_contains($m, 'Authenticate') || str_contains($m, 'EnsurePortalAccess')) !== [];
        foreach ($route->methods() as $method) {
            if ($method === 'HEAD') {
                continue;
            }
            $out[] = ['key' => $method.' '.$uri, 'method' => $method, 'uri' => $uri, 'auth' => $auth, 'test' => str_starts_with($uri, 'api/v1/_test/'), 'route' => $route];
        }
    }

    return $out;
}

/** The URL with a value that satisfies each parameter's route constraint (a wrong shape would 404 before any login check). */
function wallUrl(string $uri, ?RouterRoute $route = null): string
{
    return '/'.ltrim((string) preg_replace_callback('/\{([^}?]+)(\?)?\}/', static function (array $m) use ($route): string {
        if (($m[2] ?? '') === '?') {
            return '';
        }
        $name = $m[1];
        $where = $route?->wheres[$name] ?? null;
        $candidates = [WALL_ULID, '1', 'x.txt', 'x'];
        if (is_string($where)) {
            foreach (explode('|', trim($where, '()^$')) as $alt) {
                array_unshift($candidates, (string) preg_replace('/[^A-Za-z0-9_-]/', '', $alt));
            }
            foreach ($candidates as $c) {
                if ($c !== '' && preg_match('/^(?:'.$where.')$/', $c) === 1) {
                    return $c;
                }
            }
        }

        return $name === 'path' ? 'x.txt' : WALL_ULID;
    }, $uri), '/');
}

function wallEncrypted(string $cookieName, string $value): string
{
    return Crypt::encryptString(CookieValuePrefix::create($cookieName, Crypt::getKey()).$value);
}

/** Put a session row into the MAIN sessions table for a user, written by the real session store with the guard's own key. */
function wallMainSession(User $user, string $guard = 'web'): string
{
    config(['session.driver' => 'database']);
    app('session')->forgetDrivers();
    $store = app('session')->driver();
    $id = bin2hex(random_bytes(20));
    $store->setId($id);
    $store->start();
    $store->put(app('auth')->guard($guard)->getName(), $user->id);
    $store->put('_token', bin2hex(random_bytes(20)));
    $store->save();
    DB::table('sessions')->where('id', $id)->update(['user_id' => $user->id]);
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app('auth')->forgetGuards();

    return $id;
}

/** @return array{0: PortalClient, 1: string, 2: string} a signed-in client, its session id and the payload of its session row */
function wallClientSession(): array
{
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    Cache::flush();
    PortalFixtures::current()->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Wall Client', 'email' => 'wall@client.example.test'])->assertCreated();
    $c = new PortalClient(PortalFixtures::current());
    $c->signIn(PortalClient::keyOf($w['brand']), 'wall@client.example.test')->assertOk();
    $c->get('me')->assertOk();
    $id = CookieValuePrefix::remove(Crypt::decryptString((string) $c->cookie));
    $payload = (string) DB::table('portal_sessions')->where('id', $id)->value('payload');
    expect($payload)->not->toBe('');
    // Auth state belongs to the test's own actingAs; start the walk with no leftover agency login.
    app('auth')->forgetGuards();

    return [$c, $id, $payload];
}

// ───────────────────────────── classification ─────────────────────────────

it('classifies EVERY route outside the portal: a login on it, or a place on the pinned public list; and no stale entry', function (): void {
    $public = wallPublicRoutes();
    $unclassified = [];
    $seenPublic = [];
    foreach (wallRoutes(false) as $r) {
        if ($r['auth']) {
            continue;
        }
        if ($r['test']) {
            continue;
        }
        if (! isset($public[$r['key']])) {
            $unclassified[] = $r['key'];
        }
        $seenPublic[$r['key']] = true;
    }
    $stale = array_values(array_diff(array_keys($public), array_keys($seenPublic)));

    expect($unclassified)->toBe([], 'open routes nobody classified: '.implode(', ', $unclassified))
        ->and($stale)->toBe([], 'public-list entries with no route: '.implode(', ', $stale))
        ->and(count(wallRoutes(false)))->toBeGreaterThan(300);
});

it('pins the portal route table: every route under api/v1/portal is known, and each one that needs a person carries the person gate', function (): void {
    $expected = [
        'GET api/v1/portal/csrf-cookie' => false,
        'POST api/v1/portal/code/request' => false,
        'POST api/v1/portal/code/verify' => false,
        'GET api/v1/portal/me' => true,
        'POST api/v1/portal/sign-out' => true,
        // PL-4.2: what the agency shared. Every one needs a person.
        'GET api/v1/portal/waves' => true,
        'GET api/v1/portal/waves/{wave}' => true,
        'GET api/v1/portal/waves/{wave}/usps' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/personas' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/matrix' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/concepts' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/creators' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/creators/{creator}/scripts/{script}' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/concepts/{concept}/images/{image}/file' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/concepts/{concept}/images/{image}/thumbnail' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/creators/{creator}/scripts/{script}/images/{image}/file' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/creators/{creator}/scripts/{script}/images/{image}/thumbnail' => true,
        'GET api/v1/portal/waves/{wave}/markets/{market}/creators/{creator}/photo' => true,
        // PL-5.1 S8: comments. One read, six POST writes; every one needs a person.
        'GET api/v1/portal/waves/{wave}/comments' => true,
        'POST api/v1/portal/waves/{wave}/comments' => true,
        'POST api/v1/portal/waves/{wave}/comments/{comment}/replies' => true,
        'POST api/v1/portal/waves/{wave}/comments/{comment}/edit' => true,
        'POST api/v1/portal/waves/{wave}/comments/{comment}/delete' => true,
        'POST api/v1/portal/waves/{wave}/comments/{comment}/resolve' => true,
        'POST api/v1/portal/waves/{wave}/comments/{comment}/reopen' => true,
        // PL-5.1 S6: what the person answers. POST only; every one needs a person.
        'POST api/v1/portal/waves/{wave}/markets/{market}/concepts/{concept}/answer' => true,
        'POST api/v1/portal/waves/{wave}/markets/{market}/creators/{creator}/answer' => true,
        'POST api/v1/portal/waves/{wave}/markets/{market}/creators/{creator}/scripts/{script}/answer' => true,
        'POST api/v1/portal/waves/{wave}/usps/answer' => true,
        'POST api/v1/portal/waves/{wave}/markets/{market}/personas/answer' => true,
        'POST api/v1/portal/waves/{wave}/markets/{market}/matrix/answer' => true,
        // PL-6X.1: the onboarding questionnaire. Every one needs a person; each is closed (the fixed 404) while client_onboarding_enabled is off.
        'GET api/v1/portal/questionnaire' => true,
        'GET api/v1/portal/questionnaire/comments' => true,
        'GET api/v1/portal/questionnaire/files/{file}/download' => true,
        'GET api/v1/portal/questionnaire/uploads/{upload}' => true,
        'POST api/v1/portal/questionnaire/comments/{comment}/delete' => true,
        'POST api/v1/portal/questionnaire/comments/{comment}/edit' => true,
        'POST api/v1/portal/questionnaire/comments/{comment}/reopen' => true,
        'POST api/v1/portal/questionnaire/comments/{comment}/resolve' => true,
        'POST api/v1/portal/questionnaire/files/{file}/remove' => true,
        'POST api/v1/portal/questionnaire/questions/{question}/answer' => true,
        'POST api/v1/portal/questionnaire/questions/{question}/comments' => true,
        'POST api/v1/portal/questionnaire/questions/{question}/files' => true,
        'POST api/v1/portal/questionnaire/questions/{question}/replies-read' => true,
        'POST api/v1/portal/questionnaire/submit' => true,
        'POST api/v1/portal/questionnaire/uploads/{upload}/abort' => true,
        'POST api/v1/portal/questionnaire/uploads/{upload}/complete' => true,
        'POST api/v1/portal/questionnaire/uploads/{upload}/parts' => true,
        // PL-6X.2: Team (and below, as each is built: Files, Home). Every one needs a person; each is the fixed 404 while client_onboarding_enabled is off.
        'GET api/v1/portal/home' => true,
        'GET api/v1/portal/team' => true,
        'POST api/v1/portal/team/invitations' => true,
        'GET api/v1/portal/files' => true,
        'GET api/v1/portal/files/uploads/{upload}' => true,
        'POST api/v1/portal/files/uploads' => true,
        'POST api/v1/portal/files/uploads/{upload}/parts' => true,
        'POST api/v1/portal/files/uploads/{upload}/complete' => true,
        'POST api/v1/portal/files/uploads/{upload}/abort' => true,
        'POST api/v1/portal/files/{file}/remove' => true,
        'GET api/v1/portal/files/{file}/download' => true,
        // PL-8 Stage 1 Part 1: the ads the agency sent. Every one needs a person; each is the fixed 404 while client_ad_review_enabled is off.
        'GET api/v1/portal/ads/batches' => true,
        'GET api/v1/portal/ads/batches/{batch}' => true,
        'GET api/v1/portal/ads/batches/{batch}/creators/{creator}' => true,
        'GET api/v1/portal/ads/items/{item}' => true,
        'GET api/v1/portal/ads/items/{item}/comments' => true,
        'POST api/v1/portal/ads/items/{item}/play' => true,
        'POST api/v1/portal/ads/items/{item}/replies-read' => true,
        'POST api/v1/portal/ads/items/{item}/comments' => true,
        'POST api/v1/portal/ads/items/{item}/decision' => true,
        'POST api/v1/portal/client-comments/{comment}/replies' => true,
        'POST api/v1/portal/client-comments/{comment}/edit' => true,
        'POST api/v1/portal/client-comments/{comment}/delete' => true,
        // PL-8 Stage 1 Part 2: Submit, the download of an approved item, the brand's ad library. Each needs a person; the fixed 404 while off.
        'POST api/v1/portal/ads/batches/{batch}/submit' => true,
        'POST api/v1/portal/ads/items/{item}/download' => true,
        'GET api/v1/portal/ads/library' => true,
        'POST api/v1/portal/ads/library/{item}/play' => true,
        'POST api/v1/portal/ads/library/{item}/download' => true,
    ];
    $actual = [];
    foreach (wallRoutes(true) as $r) {
        $actual[$r['key']] = $r['auth'];
    }
    ksort($expected);
    ksort($actual);
    expect($actual)->toBe($expected);
});

it('no route outside the portal names the portal guard or the portal gate, and no route uses Sanctum token auth', function (): void {
    $checked = 0;
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $checked++;
        $uri = $route->uri();
        $mw = implode('|', array_map(static fn ($m): string => is_string($m) ? $m : 'closure', $route->gatherMiddleware()));
        $isPortal = $uri === 'api/v1/portal' || str_starts_with($uri, 'api/v1/portal/');
        if (! $isPortal) {
            expect($mw)->not->toContain('web_portal');
            expect($mw)->not->toContain('EnsurePortalAccess');
            expect($mw)->not->toContain('portal.access');
        }
        expect($mw)->not->toContain('auth:sanctum');
    }
    expect($checked)->toBeGreaterThan(300); // a loop over nothing would pass every check above
    expect(config('sanctum.guard'))->toBe(['web', 'web_admin']); // unchanged by PL-4: the portal guard is not in it
});

// ───────────────────────────── A: a client session on every other route ─────────────────────────────

it('A: a valid client session, shown four ways, gets 401 on every route outside the portal that needs a login, and the same answer as nobody on every open route', function (): void {
    [$client, $id, $payload] = wallClientSession();
    // The strongest form of (b) and (c): the very same payload also exists in the MAIN sessions table under the same id.
    DB::table('sessions')->insert(['id' => $id, 'user_id' => null, 'payload' => $payload, 'last_activity' => time()]);
    config(['session.driver' => 'database']);

    $ways = [
        'portal cookie' => fn ($t) => $t->withHeaders(['Origin' => WALL_MAIN_ORIGIN])->withUnencryptedCookie('catalyst_portal_session', (string) $client->cookie),
        'main cookie' => fn ($t) => $t->withHeaders(['Origin' => WALL_MAIN_ORIGIN])->withUnencryptedCookie(config('session.cookie'), wallEncrypted((string) config('session.cookie'), $id)),
        'admin cookie' => fn ($t) => $t->withHeaders(['Origin' => WALL_ADMIN_ORIGIN])->withUnencryptedCookie(UseAdminSessionCookie::COOKIE, wallEncrypted(UseAdminSessionCookie::COOKIE, $id)),
        'bearer' => fn ($t) => $t->withHeaders(['Origin' => WALL_MAIN_ORIGIN, 'Authorization' => 'Bearer '.$id]),
    ];

    $public = wallPublicRoutes();
    $failures = [];
    $sent = 0;
    foreach (wallRoutes(false) as $r) {
        if ($r['test']) {
            continue;
        }
        $anonymous = null;
        $gate = str_starts_with($r['uri'], 'horizon/');
        if ($gate) {
            // Horizon's own gate answers 403 to everyone it does not allow, anonymous included (not a 401). The client session
            // must get exactly that, and it must be a refusal.
            $anonymous = PortalFixtures::current()->withHeaders(['Origin' => WALL_MAIN_ORIGIN])->call($r['method'], wallUrl($r['uri'], $r['route']), [], [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
            expect($anonymous)->toBeIn([401, 403, 404], $r['key']);
        } elseif (! $r['auth']) {
            expect($public)->toHaveKey($r['key']);
            $anonymous = PortalFixtures::current()->withHeaders(['Origin' => WALL_MAIN_ORIGIN])->call($r['method'], wallUrl($r['uri'], $r['route']), [], [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
        }
        foreach ($ways as $label => $present) {
            $status = $present(PortalFixtures::current())->call($r['method'], wallUrl($r['uri'], $r['route']), [], [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
            $sent++;
            $want = $gate ? $anonymous : ($r['auth'] ? 401 : $anonymous);
            if ($status !== $want) {
                $failures[] = "{$r['key']} via {$label}: got {$status}, wanted {$want}";
            }
            app('auth')->forgetGuards();
        }
    }

    expect($failures)->toBe([], implode("\n", array_slice($failures, 0, 15)))->and($sent)->toBeGreaterThan(1200);
});

it('A (control): the walk is sensitive: if a route outside the portal DID accept the portal guard, the client session shown under the main cookie WOULD get in', function (): void {
    [$client, $id, $payload] = wallClientSession();
    DB::table('sessions')->insert(['id' => $id, 'user_id' => null, 'payload' => $payload, 'last_activity' => time()]);
    config(['session.driver' => 'database']);
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    Route::middleware(['api', 'auth:web_portal'])->get('/api/v1/_wall_control', static fn () => response()->json(['ok' => true]));

    $mainCookie = (string) config('session.cookie');
    PortalFixtures::current()->withHeaders(['Origin' => WALL_MAIN_ORIGIN])->withUnencryptedCookie($mainCookie, wallEncrypted($mainCookie, $id))
        ->get('/api/v1/_wall_control', ['Accept' => 'application/json'])->assertOk();
});

it('A (control): the same client session IS accepted on the portal itself, so the walk above is not refusing everything', function (): void {
    [$client] = wallClientSession();
    $client->get('me')->assertOk();
});

// ───────────────────────────── B: agency, admin and creator sessions on every portal route ─────────────────────────────

it('B: agency, platform-admin and creator sessions get 401 on every portal route that needs a person, and the anonymous answer on the open ones', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    config(['session.driver' => 'database', 'portal.url' => PortalClient::ORIGIN, 'portal.code.min_response_ms' => 0]);
    $agencyUser = $w['admin'];
    $platformAdmin = User::factory()->platformAdmin()->createOne();
    $creator = User::factory()->creator()->createOne();
    $agencyId = wallMainSession($agencyUser);
    $adminId = wallMainSession($platformAdmin, 'web_admin');
    $creatorId = wallMainSession($creator);
    $token = $creator->createToken('creator-app:ios', ['*'])->plainTextToken;
    $mainCookie = (string) config('session.cookie');

    // Controls: the three crafted sessions ARE valid on their own side.
    PortalFixtures::current()->withHeaders(['Origin' => WALL_MAIN_ORIGIN])->withUnencryptedCookie($mainCookie, wallEncrypted($mainCookie, $agencyId))->get('/api/v1/me', ['Accept' => 'application/json'])->assertOk();
    app('auth')->forgetGuards();
    PortalFixtures::current()->withHeaders(['Origin' => WALL_MAIN_ORIGIN])->withUnencryptedCookie($mainCookie, wallEncrypted($mainCookie, $creatorId))->get('/api/v1/me', ['Accept' => 'application/json'])->assertOk();
    app('auth')->forgetGuards();

    $ways = [
        'agency, main cookie' => fn ($t) => $t->withHeaders(['Origin' => PortalClient::ORIGIN])->withUnencryptedCookie($mainCookie, wallEncrypted($mainCookie, $agencyId)),
        'agency id under the portal cookie' => fn ($t) => $t->withHeaders(['Origin' => PortalClient::ORIGIN])->withUnencryptedCookie('catalyst_portal_session', wallEncrypted('catalyst_portal_session', $agencyId)),
        'admin, admin cookie' => fn ($t) => $t->withHeaders(['Origin' => PortalClient::ORIGIN])->withUnencryptedCookie(UseAdminSessionCookie::COOKIE, wallEncrypted(UseAdminSessionCookie::COOKIE, $adminId)),
        'creator, main cookie' => fn ($t) => $t->withHeaders(['Origin' => PortalClient::ORIGIN])->withUnencryptedCookie($mainCookie, wallEncrypted($mainCookie, $creatorId)),
        'creator id under the portal cookie' => fn ($t) => $t->withHeaders(['Origin' => PortalClient::ORIGIN])->withUnencryptedCookie('catalyst_portal_session', wallEncrypted('catalyst_portal_session', $creatorId)),
        'creator, bearer token' => fn ($t) => $t->withHeaders(['Origin' => PortalClient::ORIGIN, 'Authorization' => 'Bearer '.$token]),
        'acting as an agency user (web guard)' => fn ($t) => $t->withHeaders(['Origin' => PortalClient::ORIGIN])->actingAs($agencyUser, 'web'),
        'acting as a platform admin (web_admin guard)' => fn ($t) => $t->withHeaders(['Origin' => PortalClient::ORIGIN])->actingAs($platformAdmin, 'web_admin'),
    ];

    $failures = [];
    $sent = 0;
    foreach (wallRoutes(true) as $r) {
        $body = $r['method'] === 'POST' && str_contains($r['uri'], 'code/') ? ['key' => 'zzzzzzzzzzzzzzzz', 'email' => 'nobody@client.example.test', 'code' => '000000'] : [];
        $anonymous = null;
        if (! $r['auth']) {
            app('auth')->forgetGuards();
            $anonymous = PortalFixtures::current()->withHeaders(['Origin' => PortalClient::ORIGIN])->call($r['method'], wallUrl($r['uri'], $r['route']), $body, [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
        }
        foreach ($ways as $label => $present) {
            Cache::flush();
            app('auth')->forgetGuards();
            $status = $present(PortalFixtures::current())->call($r['method'], wallUrl($r['uri'], $r['route']), $body, [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
            $sent++;
            $want = $r['auth'] ? 401 : $anonymous;
            if ($status !== $want) {
                $failures[] = "{$r['key']} via {$label}: got {$status}, wanted {$want}";
            }
        }
    }

    expect($failures)->toBe([], implode("\n", array_slice($failures, 0, 15)))->and($sent)->toBe(count(wallRoutes(true)) * count($ways));
});

it('B: a client session of one brand cannot reach another brand or another agency: no route names an agency, brand or person, and every id resolves through the signed-in person\'s brand with ONE 404 for unshared, foreign and missing', function (): void {
    // The only parameters a portal route may take are things the agency shared. Never a way to name an agency, a brand or a person.
    // PL-8 Stage 1 Part 1 adds `batch` and `item` (resolved through ClientAdWall: the person's own brand, the batch with the client).
    $allowed = ['wave', 'market', 'creator', 'script', 'concept', 'image', 'comment', 'question', 'upload', 'file', 'batch', 'item'];
    foreach (wallRoutes(true) as $r) {
        preg_match_all('/\{([^}?]+)\??\}/', $r['uri'], $names);
        expect(array_diff($names[1], $allowed))->toBe([], $r['key']);
    }

    // The person it reads is the one in the session, whatever is in the request.
    $w = PortalWorld::build();
    $res = $w['anna']->get('me?brand=99&agency=99&person=99&client_person=99')->assertOk();
    expect($res->json('data.attributes.email'))->toBe(Pl42WalkSeeder::ANNA);
    $ours = $w['anna']->get('waves')->json('data');
    expect(array_column($ours, 'name'))->toBe(['Scripts Wave 1']);

    // Every route that takes an id: another brand's wave, another agency's wave and a missing one all answer the same bytes.
    $snacks = Wave::query()->withoutGlobalScopes()->where('name', 'Snacks Wave')->firstOrFail()->ulid;
    $other = Wave::query()->withoutGlobalScopes()->where('name', 'Other Agency Wave')->firstOrFail()->ulid;
    $answers = [];
    foreach (wallRoutes(true) as $r) {
        if (! str_contains($r['uri'], '{wave}')) {
            continue;
        }
        foreach ([$snacks, $other, WALL_ULID, 'junk'] as $wave) {
            $url = str_replace(['{wave}', '{market}', '{creator}', '{script}', '{concept}', '{image}', '{comment}'], [$wave, WALL_ULID, WALL_ULID, WALL_ULID, WALL_ULID, WALL_ULID, WALL_ULID], substr($r['uri'], strlen('api/v1/portal/')));
            // PL-5.1 S6: the writes walk the same way: a valid body to a wave that is not the person's own is the same bytes.
            $resp = $r['method'] === 'POST'
                ? $w['anna']->post($url, ['status' => 'approved', 'copy' => 1, 'version' => 1, 'body' => 'x', 'kind' => 'concept', 'request_id' => (string) Str::uuid()])
                : $w['anna']->get($url);
            $answers[] = [$r['key'].' '.$wave, $resp->getStatusCode(), $resp->getContent()];
        }
    }
    expect(count($answers))->toBeGreaterThan(40);
    foreach ($answers as [$label, $status, $body]) {
        expect([$status, $body])->toBe([404, '{"errors":[{"status":"404","code":"not_found","title":"Not found."}]}'], $label);
    }
});
