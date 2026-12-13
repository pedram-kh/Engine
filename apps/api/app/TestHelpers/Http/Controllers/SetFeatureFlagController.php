<?php

declare(strict_types=1);

namespace App\TestHelpers\Http\Controllers;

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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;

/**
 * POST   /api/v1/_test/feature-flag/{name}   — turn the flag ON for everyone
 * DELETE /api/v1/_test/feature-flag/{name}   — turn it OFF for everyone
 *
 * AH-104d. The wizard account menu and the pending page's delete link follow
 * `account_deletion_enabled`, so the Playwright leg has to drive both states.
 * The first version of this fixture shelled out to `php artisan tinker` from the
 * Playwright process and refused unless `DB_DATABASE` contained "e2e"; CI's
 * throwaway Postgres is named `catalyst`, so the guard (correctly) refused there.
 * Going through the API process removes the shell-out and the name test: the call
 * lands in whichever database the API under test is bound to, and a run against
 * the developer's own API is already refused by the Playwright config
 * (`reuseExistingServer: false`).
 *
 * ALLOW-LIST, not "any flag"
 * --------------------------
 * Only the names in {@see self::ALLOWED_NAMES} can be switched. A flag is a switch
 * for production behaviour; the helper surface must not become a way to flip an
 * arbitrary one, and a typo in a spec must fail (422) rather than quietly switch
 * nothing. Adding a flag here is a deliberate, reviewed act.
 *
 * REQUIRES EXPLICIT afterEach RESTORE
 * -----------------------------------
 * The state lives in the Pennant store (the database) and survives across specs.
 * Every spec that POSTs here MUST DELETE in `afterEach`, exactly as for the
 * rate-limiter neutraliser and the test clock.
 *
 * Production-safety perimeter: the same layered gate as the rest of `_test/*`
 * (env in {local,testing}, a non-empty `TEST_HELPERS_TOKEN`, the token header).
 */
final class SetFeatureFlagController
{
    /** @var list<string> */
    public const ALLOWED_NAMES = [
        AccountDeletionEnabled::NAME,
        // AH-118 — both OFF at deploy; the E2E legs drive each state.
        CampaignRegionRestrictionEnabled::NAME,
        AssignmentOfferEditEnabled::NAME,
        // AH-119 — OFF at deploy; the E2E leg drives each state.
        MessagesV2InboxEnabled::NAME,
        MessagesV2EditSearchEnabled::NAME,
        // AH-115 L4 — OFF at deploy; the creator-inbox E2E leg drives each state.
        MessagesV2CreatorInboxEnabled::NAME,
        // AH-120 — OFF at deploy; the brand-exclusivity E2E leg drives each state.
        CampaignBrandExclusivityEnabled::NAME,
        // PL-1.2 — OFF at deploy; the New wave dialog E2E leg drives it on, then off.
        WavesEnabled::NAME,
        StrategyEnabled::NAME,
        // PL-3 — OFF at deploy.
        CreatorsScriptsEnabled::NAME,
        // PL-4.1 — OFF at deploy; the portal and agency Client access E2E legs drive it on, then off.
        PortalEnabled::NAME,
        ClientOnboardingEnabled::NAME, // PL-6X.1 — OFF at deploy; the questionnaire legs arm it.
        HandoffEnabled::NAME, // PL-6.1: the hand-off E2E legs arm it (a reviewed entry).
        EditingEnabled::NAME, // PL-7.1: the pl71 E2E legs arm it (a reviewed entry).
        MemberRemovalEnabled::NAME, // PL-7.1 Part R: the admin removal E2E leg arms it (a reviewed entry).
        ClientAdReviewEnabled::NAME, // PL-8 Session B (R.5.17, tech-debt 173): the pl8 E2E legs of both apps arm it (a reviewed entry).
        AiEnabled::NAME, // PL-9.1: the pl9 E2E legs will arm it, with the pretend provider (a reviewed entry).
    ];

    public function store(Request $request, string $name): JsonResponse
    {
        if (! in_array($name, self::ALLOWED_NAMES, true)) {
            return $this->unknownName($name);
        }

        Feature::activate($name);

        return $this->state($name);
    }

    public function destroy(Request $request, string $name): JsonResponse
    {
        if (! in_array($name, self::ALLOWED_NAMES, true)) {
            return $this->unknownName($name);
        }

        Feature::deactivate($name);

        return $this->state($name);
    }

    private function state(string $name): JsonResponse
    {
        return new JsonResponse([
            'data' => [
                'name' => $name,
                'active' => Feature::active($name),
            ],
        ]);
    }

    private function unknownName(string $name): JsonResponse
    {
        return new JsonResponse([
            'error' => sprintf(
                'unknown feature flag "%s"; allowed names: %s',
                $name,
                implode(', ', self::ALLOWED_NAMES),
            ),
        ], 422);
    }
}
