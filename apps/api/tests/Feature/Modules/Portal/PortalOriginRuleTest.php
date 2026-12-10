<?php

declare(strict_types=1);

use App\Modules\Portal\Http\Middleware\UsePortalSession;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-8 R.5.1 (Pedram, 2026-12-10): a request to a portal path with an Origin other than the portal's own address is refused (403
 * `portal.origin_refused`), even with a valid portal cookie, before any cookie is read. Accepted: no Origin, the portal's own address
 * (`portal.url`), and the API's own address as the request reached it (same-address local and CI setups). Each refusal has its
 * positive control beside it. The main-origin case with a real cookie jar is in PortalCrossSiteCookiesTest (ruling 2d).
 */

/**
 * A GET to a portal path with exactly this Origin (or none).
 *
 * @return TestResponse<Response>
 */
function originGet(string $path, ?string $origin): TestResponse
{
    $server = ['HTTP_ACCEPT' => 'application/json'] + ($origin === null ? [] : ['HTTP_ORIGIN' => $origin]);

    return PortalFixtures::current()->call('GET', '/api/v1/portal/'.$path, [], [], [], $server);
}

it('the portal\'s own address is accepted: a person signs in and reads (the PortalClient sends exactly that Origin)', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $c = new PortalClient(PortalFixtures::current());
    PortalFixtures::person($w['brand'], 'Origin Person', 'origin@client.example.test', 'active');
    $c->signIn((string) app(BrandPortalAddress::class)->ensure($w['brand'])->public_key, 'origin@client.example.test')->assertOk();
    $c->get('me')->assertOk();
});

it('another address is refused on a public portal path (the token address): 403, no portal cookie; the portal\'s own address gets the token', function (string $origin): void {
    config(['portal.url' => PortalClient::ORIGIN]);
    $r = originGet('csrf-cookie', $origin)->assertStatus(403)->assertJsonPath('errors.0.code', UsePortalSession::ORIGIN_REFUSED);
    $names = array_map(static fn ($c) => $c->getName(), $r->baseResponse->headers->getCookies());
    expect(in_array('PORTAL-XSRF-TOKEN', $names, true))->toBeFalse()->and(in_array('catalyst_portal_session', $names, true))->toBeFalse();

    $ok = originGet('csrf-cookie', PortalClient::ORIGIN)->assertNoContent();   // control
    $okNames = array_map(static fn ($c) => $c->getName(), $ok->baseResponse->headers->getCookies());
    expect(in_array('PORTAL-XSRF-TOKEN', $okNames, true))->toBeTrue();
})->with([
    'the main app' => ['https://app.example.test'],
    'the admin app' => ['https://admin.example.test'],
    'another site' => ['https://evil.example.test'],
    'the portal host over plain http (another scheme)' => ['http://portal.example.test'],
    'the portal host on another port' => ['https://portal.example.test:8443'],
    'a sub-domain of the portal' => ['https://x.portal.example.test'],
    'the literal null origin' => ['null'],
    'not an address' => ['portal.example.test'],
]);

it('a request with NO Origin is not refused by the rule (positive): the token address answers 204', function (): void {
    config(['portal.url' => PortalClient::ORIGIN]);
    originGet('csrf-cookie', null)->assertNoContent();
    // ... and a protected path with no Origin is not stateful (no session): 401, as before R.5.1 (not the 403 of the rule)
    originGet('me', null)->assertStatus(401);
});

it('the portal\'s own address written another way is the same address: upper-case host, the default port', function (string $origin): void {
    config(['portal.url' => PortalClient::ORIGIN]);
    originGet('csrf-cookie', $origin)->assertNoContent();
})->with([
    'upper case' => ['https://PORTAL.example.test'],
    'the default https port' => ['https://portal.example.test:443'],
]);

it('same-address setups (local, CI): the portal served from the API\'s own address is accepted and signs in', function (): void {
    // A test request reaches the API at the app's own address (`app.url`); the portal's address is the same.
    $p = (array) parse_url((string) config('app.url'));
    $own = ($p['scheme'] ?? 'http').'://'.($p['host'] ?? 'localhost').(isset($p['port']) ? ':'.$p['port'] : '');
    config(['portal.url' => $own]);
    originGet('csrf-cookie', $own)->assertNoContent();
    // ... and the API's own address is accepted even when portal.url names another host (a portal proxied through the API's host)
    config(['portal.url' => 'https://portal.example.test']);
    originGet('csrf-cookie', $own)->assertNoContent();
    // control: with that same configuration, a third address is refused
    originGet('csrf-cookie', 'http://third.example.test:5173')->assertStatus(403);
});

it('the rule is the unit: originAllowed() for each case (no request is made)', function (): void {
    $cfg = app('config');
    $cfg->set('portal.url', 'https://portal.example.test');
    $req = static fn (?string $origin): Request => tap(Request::create('https://api.example.test/api/v1/portal/me'), static function (Request $r) use ($origin): void {
        if ($origin !== null) {
            $r->headers->set('Origin', $origin);
        }
    });
    expect(UsePortalSession::originAllowed($req(null), $cfg))->toBeTrue()
        ->and(UsePortalSession::originAllowed($req(''), $cfg))->toBeTrue()
        ->and(UsePortalSession::originAllowed($req('https://portal.example.test'), $cfg))->toBeTrue()
        ->and(UsePortalSession::originAllowed($req('https://api.example.test'), $cfg))->toBeTrue()
        ->and(UsePortalSession::originAllowed($req('https://app.example.test'), $cfg))->toBeFalse()
        ->and(UsePortalSession::originAllowed($req('https://portal.example.test.evil.test'), $cfg))->toBeFalse();
    // with no portal address configured, only the API's own address (and no Origin) remains
    $cfg->set('portal.url', null);
    expect(UsePortalSession::originAllowed($req('https://portal.example.test'), $cfg))->toBeFalse()
        ->and(UsePortalSession::originAllowed($req('https://api.example.test'), $cfg))->toBeTrue();
});

it('main and admin paths are not touched by the rule: a main path with another Origin is not refused 403', function (): void {
    $r = $this->call('GET', '/api/v1/me', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'https://evil.example.test']);
    expect($r->status())->toBe(401);
});
