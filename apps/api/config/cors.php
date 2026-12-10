<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) configuration
    |--------------------------------------------------------------------------
    |
    | Per docs/05-SECURITY-COMPLIANCE.md §9.2, CORS is allowed only for the
    | first-party SPA origins. Wildcards are forbidden in production. Cookie
    | credentials must flow cross-origin between API and SPAs, so
    | `supports_credentials` is true.
    |
    | Allowed origins are read from FRONTEND_MAIN_URL and FRONTEND_ADMIN_URL.
    | Any extra origins for local dev tooling can go in FRONTEND_EXTRA_ORIGINS
    | as a comma-separated list.
    |
    | When APP_ENV=local we additionally allow http://localhost:5173 as a
    | convenience mirror of the canonical http://127.0.0.1:5173 main-SPA
    | origin. This is gated to local env so production never widens to
    | localhost — see Sanctum stateful-domains note for the matching
    | constraint and why admin (5174) is intentionally not mirrored.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // PL-8 Part P (2026-12-09): the portal's origin (scheme, host and port of FRONTEND_PORTAL_URL, nothing else) when that is set,
    // so the portal on its own host can call the API's address with its cookies. Anything that is not an http(s) address with a
    // host adds nothing (the API does not refuse to start over it; the portal then simply cannot call across sites).
    'allowed_origins' => array_values(array_filter(array_unique(array_merge(
        [
            (string) env('FRONTEND_MAIN_URL', 'http://127.0.0.1:5173'),
            (string) env('FRONTEND_ADMIN_URL', 'http://127.0.0.1:5174'),
            (static function (string $url): string {
                $parts = parse_url(trim($url));
                if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ($parts['host'] ?? '') === ''
                    || isset($parts['user']) || isset($parts['pass']) || str_contains($url, '*')) {
                    return '';
                }

                return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
            })((string) env('FRONTEND_PORTAL_URL', '')),
        ],
        array_map('trim', explode(',', (string) env('FRONTEND_EXTRA_ORIGINS', ''))),
        env('APP_ENV') === 'local' ? ['http://localhost:5173'] : [],
    )), static fn (string $value): bool => $value !== '')),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [
        'X-RateLimit-Limit',
        'X-RateLimit-Remaining',
        'X-RateLimit-Reset',
        'Retry-After',
        // PL-8 Part P: the portal learns whether its onboarding features are on from this header (PL-6X.2); across sites the
        // browser hides any response header not listed here.
        'X-Portal-Features',
        // PL-8 R.5.2: the client's ad review has its own header, so an older portal build (exact 'onboarding') keeps onboarding.
        'X-Portal-Ads',
    ],

    'max_age' => 0,

    'supports_credentials' => true,

];
