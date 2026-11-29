<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * PL-4 portal routes. Every route here lives under `api/v1/portal` (that prefix is what UsePortalSession keys on).
 * The portal route table is pinned by a test: a route added here must be added there on purpose.
 */

// The portal's own CSRF preflight: starts the portal session and sets the XSRF cookie (the same job as Sanctum's
// `sanctum/csrf-cookie` for the other SPAs, on a path the portal session swap can see without sniffing Origin).
Route::prefix('portal')->group(function (): void {
    Route::get('csrf-cookie', static fn () => response()->noContent())->name('portal.csrf-cookie');
});
