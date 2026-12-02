<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-6.1 S7 — `features.handoff` on `/me`: true for a creator and (Stage 2) for an agency user, only with all five flags; the agency half is in Pl61AgencySignalsTest. */
it('features.handoff is true for a creator with all five flags, false with any off and false for a platform admin', function (): void {
    $creator = User::factory()->creator()->createOne();
    $read = fn (User $u) => $this->actingAs($u, 'web')->getJson('/api/v1/me')->assertOk()->json('data.attributes.features.handoff');

    expect($read($creator))->toBeFalse();
    Pl61Fixtures::allFlags();
    expect($read($creator))->toBeTrue()
        ->and($read(User::factory()->platformAdmin()->createOne()))->toBeFalse();

    foreach ([WavesEnabled::NAME, PortalEnabled::NAME] as $name) {
        Pl61Fixtures::allFlags();
        Feature::deactivate($name);
        expect($read($creator))->toBeFalse();
    }
});
