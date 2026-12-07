<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\Pl62Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-7.1 — `editing_enabled` (pl-7-plan.md, flag): off by default; on only with `handoff_enabled` and everything it needs; listed on the
| admin Feature-flags page; `features.editing` on `/me` for agency users only (admin, manager, staff, editor), false for a creator and a
| platform admin without reading the flags.
*/

it('is off by default, and on only with every flag it needs', function (): void {
    expect(EditingEnabled::active())->toBeFalse();
    Feature::activate(EditingEnabled::NAME);
    expect(EditingEnabled::active())->toBeFalse(); // the five PL-6 flags are off
    Pl62Fixtures::allFlags();
    expect(EditingEnabled::active())->toBeTrue();

    foreach ([HandoffEnabled::NAME, PortalEnabled::NAME, WavesEnabled::NAME] as $name) {
        Pl62Fixtures::allFlags();
        Feature::deactivate($name);
        expect(EditingEnabled::active())->toBeFalse($name);
    }
});

it('features.editing: true for every agency role only with all flags on; false for a creator and a platform admin', function (): void {
    $agency = Agency::factory()->createOne();
    $read = fn (User $u) => $this->actingAs($u, 'web')->getJson('/api/v1/me')->assertOk()->json('data.attributes.features.editing');
    $people = [
        User::factory()->agencyAdmin($agency)->createOne(), User::factory()->agencyManager($agency)->createOne(),
        User::factory()->agencyStaff($agency)->createOne(), User::factory()->agencyEditor($agency)->createOne(),
    ];

    foreach ($people as $u) {
        expect($read($u))->toBeFalse();
    }
    Pl62Fixtures::allFlags();
    Feature::activate(EditingEnabled::NAME);
    foreach ($people as $u) {
        expect($read($u))->toBeTrue();
    }
    expect($read(User::factory()->creator()->createOne()))->toBeFalse();
    expect($read(User::factory()->platformAdmin()->createOne()))->toBeFalse();

    Feature::deactivate(HandoffEnabled::NAME);
    expect($read($people[0]))->toBeFalse();
});

it('is on the admin Feature-flags page', function (): void {
    $admin = User::factory()->platformAdmin()->createOne(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
    /** @var list<array{id: string}> $rows */
    $rows = $this->actingAs($admin, 'web_admin')->getJson('/api/v1/admin/feature-flags')->assertOk()->json('data');
    expect(array_column($rows, 'id'))->toContain('editing_enabled');
});
