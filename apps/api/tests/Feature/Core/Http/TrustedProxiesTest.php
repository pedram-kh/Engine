<?php

declare(strict_types=1);

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-8 Part P (plan §2.12, tech-debt 168, reviewer ruling 2b of 2026-12-09). TRUSTED_PROXIES (config `trustedproxy.proxies`):
 * a request from a listed proxy is believed about the scheme, the port and the visitor's address; never about the host. Unset: no
 * proxy is trusted (the behaviour before PL-8).
 */

const TP_PROXY = '10.0.0.1';
const TP_STRANGER = '10.0.0.2';
const TP_VISITOR = '203.0.113.9';

beforeEach(function (): void {
    Route::get('_tp_probe', static fn (Request $r) => response()->json([
        'secure' => $r->isSecure(), 'ip' => $r->ip(), 'host' => $r->getHost(), 'port' => $r->getPort(),
    ]));
});

/** @return array<string, mixed> */
function tpProbe(string $from): array
{
    return PortalFixtures::current()->call('GET', 'http://api.example.test/_tp_probe', [], [], [], [
        'REMOTE_ADDR' => $from,
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_PORT' => '443',
        'HTTP_X_FORWARDED_FOR' => TP_VISITOR,
        'HTTP_X_FORWARDED_HOST' => 'evil.example.test',
    ])->json();
}

it('unset: no proxy is trusted; the forwarded scheme, port and address are ignored (as before PL-8)', function (): void {
    config(['trustedproxy.proxies' => null]);

    expect(tpProbe(TP_PROXY))->toBe(['secure' => false, 'ip' => TP_PROXY, 'host' => 'api.example.test', 'port' => 80]);
});

it('set: a request from the listed proxy is https, port 443, from the visitor; the forwarded host is NOT believed', function (): void {
    config(['trustedproxy.proxies' => TP_PROXY]);

    expect(tpProbe(TP_PROXY))->toBe(['secure' => true, 'ip' => TP_VISITOR, 'host' => 'api.example.test', 'port' => 443]);
});

it('set: a request from an address that is not listed is believed about nothing', function (): void {
    config(['trustedproxy.proxies' => TP_PROXY]);

    expect(tpProbe(TP_STRANGER))->toBe(['secure' => false, 'ip' => TP_STRANGER, 'host' => 'api.example.test', 'port' => 80]);
});

it('the config file reads TRUSTED_PROXIES and treats empty as unset', function (): void {
    $read = static function (?string $value): mixed {
        $old = $_SERVER['TRUSTED_PROXIES'] ?? null;
        if ($value === null) {
            unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
        } else {
            $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = $value;
        }
        $cfg = require config_path('trustedproxy.php');
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
        if ($old !== null) {
            $_SERVER['TRUSTED_PROXIES'] = $old;
        }

        return $cfg['proxies'];
    };

    expect($read(null))->toBeNull()
        ->and($read(''))->toBeNull()
        ->and($read('10.0.0.0/16,10.1.0.0/16'))->toBe('10.0.0.0/16,10.1.0.0/16');
});

/** A portal code request and sign-in sent through the "proxy" at $from, for a visitor at TP_VISITOR. */
function tpSignIn(string $from): void
{
    $world = PortalFixtures::world();
    PortalFixtures::armed();
    $key = (string) app(BrandPortalAddress::class)->ensure($world['brand'])->public_key;
    PortalFixtures::person($world['brand'], 'Proxy Person', 'proxy@client.example.test', 'active');
    $client = new PortalClient(PortalFixtures::current());
    PortalFixtures::current()->withServerVariables(['REMOTE_ADDR' => $from])->withHeaders(['X-Forwarded-For' => TP_VISITOR]);
    $client->signIn($key, 'proxy@client.example.test')->assertOk();
}

it('per-address limits and audit rows use the forwarded visitor address when the sender is the trusted proxy', function (): void {
    config(['trustedproxy.proxies' => TP_PROXY]);
    tpSignIn(TP_PROXY);

    expect(RateLimiter::attempts('portal:req:ip:'.TP_VISITOR))->toBe(1)
        ->and(RateLimiter::attempts('portal:req:ip:'.TP_PROXY))->toBe(0)
        ->and(DB::table('audit_logs')->where('action', AuditAction::ClientPersonSignedIn->value)->value('ip'))->toBe(TP_VISITOR);
});

it('per-address limits and audit rows use the sender\'s own address when the sender is not a trusted proxy', function (): void {
    config(['trustedproxy.proxies' => TP_PROXY]);
    tpSignIn(TP_STRANGER);

    expect(RateLimiter::attempts('portal:req:ip:'.TP_STRANGER))->toBe(1)
        ->and(RateLimiter::attempts('portal:req:ip:'.TP_VISITOR))->toBe(0)
        ->and(DB::table('audit_logs')->where('action', AuditAction::ClientPersonSignedIn->value)->value('ip'))->toBe(TP_STRANGER);
});
