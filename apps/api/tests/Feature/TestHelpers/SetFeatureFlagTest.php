<?php

declare(strict_types=1);

use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Creators\Features\AssignmentOfferEditEnabled;
use App\Modules\Creators\Features\CampaignBrandExclusivityEnabled;
use App\Modules\Creators\Features\CampaignRegionRestrictionEnabled;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Features\AccountDeletionEnabled;
use App\Modules\Messaging\Features\MessagesV2CreatorInboxEnabled;
use App\Modules\Messaging\Features\MessagesV2EditSearchEnabled;
use App\Modules\Messaging\Features\MessagesV2InboxEnabled;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use App\TestHelpers\Http\Controllers\SetFeatureFlagController;
use App\TestHelpers\Http\Middleware\VerifyTestHelperToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Feature-flag test-helper (AH-104d)
|--------------------------------------------------------------------------
|
| POST /_test/feature-flag/{name} turns an allow-listed Pennant flag ON for
| everyone, DELETE turns it OFF. The state is read back through Pennant itself
| (not through the endpoint's own echo), so a controller that answered "active"
| without storing it cannot agree with itself.
|
| The header-missing and wrong-token cases for `_test/*` are exercised once,
| centrally, in `GatingTest.php`.
*/

uses(TestCase::class);
uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withHeader(VerifyTestHelperToken::HEADER, (string) config('test_helpers.token'));
});

it('POST turns the flag on and DELETE turns it back off, as Pennant reads it', function (): void {
    expect(Feature::active(AccountDeletionEnabled::NAME))->toBeFalse();

    $this->postJson('/api/v1/_test/feature-flag/'.AccountDeletionEnabled::NAME)
        ->assertOk()
        ->assertJsonPath('data.name', AccountDeletionEnabled::NAME)
        ->assertJsonPath('data.active', true);

    expect(Feature::active(AccountDeletionEnabled::NAME))->toBeTrue();

    $this->deleteJson('/api/v1/_test/feature-flag/'.AccountDeletionEnabled::NAME)
        ->assertOk()
        ->assertJsonPath('data.active', false);

    expect(Feature::active(AccountDeletionEnabled::NAME))->toBeFalse();
});

it('is idempotent in both directions', function (): void {
    $this->postJson('/api/v1/_test/feature-flag/'.AccountDeletionEnabled::NAME)->assertOk();
    $this->postJson('/api/v1/_test/feature-flag/'.AccountDeletionEnabled::NAME)->assertOk();
    expect(Feature::active(AccountDeletionEnabled::NAME))->toBeTrue();

    $this->deleteJson('/api/v1/_test/feature-flag/'.AccountDeletionEnabled::NAME)->assertOk();
    $this->deleteJson('/api/v1/_test/feature-flag/'.AccountDeletionEnabled::NAME)->assertOk();
    expect(Feature::active(AccountDeletionEnabled::NAME))->toBeFalse();
});

it('refuses a flag that is not on the allow-list, on both verbs, and switches nothing', function (): void {
    $name = 'contract_signing_enabled';

    expect(SetFeatureFlagController::ALLOWED_NAMES)->not->toContain($name);

    $post = $this->postJson('/api/v1/_test/feature-flag/'.$name);
    $post->assertStatus(422);
    expect($post->json('error'))->toContain('unknown feature flag');

    $this->deleteJson('/api/v1/_test/feature-flag/'.$name)->assertStatus(422);

    expect(Feature::active($name))->toBeFalse();
    expect(Feature::active(AccountDeletionEnabled::NAME))->toBeFalse();
});

it('allows exactly the flags the E2E legs need (a new entry is a reviewed change)', function (): void {
    expect(SetFeatureFlagController::ALLOWED_NAMES)->toBe([
        AccountDeletionEnabled::NAME,
        CampaignRegionRestrictionEnabled::NAME,
        AssignmentOfferEditEnabled::NAME,
        MessagesV2InboxEnabled::NAME,
        MessagesV2EditSearchEnabled::NAME,
        MessagesV2CreatorInboxEnabled::NAME,
        CampaignBrandExclusivityEnabled::NAME,
        WavesEnabled::NAME,
        StrategyEnabled::NAME, // PL-2.1: the Stage 2 web E2E arms it (a reviewed entry).
        CreatorsScriptsEnabled::NAME, // PL-3.1: the Stage 2 web E2E arms it (a reviewed entry).
        PortalEnabled::NAME, // PL-4.1 Stage 2: the Client access and portal E2E legs arm it (a reviewed entry).
        ClientOnboardingEnabled::NAME, // PL-6X.1: the questionnaire E2E legs arm it (a reviewed entry; Stage 2 uses it).
        HandoffEnabled::NAME, // PL-6.1: the hand-off E2E legs arm it (a reviewed entry).
        EditingEnabled::NAME, // PL-7.1: the pl71 E2E legs arm it (a reviewed entry).
        MemberRemovalEnabled::NAME, // PL-7.1 Part R: the admin removal E2E leg arms it (a reviewed entry).
        ClientAdReviewEnabled::NAME, // PL-8 Session B (R.5.17): the pl8 E2E legs arm it (a reviewed entry).
        AiEnabled::NAME, // PL-9.1: the pl9 E2E legs will arm it (a reviewed entry).
    ]);
});

it('is not reachable when the gate is closed', function (): void {
    config()->set('test_helpers.token', '');

    $this->postJson('/api/v1/_test/feature-flag/'.AccountDeletionEnabled::NAME)->assertNotFound();
    expect(Feature::active(AccountDeletionEnabled::NAME))->toBeFalse();
});

it('has no _test routes at all when the app boots in production, and has the feature-flag routes in local', function (): void {
    // A real boot of a second process, not a flipped config value: the provider decides at boot, so only a fresh
    // process shows what a production deploy would register. The token is set on purpose: the environment check
    // must close the surface on its own (app/TestHelpers/TestHelpersServiceProvider.php, gateOpen()).
    $routes = static function (string $env): array {
        $result = Process::path(base_path())
            ->env(['APP_ENV' => $env, 'TEST_HELPERS_TOKEN' => 'a-token-that-is-set', 'CACHE_STORE' => 'array'])
            ->run([PHP_BINARY, 'artisan', 'route:list', '--json']);
        expect($result->successful())->toBeTrue($result->errorOutput());

        /** @var list<array{uri: string}> $rows */
        $rows = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);

        return array_column($rows, 'uri');
    };

    $production = $routes('production');
    $local = $routes('local');

    expect(array_values(array_filter($production, static fn (string $uri): bool => str_contains($uri, '_test/'))))->toBe([])
        ->and(array_values(array_filter($local, static fn (string $uri): bool => str_contains($uri, '_test/feature-flag'))))->toHaveCount(2);
});
