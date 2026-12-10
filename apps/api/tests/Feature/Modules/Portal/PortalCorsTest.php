<?php

declare(strict_types=1);

use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class);

/*
 * PL-8 Part P (plan §2.3). The portal on its own host calls the API's address with cookies: CORS must allow exactly the portal's
 * origin (from FRONTEND_PORTAL_URL) with credentials, and expose the one header the portal reads. The config file itself is read
 * here (not a value set by the test), so dropping the portal entry from config/cors.php turns this red.
 */

/** config/cors.php as it would load with FRONTEND_PORTAL_URL = $url. @return array<string, mixed> */
function corsWith(?string $url): array
{
    $old = $_SERVER['FRONTEND_PORTAL_URL'] ?? null;
    unset($_SERVER['FRONTEND_PORTAL_URL'], $_ENV['FRONTEND_PORTAL_URL']);
    if ($url !== null) {
        $_SERVER['FRONTEND_PORTAL_URL'] = $_ENV['FRONTEND_PORTAL_URL'] = $url;
    }
    try {
        return require config_path('cors.php');
    } finally {
        unset($_SERVER['FRONTEND_PORTAL_URL'], $_ENV['FRONTEND_PORTAL_URL']);
        if ($old !== null) {
            $_SERVER['FRONTEND_PORTAL_URL'] = $old;
        }
    }
}

it('the portal origin (scheme, host, port; no path) is allowed when FRONTEND_PORTAL_URL is set', function (): void {
    expect(corsWith('https://portal.example.test/some/path')['allowed_origins'])->toContain('https://portal.example.test')
        ->and(corsWith('http://portal.localhost:5175')['allowed_origins'])->toContain('http://portal.localhost:5175');
});

it('unset, or not a plain http(s) address, adds nothing', function (): void {
    $base = corsWith(null)['allowed_origins'];
    expect(corsWith('')['allowed_origins'])->toBe($base);
    foreach (['portal.example.test', 'ftp://portal.example.test', 'https://*.example.test', 'https://u:p@portal.example.test', '*'] as $bad) {
        expect(corsWith($bad)['allowed_origins'])->toBe($base);
    }
});

it('a cross-site preflight from the portal origin is answered with that origin and credentials; another origin is not', function (): void {
    // R.5.1 (2026-12-10): FRONTEND_PORTAL_URL feeds both CORS and `portal.url`; the Origin rule reads the second, so it is set too.
    config(['cors' => corsWith('https://portal.example.test'), 'portal.url' => 'https://portal.example.test']);
    $preflight = static fn (string $origin) => PortalFixtures::current()->call('OPTIONS', '/api/v1/portal/code/request', [], [], [], [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-xsrf-token',
    ]);

    $ok = $preflight('https://portal.example.test');
    expect($ok->headers->get('Access-Control-Allow-Origin'))->toBe('https://portal.example.test')
        ->and($ok->headers->get('Access-Control-Allow-Credentials'))->toBe('true');
    $other = $preflight('https://elsewhere.example.test');
    expect($other->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});

it('a portal response exposes X-Portal-Features to the portal page across sites', function (): void {
    expect(corsWith(null)['exposed_headers'])->toContain('X-Portal-Features');
});

it('PL-8 R.5.2: a portal response exposes X-Portal-Ads too', function (): void {
    expect(corsWith(null)['exposed_headers'])->toContain('X-Portal-Ads');
});
