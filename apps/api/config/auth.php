<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        // Main SPA guard. Issues a session cookie named per
        // config('session.cookie') — see SetTenancyContext middleware
        // and docs/runbooks/local-dev.md for cookie isolation in local dev.
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        // Admin SPA guard. Same Sanctum-cookie pattern as 'web' but isolated
        // by a distinct cookie name in local dev (set by the
        // UseAdminSessionCookie middleware before StartSession), and by a
        // separate subdomain in staging/production. Per
        // docs/00-MASTER-ARCHITECTURE.md §7 and docs/05-SECURITY-COMPLIANCE.md §4.
        'web_admin' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        // Client portal guard (PL-4.1). Its own provider (the `client_people` table, never `users`) and its own cookie and
        // session table, swapped in by UsePortalSession on `api/v1/portal/*` only. No password: the way in is an email and a
        // one-time code. An agency or creator session is never read by this guard, and the reverse.
        'web_portal' => [
            'driver' => 'session',
            'provider' => 'client_people',
        ],

        // Creator-app bearer guard (AH-099). Bearer-token ONLY — it never
        // reads a session, so no session guard (`web_admin` in particular)
        // can authenticate through it. Mounted AFTER `web` as
        // `auth:web,creator_app` on the creator-reachable routes; see
        // App\Modules\Identity\Guards\CreatorTokenGuard for why this is a
        // dedicated guard rather than `auth:sanctum`. The driver is
        // registered by IdentityServiceProvider.
        'creator_app' => [
            'driver' => 'creator_token',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // Registered by PortalServiceProvider as an Eloquent provider over `person_model`. It is deliberately NOT a `model` key:
        // static analysis (Larastan) takes every provider's `model` as a possible `$request->user()`, which would turn every
        // agency controller's user into "User or ClientPerson". A client person is only ever read through the `web_portal` guard.
        'client_people' => [
            'driver' => 'portal_people',
            'person_model' => ClientPerson::class,
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the amount of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | Mandatory MFA enforcement on the admin guard
    |--------------------------------------------------------------------------
    |
    | When true, every route mounted behind the EnsureMfaForAdmins
    | middleware (i.e. all admin routes other than the 2FA enrollment
    | endpoints themselves) refuses to serve admins who have not yet
    | confirmed 2FA. The default is `true` and SHOULD remain so in
    | every staging / production environment — chunk 5 priority #11.
    |
    | The flag MAY be flipped to false in the local environment via
    | the env var below to unblock UI development against a fresh
    | unenrolled admin account. EnsureMfaForAdmins refuses to honour
    | the override outside `local`, so a misconfigured staging env
    | cannot silently disable MFA.
    |
    */

    'admin_mfa_enforced' => (bool) env('ADMIN_MFA_ENFORCED', true),

];
