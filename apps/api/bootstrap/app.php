<?php

declare(strict_types=1);

use App\Console\Commands\PrunePushDeliveries;
use App\Console\Commands\ScanOverdueAssignments;
use App\Console\Commands\SendIncompleteCreatorNudges;
use App\Console\Commands\SendMessageDigests;
use App\Core\Errors\ForbiddenExceptionRenderer;
use App\Core\Errors\ValidationExceptionRenderer;
use App\Core\Tenancy\EnsureTenancyContext;
use App\Core\Tenancy\SetTenancyContext;
use App\Core\Tenancy\SetTenancyFromAgencyRoute;
use App\Modules\Ai\Console\PruneAiTexts;
use App\Modules\Ai\Console\SweepAiRuns;
use App\Modules\Audit\Http\Middleware\RequireActionReason;
use App\Modules\Editing\Console\SweepEditingUploads;
use App\Modules\Identity\Http\Middleware\EnforceImpersonation;
use App\Modules\Identity\Http\Middleware\SetLocale;
use App\Modules\Identity\Http\Middleware\UseAdminSessionCookie;
use App\Modules\Portal\Console\PruneSeenRecords;
use App\Modules\Portal\Console\SweepOnboardingUploads;
use App\Modules\Portal\Http\Middleware\UsePortalSession;
use App\Modules\Strategy\Console\SweepFootage;
use App\Modules\Strategy\Console\SweepHandoff;
use App\Modules\Strategy\Console\SweepPendingConceptImages;
use App\Modules\Strategy\Console\SweepPendingScriptImages;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        // Sprint 11 (D-9): the app's first scheduled command — the daily
        // unread-messages digest (the messaging email channel, opt-in).
        $schedule->command(SendMessageDigests::class)->daily();

        // Sprint 12 Chunk 3 (D-5): the daily overdue sweep — fires the two
        // time-triggered board events for assignments past their posting/draft
        // deadline (a cross-agency sweep with per-card tenant self-resolution).
        $schedule->command(ScanOverdueAssignments::class)->daily();

        // Incomplete-creator email nudge (D6): the daily one-time onboarding
        // nudge. Flag-gated inside the service (incomplete_creator_nudge_enabled,
        // default OFF) — this runs every day but is a no-op until an operator
        // enables the flag from the admin Feature-flags page.
        $schedule->command(SendIncompleteCreatorNudges::class)->daily();

        // AH-102b: retention for the push delivery attempt log (90 days by
        // default, oldest-first, capped per run). Only as alive as the
        // scheduler — see docs/runbooks/production-queue-worker.md §7; the
        // admin Push deliveries footer (total rows + oldest row) shows a dead
        // one. Safe to run by hand: `php artisan push:prune-deliveries --dry-run`.
        $schedule->command(PrunePushDeliveries::class)->daily();

        // AH-103d rider (tech-debt "offline reinstall leaves the server token"):
        // Sanctum rejects an expired token but never deletes the row, and nothing
        // was pruning them. Deletes only rows whose `expires_at` passed more than
        // 24 h ago (the framework command's own default, stated explicitly so a
        // vendor change cannot widen it). Live tokens are never touched.
        $schedule->command('sanctum:prune-expired', ['--hours=24'])->daily();

        // PL-2.3: removes the reservations of concept image uploads that were never completed (object first, then the
        // row; only rows more than an hour past their expiry). Without the scheduler they pile up as invisible rows and
        // objects: see docs/reviews/pl-2-3-plan.md section 11, "Deploy needs". Safe by hand: `--dry-run`.
        $schedule->command(SweepPendingConceptImages::class)->everyFifteenMinutes()->withoutOverlapping();

        // PL-3.2b: the same for script reference images (abandoned reservations: object first, then the row). A SECOND scheduler
        // entry for the merge list ("must confirm before `pl` is merged"): without the scheduler they pile up as invisible rows.
        $schedule->command(SweepPendingScriptImages::class)->everyFifteenMinutes()->withoutOverlapping();

        // PL-4.2: the seen record of the brand's people is kept 12 months. A THIRD scheduler entry for the merge list; without it rows only pile up (nothing breaks).
        $schedule->command(PruneSeenRecords::class)->daily();

        // PL-6.2 (H7): the hand-off reminders and the "acknowledge date passed" notices. A FOURTH scheduler entry for the merge list
        // ("production scheduler confirmed running"). Each reminder is claimed by a unique row, so a second server cannot send it twice.
        $schedule->command(SweepHandoff::class)->hourly()->withoutOverlapping();

        // PL-6.3: abandoned footage uploads, stuck "finishing" clips, and the objects of replaced clips. A FIFTH scheduler entry for the merge list.
        $schedule->command(SweepFootage::class)->everyFifteenMinutes()->withoutOverlapping();

        // PL-6X.1: abandoned client-file and creator-extra uploads. A SIXTH scheduler entry for the merge list.
        $schedule->command(SweepOnboardingUploads::class)->everyFifteenMinutes()->withoutOverlapping();

        // PL-7.2: abandoned and stuck final-ad uploads, unfinished thumbnails, abandoned brand-kit uploads. A SEVENTH scheduler entry for the merge list.
        $schedule->command(SweepEditingUploads::class)->everyFifteenMinutes()->withoutOverlapping();

        // PL-9.1: AI runs left behind by a worker that stopped (EIGHTH entry for the merge list), and the deletion of old draft texts and run
        // lines (NINTH). Both only tidy: neither sends anything to a provider.
        $schedule->command(SweepAiRuns::class)->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command(PruneAiTexts::class)->daily();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA cookie auth. EnsureFrontendRequestsAreStateful is
        // prepended into the api group; on requests from any
        // SANCTUM_STATEFUL_DOMAINS origin it dynamically applies session +
        // CSRF middleware so the api routes can issue/consume session cookies.
        $middleware->statefulApi();

        // PL-8 Part P (plan §2.12, ruling 2b): which forwarded headers a trusted proxy is believed about. WHICH proxies are trusted
        // comes from TRUSTED_PROXIES (config/trustedproxy.php; unset = none, the behaviour before PL-8). The forwarded host is
        // deliberately not in this list.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);

        // Two-SPA cookie isolation. Runs as a global middleware so it lands
        // BEFORE Sanctum's stateful injection (and therefore before
        // StartSession reads config('session.cookie')). The middleware is
        // path-aware and only rewrites the cookie name on `api/v1/admin/*`
        // requests — see UseAdminSessionCookie + docs/runbooks/local-dev.md.
        $middleware->prepend(UseAdminSessionCookie::class);

        // PL-4.1: the client portal's own cookie, table and 30-day lifetime, by path (`api/v1/portal/*` only). Does nothing on
        // any other path. See UsePortalSession.
        $middleware->prepend(UsePortalSession::class);

        // Impersonation enforcement (Sprint 13, D-10). Appended to the api
        // group so it runs on EVERY main-origin request AFTER the session is
        // started by statefulApi. Pure pass-through unless the main session
        // carries an impersonation ulid, in which case it is the single
        // server-authoritative gate: TTL enforcement (the break-revert seam),
        // dual-audit context population, and the four hard-blocks. Admin-SPA
        // requests use the separate `web_admin` cookie and never carry the
        // main session key, so this never fires for them.
        $middleware->appendToGroup('api', EnforceImpersonation::class);

        // Locale resolution (EU locale chunk, S6). Appended AFTER
        // EnforceImpersonation so that under impersonation it reads the
        // acting (impersonated) user's `preferred_language`, not the admin's.
        // Sets the app locale from preferred_language → Accept-Language → en
        // (clamped to UI_LOCALES) so server-rendered strings and in-request
        // mail render in the caller's language. See docs/00-MASTER-ARCHITECTURE.md §13.
        $middleware->appendToGroup('api', SetLocale::class);

        // Tenant-scoped HTTP routes declare ->middleware('tenancy.set') to
        // populate the context from the authenticated user's primary
        // AgencyMembership (Sprint 2+ routes), then ->middleware('tenancy')
        // fails closed if the populator yielded nothing. The chunk-3 routes
        // use neither alias yet — auth endpoints are not tenant-scoped —
        // but the aliases are registered here so Sprint 2 routes pick them
        // up without ceremony. See docs/security/tenancy.md.
        $middleware->alias([
            'tenancy' => EnsureTenancyContext::class,
            'tenancy.set' => SetTenancyContext::class,
            // Sprint 2 agency-scoped routes: reads {agency} route binding,
            // verifies user membership, sets context, returns 404 on mismatch.
            // See docs/security/tenancy.md §3 and SetTenancyFromAgencyRoute.
            'tenancy.agency' => SetTenancyFromAgencyRoute::class,
            'action.reason' => RequireActionReason::class,
            'admin.session' => UseAdminSessionCookie::class,
        ]);

        // Module-specific middleware is registered by each module's ServiceProvider.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // AH-121: report unhandled exceptions to Sentry (a no-op while SENTRY_LARAVEL_DSN
        // is empty). Every event passes App\Core\Observability\SentryScrubber first.
        Integration::handles($exceptions);

        // Normalize FormRequest validation failures to the canonical JSON:API
        // error envelope (docs/04-API-DESIGN.md §8). Without this, Laravel's
        // default validation renderer returns `{message, errors:{field:[]}}`,
        // which the SPA's `ApiError.fromEnvelope` parser rejects as malformed
        // — surfacing every 422 as `[http.invalid_response_body]` in the UI.
        // See `App\Core\Errors\ValidationExceptionRenderer` for the contract.
        //
        // Scope-guarded to JSON requests so we don't disturb any future
        // server-rendered web form (the api/ apps emit JSON only today,
        // but the gate is cheap and forward-compatible).
        //
        // Module-specific exception rendering is registered by each module's ServiceProvider.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->expectsJson()) {
                return ValidationExceptionRenderer::render($e, $request);
            }

            return null;
        });

        // The 403 counterpart of the same bug (AH-051 follow-up): a `Gate`
        // denial returned `{message: "This action is unauthorized."}`, which the
        // SPA parser rejects — surfacing `Unrecognized error response (HTTP
        // 403).` at every authorization boundary. See
        // `App\Core\Errors\ForbiddenExceptionRenderer` for why this is typed
        // `HttpExceptionInterface` rather than `AuthorizationException`, and why
        // it filters on the status code.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() === Response::HTTP_FORBIDDEN && $request->expectsJson()) {
                return ForbiddenExceptionRenderer::render($e, $request);
            }

            return null;
        });
    })->create();
