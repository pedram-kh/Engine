<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.1 ruling 9 — the `portal_enabled` flag: default OFF, needs waves, strategy AND creators_scripts, `features.portal` on
 * `/me` for an agency user only, and the same four partial states the earlier flags are tested in.
 */

it('is off by default and reads its own flag first (a read of the prerequisites is not needed to answer "off")', function (): void {
    expect(PortalEnabled::active())->toBeFalse();
    Feature::activate(WavesEnabled::NAME);
    Feature::activate(StrategyEnabled::NAME);
    Feature::activate(CreatorsScriptsEnabled::NAME);
    expect(PortalEnabled::active())->toBeFalse()->and(PortalEnabled::prerequisites())->toBeTrue();
});

it('features.portal on /me: true only with all four flags, for an agency user, in every partial state', function (): void {
    $user = User::factory()->agencyAdmin()->createOne();
    $me = fn () => $this->actingAs($user, 'web')->getJson('/api/v1/me')->assertOk()->json('data.attributes.features');
    $states = [
        'none' => [[], false],
        'portal only' => [[PortalEnabled::NAME], false],
        'portal + waves' => [[PortalEnabled::NAME, WavesEnabled::NAME], false],
        'portal + waves + strategy' => [[PortalEnabled::NAME, WavesEnabled::NAME, StrategyEnabled::NAME], false],
        'prerequisites only' => [[WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME], false],
        'all four' => [[PortalEnabled::NAME, WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME], true],
    ];
    foreach ($states as $label => [$on, $expected]) {
        Feature::purge();
        foreach ($on as $name) {
            Feature::activate($name);
        }
        expect($me()['portal'])->toBe($expected, $label);
    }

    foreach ([User::factory()->creator()->createOne(), User::factory()->platformAdmin()->createOne()] as $other) {
        $this->actingAs($other, 'web')->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.attributes.features.portal', false);
    }
});

it('is in the admin flag list (off) and docs/feature-flags.md, and, since Stage 2, in the E2E helper allowlist (a reviewed entry)', function (): void {
    $admin = User::factory()->create(['type' => UserType::PlatformAdmin, 'two_factor_confirmed_at' => now()]);

    /** @var list<array{attributes: array{name: string, label: string, enabled: bool}}> $rows */
    $rows = $this->actingAs($admin, 'web_admin')->getJson('/api/v1/admin/feature-flags')->assertOk()->json('data');
    $match = array_values(array_filter($rows, static fn (array $r): bool => $r['attributes']['name'] === PortalEnabled::NAME));
    $helper = file_get_contents(base_path('app/TestHelpers/Http/Controllers/SetFeatureFlagController.php'));
    $docs = file_get_contents(base_path('../../docs/feature-flags.md'));

    expect($match)->toHaveCount(1)->and($match[0]['attributes']['enabled'])->toBeFalse()
        ->and($helper)->toContain('PortalEnabled::NAME')
        ->and($docs)->toContain('| `portal_enabled` |');
});
