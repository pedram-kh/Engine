<?php

declare(strict_types=1);

use App\Modules\Portal\Http\Controllers\ClientAccessController;
use App\Modules\Portal\Http\Controllers\ClientSharingController;
use App\Modules\Portal\Http\Controllers\PortalAuthController;
use App\Modules\Portal\Http\Middleware\EnsurePortalAccess;
use App\Modules\Portal\Http\Middleware\SetPortalTenancy;
use Illuminate\Support\Facades\Route;

/*
 * PL-4 portal routes. Every route here lives under `api/v1/portal` (that prefix is what UsePortalSession keys on).
 * The portal route table is pinned by a test: a route added here must be added there on purpose.
 */

// The portal's own CSRF preflight: starts the portal session and sets the XSRF cookie (the same job as Sanctum's
// `sanctum/csrf-cookie` for the other SPAs, on a path the portal session swap can see without sniffing Origin).
Route::prefix('portal')->group(function (): void {
    Route::get('csrf-cookie', static fn () => response()->noContent())->name('portal.csrf-cookie');

    // Signed out: the one way in (an email and a one-time code). Same answers for listed and unlisted addresses.
    Route::post('code/request', [PortalAuthController::class, 'requestCode'])->name('portal.code.request');
    Route::post('code/verify', [PortalAuthController::class, 'verifyCode'])->name('portal.code.verify');

    // Signed in: a person, a live device, a reachable brand and agency, the flag on (EnsurePortalAccess, every request).
    Route::middleware([EnsurePortalAccess::class, SetPortalTenancy::class])->group(function (): void {
        Route::get('me', [PortalAuthController::class, 'me'])->name('portal.me');
        Route::post('sign-out', [PortalAuthController::class, 'signOut'])->name('portal.sign-out');
    });
});

/*
 * AGENCY side (PL-4.1 S4): client access on a brand. The standard tenant stack, nested under the brand, NOT under the
 * `portal` prefix (these are agency sessions). Every action checks `portal_enabled` first (404), then brand ownership
 * (404), then the role (403). See docs/security/tenancy.md §3.
 */
Route::middleware(['auth:web', 'tenancy.agency', 'tenancy'])
    ->prefix('agencies/{agency}')
    ->group(function (): void {
        Route::get('brands/{brand}/client-access', [ClientAccessController::class, 'index'])->withTrashed()->name('client-access.index');
        Route::post('brands/{brand}/client-access/people', [ClientAccessController::class, 'store'])->withTrashed()->name('client-access.people.store');
        Route::post('brands/{brand}/client-access/people/{person}/resend', [ClientAccessController::class, 'resend'])->withTrashed()->name('client-access.people.resend');
        Route::post('brands/{brand}/client-access/people/{person}/restore', [ClientAccessController::class, 'restore'])->withTrashed()->name('client-access.people.restore');
        Route::delete('brands/{brand}/client-access/people/{person}/access', [ClientAccessController::class, 'removeAccess'])->withTrashed()->name('client-access.people.remove-access');
        Route::delete('brands/{brand}/client-access/people/{person}', [ClientAccessController::class, 'destroy'])->withTrashed()->name('client-access.people.destroy');

        // PL-4.2: what the agency shares with the brand's people, per wave (S3). Four flags (404), brand, wave, then the role.
        Route::get('brands/{brand}/waves/{wave}/client-sharing', [ClientSharingController::class, 'show'])->withTrashed()->name('client-sharing.show');
        Route::put('brands/{brand}/waves/{wave}/client-sharing/sections', [ClientSharingController::class, 'section'])->withTrashed()->name('client-sharing.section');
        Route::put('brands/{brand}/waves/{wave}/client-sharing/creators/{slot}', [ClientSharingController::class, 'creator'])->withTrashed()->name('client-sharing.creator');
        Route::put('brands/{brand}/waves/{wave}/client-sharing/concepts/{concept}', [ClientSharingController::class, 'concept'])->withTrashed()->name('client-sharing.concept');
    });
