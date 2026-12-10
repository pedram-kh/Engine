<?php

declare(strict_types=1);

use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-8 R.5.2 (2026-12-10, closes tech-debt 172): the portal is told about the client's ad review by its OWN header on the waves read,
 * `X-Portal-Ads: review`. `X-Portal-Features` stays EXACTLY 'onboarding' whenever onboarding is on, so an older portal build (which
 * compares it with 'onboarding' exactly) and a newer one (which reads it as a list) both keep showing onboarding. Four cases: ad review
 * on alone, onboarding on alone, both on, both off. The portal side of the proof is in the portal's Vitest (portalApi.spec.ts,
 * pl6x2.screens.spec.ts).
 */

it('the waves read: X-Portal-Features is exactly "onboarding" when onboarding is on, whatever ad review is; X-Portal-Ads only with ad review on', function (bool $onboarding, bool $ads): void {
    $w = P::approved();
    $c = P::client($w);
    $onboarding ? Feature::activate(ClientOnboardingEnabled::NAME) : Feature::deactivate(ClientOnboardingEnabled::NAME);
    $ads ? Feature::activate(ClientAdReviewEnabled::NAME) : Feature::deactivate(ClientAdReviewEnabled::NAME);
    expect(ClientOnboardingEnabled::active())->toBe($onboarding)->and(ClientAdReviewEnabled::active())->toBe($ads);

    $r = $c->get('waves')->assertOk();
    // The OLD build's exact test, applied to this very answer:
    expect($r->headers->get('X-Portal-Features') === 'onboarding')->toBe($onboarding);
    if ($onboarding) {
        expect($r->headers->get('X-Portal-Features'))->toBe('onboarding');
    } else {
        expect($r->headers->has('X-Portal-Features'))->toBeFalse();
    }
    if ($ads) {
        expect($r->headers->get('X-Portal-Ads'))->toBe('review');
    } else {
        expect($r->headers->has('X-Portal-Ads'))->toBeFalse();
    }
})->with([
    'onboarding on, ad review off' => [true, false],
    'onboarding off, ad review on' => [false, true],
    'both on' => [true, true],
    'both off' => [false, false],
]);

it('ad review needs editing and the portal under it: with editing off the ads header is not sent even with its own flag on', function (): void {
    $w = P::approved();
    $c = P::client($w);
    Feature::activate(ClientAdReviewEnabled::NAME);
    Feature::deactivate('editing_enabled');
    expect(ClientAdReviewEnabled::active())->toBeFalse();
    expect($c->get('waves')->assertOk()->headers->has('X-Portal-Ads'))->toBeFalse();
});
