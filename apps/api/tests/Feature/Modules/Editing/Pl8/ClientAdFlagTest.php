<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 1: `client_ad_review_enabled`. Off by default; on only with `editing_enabled` and `portal_enabled` (and what they
| need); on the admin Feature-flags page; `features.client_ad_review` on /me for the agency side only. Off: every agency batch route is
| the 404 `not_found` before any id is read, and nothing is written.
*/

it('is off by default, and on only with editing and the portal (and what they need)', function (): void {
    expect(ClientAdReviewEnabled::active())->toBeFalse();
    Feature::activate(ClientAdReviewEnabled::NAME);
    expect(ClientAdReviewEnabled::active())->toBeFalse();   // the flags under it are off
    P::allFlags();
    expect(ClientAdReviewEnabled::active())->toBeTrue();
    foreach ([EditingEnabled::NAME, PortalEnabled::NAME] as $name) {
        P::allFlags();
        Feature::deactivate($name);
        expect(ClientAdReviewEnabled::active())->toBeFalse($name);
    }
});

it('features.client_ad_review: true for the agency side only with every flag on; false for a creator and a platform admin', function (): void {
    $agency = Agency::factory()->createOne();
    $read = fn (User $u) => $this->actingAs($u, 'web')->getJson('/api/v1/me')->assertOk()->json('data.attributes.features.client_ad_review');
    $people = [User::factory()->agencyAdmin($agency)->createOne(), User::factory()->agencyManager($agency)->createOne(), User::factory()->agencyStaff($agency)->createOne()];
    foreach ($people as $u) {
        expect($read($u))->toBeFalse();
    }
    P::allFlags();
    foreach ($people as $u) {
        expect($read($u))->toBeTrue();
    }
    expect($read(User::factory()->creator()->createOne()))->toBeFalse();
    expect($read(User::factory()->platformAdmin()->createOne()))->toBeFalse();
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    expect($read($people[0]))->toBeFalse();
});

it('is on the admin Feature-flags page', function (): void {
    $admin = User::factory()->platformAdmin()->createOne(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
    /** @var list<array{id: string}> $rows */
    $rows = $this->actingAs($admin, 'web_admin')->getJson('/api/v1/admin/feature-flags')->assertOk()->json('data');
    expect(array_column($rows, 'id'))->toContain('client_ad_review_enabled');
});

it('off (and with editing or the portal off under it): every agency batch route is 404 not_found and writes nothing', function (string $off): void {
    $w = P::approved();
    $id = (string) P::send($w)->assertCreated()->json('data.id');
    Feature::deactivate($off);
    $calls = [
        ['GET', F::url($w, "/waves/{$w['wave']->ulid}/client-batches"), []],
        ['POST', F::url($w, "/waves/{$w['wave']->ulid}/client-batches"), ['name' => 'Another', 'jobs' => [$w['job']->ulid], 'downloads_enabled' => true]],
        ['GET', P::batchUrl($w, $id), []],
        ['PUT', P::batchUrl($w, $id, '/downloads'), ['enabled' => false, 'revision' => 1]],
        ['POST', P::batchUrl($w, $id, '/withdraw'), []],
    ];
    foreach ($calls as [$method, $url, $body]) {
        // Signed in directly: F::as() would arm the PL-7 flags again.
        app(TenancyContext::class)->forget();
        expect(Feature::active($off))->toBeFalse();
        $r = $this->actingAs($w['manager'])->json($method, $url, $body);
        expect($r->getStatusCode())->toBe(404, "{$off} {$method} {$url}");
        expect($r->json('errors.0.code'))->toBe('not_found', "{$off} {$method} {$url}");
    }
    $b = P::batch($id);
    expect([$b->state, $b->downloads_enabled, DB::table('client_ad_batches')->count()])->toBe(['sent', true, 1]);
    Feature::activate($off);   // positive control
    F::as($w['manager'])->getJson(P::batchUrl($w, $id))->assertOk();
})->with([ClientAdReviewEnabled::NAME, EditingEnabled::NAME, PortalEnabled::NAME]);
