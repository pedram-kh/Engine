<?php

declare(strict_types=1);

/*
 * PL-4 (the client portal). Names only here; the values live in the environment. The portal is its own app on its own host
 * (PL-4.1 ruling 1): nothing below is a hostname written in code.
 *
 *   FRONTEND_PORTAL_URL             the portal's public base address (links in mail, the "Copy link" address)
 *   PORTAL_MAIL_FROM_ADDRESS        sender of portal mail (falls back to MAIL_FROM_ADDRESS)
 *   PORTAL_MAIL_FROM_NAME           sender name (falls back to MAIL_FROM_NAME)
 *   PORTAL_MAIL_REPLY_TO_ADDRESS    optional reply-to
 *   PORTAL_MAIL_CATCHER_HOST/PORT   the local mail catcher every non-production environment uses (default: this machine, 1025)
 *   PORTAL_SESSION_COOKIE           the portal session cookie name
 *   (browser side) the portal host in SANCTUM_STATEFUL_DOMAINS and in the CORS origins
 */
return [
    'url' => env('FRONTEND_PORTAL_URL'),

    'session' => [
        'cookie' => env('PORTAL_SESSION_COOKIE', 'catalyst_portal_session'),
    ],

    'mail' => [
        'from_address' => env('PORTAL_MAIL_FROM_ADDRESS'),
        'from_name' => env('PORTAL_MAIL_FROM_NAME'),
        'reply_to' => env('PORTAL_MAIL_REPLY_TO_ADDRESS'),
        'catcher_host' => env('PORTAL_MAIL_CATCHER_HOST', '127.0.0.1'),
        'catcher_port' => (int) env('PORTAL_MAIL_CATCHER_PORT', 1025),
    ],

    // One-time codes (PL-4.1 ruling 3). The HMAC key is optional: when it is empty a key is derived from APP_KEY.
    'code' => [
        'hmac_key' => env('PORTAL_CODE_HMAC_KEY'),
        'length' => 6,
        'ttl_minutes' => 10,
        'max_wrong_attempts' => 5,
        // Every code answer takes at least this long, known address or not (timing, as far as practical). Tests set 0.
        'min_response_ms' => (int) env('PORTAL_CODE_MIN_RESPONSE_MS', 300),
        'limits' => [
            'request_per_email' => ['max' => 3, 'minutes' => 10],
            'request_per_email_day' => ['max' => 10, 'minutes' => 1440],
            'request_per_ip' => ['max' => 30, 'minutes' => 60],
            'request_per_portal' => ['max' => 300, 'minutes' => 60],
            'verify_per_email' => ['max' => 10, 'minutes' => 10],
            'verify_per_ip' => ['max' => 60, 'minutes' => 60],
            // Wrong guesses on ONE person, over an hour, before the person is locked.
            'person_failures' => ['max' => 10, 'minutes' => 60],
            'lock_minutes' => 60,
        ],
    ],

    // How long a signed-in browser is remembered (ruling 4): fixed from sign-in, checked on every request.
    'device_days' => 30,
];
