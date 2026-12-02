<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Creators\Database\Factories\CreatorFactory;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Laravel\Pennant\Feature;

/**
 * PL-6.1: a wave campaign, an agency admin / manager / staff, and creators who applied to it.
 */
final class Pl61Fixtures
{
    public static function allFlags(): void
    {
        foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME, HandoffEnabled::NAME] as $name) {
            Feature::activate($name);
        }
    }

    /**
     * @return array{agency: Agency, brand: Brand, campaign: Campaign, admin: User, manager: User, staff: User}
     */
    public static function world(bool $wave = true): array
    {
        $agency = Agency::factory()->createOne(['name' => 'Bright Harbour']);
        $brand = Brand::factory()->forAgency($agency->id)->createOne();
        $factory = $wave ? Campaign::factory()->forWave() : Campaign::factory();
        $campaign = $factory->listed()->createOne([
            'agency_id' => $agency->id,
            'brand_id' => $brand->id,
            'name' => 'Spring wave',
            'budget_currency' => 'EUR',
        ]);

        return [
            'agency' => $agency,
            'brand' => $brand,
            'campaign' => $campaign,
            'admin' => User::factory()->agencyAdmin($agency)->createOne(),
            'manager' => User::factory()->agencyManager($agency)->createOne(),
            'staff' => User::factory()->agencyStaff($agency)->createOne(),
        ];
    }

    /**
     * A creator on the agency's roster, who has not applied.
     *
     * @return array{user: User, creator: Creator}
     */
    public static function creatorOnly(array $w, string $name = 'Maria'): array
    {
        $user = User::factory()->creator()->createOne(['name' => $name, 'preferred_language' => 'de']);
        $creator = CreatorFactory::new()->approved()->createOne(['user_id' => $user->id, 'display_name' => $name.' Lopez']);
        AgencyCreatorRelation::factory()->createOne(['agency_id' => $w['agency']->id, 'creator_id' => $creator->id]);

        return ['user' => $user, 'creator' => $creator];
    }

    /**
     * A creator on the agency's roster who applied to the campaign.
     *
     * @return array{user: User, creator: Creator, application: CampaignApplication}
     */
    public static function applicant(array $w, string $name = 'Maria'): array
    {
        $one = self::creatorOnly($w, $name);
        $application = CampaignApplication::factory()->createOne([
            'campaign_id' => $w['campaign']->id,
            'agency_id' => $w['agency']->id,
            'creator_id' => $one['creator']->id,
        ]);

        return $one + ['application' => $application];
    }

    public static function acceptUrl(array $w, CampaignApplication $application): string
    {
        return "/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/applications/{$application->ulid}/accept";
    }
}
