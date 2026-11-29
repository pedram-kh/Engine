<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Portal\Http\Middleware\EnsurePortalAccess;
use App\Modules\Portal\Http\Middleware\SetPortalTenancy;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.2 S2: a portal request has no tenancy context of its own (the person is not a user, the URL names no agency), and the
 * agency scope filters nothing without one. SetPortalTenancy is layer 1; the explicit brand and agency filter in the portal
 * queries is layer 2 (WavePortalTest). Break-revert: pl-4-2-break-reverts.md.
 */
function ptSignedIn(): PortalClient
{
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    Cache::flush();
    PortalFixtures::person($w['brand'], 'Anna', 'anna@client.example.test');
    PortalFixtures::person($w['brand'], 'Second', 'second@client.example.test');
    PortalFixtures::person($w['otherBrand'], 'Foreign', 'foreign@client.example.test');
    $c = new PortalClient(PortalFixtures::current());
    $c->signIn(app(BrandPortalAddress::class)->ensure($w['brand'])->public_key, 'anna@client.example.test')->assertOk();
    app('auth')->forgetGuards();
    app(TenancyContext::class)->forget();

    return $c;
}

it('sets the person\'s agency as the tenancy context for the rest of the request, and puts it back afterwards', function (): void {
    $c = ptSignedIn();
    Route::middleware(['api', EnsurePortalAccess::class, SetPortalTenancy::class])->prefix('api/v1/portal')->get('_probe', static fn () => response()->json([
        'agency' => app(TenancyContext::class)->agencyId(),
        // The scoped query: only people of the agency in the context (the foreign person is in the other agency).
        'visible' => ClientPerson::query()->count(),
    ]));

    $res = $c->get('_probe')->assertOk();

    expect($res->json('visible'))->toBe(2)
        ->and($res->json('agency'))->not->toBeNull()
        ->and(app(TenancyContext::class)->agencyId())->toBeNull() // restored: nothing leaks into the next request or a worker
        ->and(ClientPerson::query()->count())->toBe(3);           // with no context the scope filters nothing (the reason for this layer)
});

it('without the middleware the same probe sees every agency (the gap this layer closes)', function (): void {
    $c = ptSignedIn();
    Route::middleware(['api', EnsurePortalAccess::class])->prefix('api/v1/portal')->get('_probe_open', static fn () => response()->json(['visible' => ClientPerson::query()->count()]));

    expect($c->get('_probe_open')->assertOk()->json('visible'))->toBe(3);
});

it('fails closed when it runs without the person gate before it', function (): void {
    ptSignedIn();
    Route::middleware(['api', SetPortalTenancy::class])->prefix('api/v1/portal')->get('_probe_bare', static fn () => response()->json(['ok' => true]));

    $this->withHeaders(['Origin' => PortalClient::ORIGIN, 'Accept' => 'application/json'])->get('/api/v1/portal/_probe_bare')->assertStatus(401);
});

it('is on every portal route that needs a person', function (): void {
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        if (! str_starts_with($uri, 'api/v1/portal/') || ! in_array(EnsurePortalAccess::class, $route->gatherMiddleware(), true)) {
            continue;
        }
        expect(in_array(SetPortalTenancy::class, $route->gatherMiddleware(), true))->toBeTrue($uri);
    }
});
