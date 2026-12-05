<?php

declare(strict_types=1);

use App\Modules\Admin\Http\Controllers\AdminFeatureFlagController;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-6X.1 ruling 3: `client_onboarding_enabled`, default OFF, needs portal_enabled (and what it needs). */

const ONBOARDING_ALL = [WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME, ClientOnboardingEnabled::NAME];

it('is off by default and needs the portal flags (every partial state answers off)', function (): void {
    expect(ClientOnboardingEnabled::active())->toBeFalse();

    foreach (ONBOARDING_ALL as $missing) {
        Feature::purge();
        foreach (array_diff(ONBOARDING_ALL, [$missing]) as $name) {
            Feature::activate($name);
        }
        expect(ClientOnboardingEnabled::active())->toBeFalse("without {$missing}");
    }

    Feature::purge();
    foreach (ONBOARDING_ALL as $name) {
        Feature::activate($name);
    }
    expect(ClientOnboardingEnabled::active())->toBeTrue();
});

it('reads its own flag first: off costs one read and does not ask the prerequisites', function (): void {
    $spy = Feature::spy();
    expect(ClientOnboardingEnabled::active())->toBeFalse();
    $spy->shouldHaveReceived('active')->once();
});

it('is in the admin registry', function (): void {
    $flags = (new ReflectionClassConstant(AdminFeatureFlagController::class, 'FLAGS'))->getValue();
    expect(array_key_exists(ClientOnboardingEnabled::NAME, $flags))->toBeTrue();
});
