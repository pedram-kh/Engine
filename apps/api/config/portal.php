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
];
