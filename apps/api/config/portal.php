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
 *   PORTAL_SESSION_COOKIE           the portal session cookie name
 *   PORTAL_COOKIE_DOMAIN            PL-8 Part P: the domain of the portal's cookies (unset = host-only)
 *   (browser side) FRONTEND_PORTAL_URL's origin is added to the CORS origins (config/cors.php) and, on portal paths only, to
 *   Sanctum's stateful list (UsePortalSession); it need not be in SANCTUM_STATEFUL_DOMAINS
 *
 * PL-6X.2 (every value below can be overridden by one variable; the default is the number Pedram ruled on 2026-12-06):
 *   PORTAL_TEAM_MAX_PEOPLE                25 invited or active client people per brand, for invitations sent by a client person
 *   PORTAL_TEAM_INVITES_PER_PERSON_DAY    10 invitations a client person may send in 24 hours
 *   PORTAL_TEAM_INVITES_PER_BRAND_DAY     20 client-sent invitations per brand in 24 hours
 *   PORTAL_TEAM_INVITES_PER_AGENCY_DAY    100 client-sent invitations per agency in 24 hours
 *   PORTAL_TEAM_INVITES_PER_ADDRESS_DAY   3 client-sent invitations to one address, across all brands, in 24 hours
 *   PORTAL_FILES_MAX_PER_BRAND            200 live client files per brand
 *   PORTAL_FILES_MAX_BYTES_PER_BRAND      20 GB of live client files per brand
 *   PORTAL_FILES_MAX_OPEN_UPLOADS         3 open uploads per client person
 *   PORTAL_REQUESTS_MAX_OPEN              10 open file requests per brand
 *   PORTAL_REQUESTS_MAX_PER_DAY           10 new file requests per brand in 24 hours
 */
return [
    'url' => env('FRONTEND_PORTAL_URL'),

    'session' => [
        'cookie' => env('PORTAL_SESSION_COOKIE', 'catalyst_portal_session'),
    ],

    /*
     * PL-8 Part P (2026-12-09). The domain of the portal's two cookies (its session and its own anti-forgery cookie), e.g.
     * `.engine-c.com` on staging, so the portal page can read the anti-forgery cookie the API host sets. Unset or empty: host-only,
     * exactly as before PL-8. A separate setting from SESSION_DOMAIN (main and admin): either side can stay host-only. When it is a
     * domain the two cookies are always `Secure`.
     */
    'cookie_domain' => (string) env('PORTAL_COOKIE_DOMAIN', '') === '' ? null : (string) env('PORTAL_COOKIE_DOMAIN'),

    // PL-8 Part P: the portal's own anti-forgery cookie name. A portal response never writes `XSRF-TOKEN` (main's and admin's name).
    'xsrf_cookie' => 'PORTAL-XSRF-TOKEN',

    'mail' => [
        'from_address' => env('PORTAL_MAIL_FROM_ADDRESS'),
        'from_name' => env('PORTAL_MAIL_FROM_NAME'),
        'reply_to' => env('PORTAL_MAIL_REPLY_TO_ADDRESS'),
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
            // Counted only for requests that match a listed person; when reached the answer is the normal one and no mail is sent.
            'request_per_portal' => ['max' => 300, 'minutes' => 60],
            'verify_per_email' => ['max' => 10, 'minutes' => 10],
            'verify_per_ip' => ['max' => 60, 'minutes' => 60],
        ],
    ],

    // How long a signed-in browser is remembered (ruling 4): fixed from sign-in, checked on every request.
    'device_days' => 30,

    // PL-6X.2 (rulings 2 and 3 of 2026-12-06): Team, Files and file requests of the brand's people.
    'team' => [
        'max_people' => (int) env('PORTAL_TEAM_MAX_PEOPLE', 25),
        'invites_per_person_day' => (int) env('PORTAL_TEAM_INVITES_PER_PERSON_DAY', 10),
        'invites_per_brand_day' => (int) env('PORTAL_TEAM_INVITES_PER_BRAND_DAY', 20),
        'invites_per_agency_day' => (int) env('PORTAL_TEAM_INVITES_PER_AGENCY_DAY', 100),
        'invites_per_address_day' => (int) env('PORTAL_TEAM_INVITES_PER_ADDRESS_DAY', 3),
    ],
    'files' => [
        'max_per_brand' => (int) env('PORTAL_FILES_MAX_PER_BRAND', 200),
        'max_bytes_per_brand' => (int) env('PORTAL_FILES_MAX_BYTES_PER_BRAND', 21_474_836_480),
        'max_open_uploads' => (int) env('PORTAL_FILES_MAX_OPEN_UPLOADS', 3),
    ],
    'requests' => [
        'max_open' => (int) env('PORTAL_REQUESTS_MAX_OPEN', 10),
        'max_per_day' => (int) env('PORTAL_REQUESTS_MAX_PER_DAY', 10),
    ],
];
