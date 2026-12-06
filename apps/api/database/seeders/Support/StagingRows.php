<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Brands\Enums\BrandStatus;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\CampaignObjective;
use App\Modules\Campaigns\Enums\CampaignStatus;
use App\Modules\Campaigns\Enums\CampaignType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Creators\Enums\ApplicationStatus;
use App\Modules\Creators\Enums\KycMethod;
use App\Modules\Creators\Enums\KycStatus;
use App\Modules\Creators\Enums\RelationshipStatus;
use App\Modules\Creators\Enums\VerificationLevel;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Enums\ThemePreference;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\UspColor;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Enums\WaveStatus;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use App\Modules\Waves\Models\WaveMarketCountry;
use App\Modules\Waves\Services\WaveStepProvisioner;

/**
 * PL-6X.1 Stage 2 (0.1): the rows of the staging seed, made WITHOUT the model factories. Factories need Faker, a development
 * dependency, and the staging box is built without those. Every value here is fixed text; the columns are the ones the factories fill.
 */
final class StagingRows
{
    public static function agency(string $name, string $slug): Agency
    {
        $agency = new Agency;
        $agency->forceFill([
            'name' => $name, 'slug' => $slug, 'country_code' => 'SK', 'default_currency' => 'EUR', 'default_language' => 'en',
            'subscription_tier' => 'pilot', 'subscription_status' => 'active', 'settings' => [], 'is_active' => true,
        ])->save();

        return $agency;
    }

    public static function user(string $email, string $name, string $password, UserType $type, ?Agency $agency = null, ?AgencyRole $role = null): User
    {
        $user = new User;
        $user->forceFill([
            'email' => $email, 'email_verified_at' => now(), 'password' => $password, 'type' => $type, 'name' => $name,
            'preferred_language' => 'en', 'preferred_currency' => 'EUR', 'timezone' => 'UTC', 'theme_preference' => ThemePreference::System,
            'mfa_required' => false, 'is_suspended' => false,
        ])->save();
        if ($agency !== null && $role !== null) {
            $member = new AgencyMembership;
            $member->forceFill(['agency_id' => $agency->id, 'user_id' => $user->id, 'role' => $role, 'accepted_at' => now()])->save();
        }

        return $user;
    }

    public static function brand(Agency $agency, string $name, string $slug): Brand
    {
        $brand = new Brand;
        $brand->forceFill([
            'agency_id' => $agency->id, 'name' => $name, 'slug' => $slug, 'description' => 'Monthly deliverables: 2 Reels and 3 Stories.',
            'industry' => 'fashion', 'website_url' => 'https://'.$slug.'.example.com', 'logo_path' => 'agencies/seed/brands/'.$slug.'/logo/seed.webp',
            'default_currency' => 'EUR', 'default_language' => 'en', 'status' => BrandStatus::Active, 'brand_safety_rules' => null,
            'exclusivity_window_days' => null, 'client_portal_enabled' => false, 'color' => 'green',
        ])->save();

        return $brand;
    }

    public static function creator(User $user, string $name): Creator
    {
        $creator = new Creator;
        $creator->forceFill([
            'user_id' => $user->id, 'display_name' => $name, 'bio' => null, 'country_code' => 'SK', 'region' => null,
            'phone' => '+1 555 0100', 'whatsapp' => '+1 555 0142', 'address_street' => '12 Market Street', 'address_postal_code' => 'D02 XY45',
            'primary_language' => 'sk', 'secondary_languages' => null, 'avatar_path' => null, 'cover_path' => null,
            'categories' => ['lifestyle', 'food'], 'verification_level' => VerificationLevel::Unverified, 'tier' => null,
            'application_status' => ApplicationStatus::Approved, 'submitted_at' => now()->subDays(2), 'approved_at' => now(),
            'profile_completeness_score' => 0, 'kyc_status' => KycStatus::Verified, 'kyc_verified_at' => now(), 'kyc_method' => KycMethod::Vendor,
            'tax_profile_complete' => false, 'payout_method_set' => false, 'is_discoverable' => true,
        ])->save();

        return $creator;
    }

    public static function roster(Agency $agency, Creator $creator, User $admin): AgencyCreatorRelation
    {
        $relation = new AgencyCreatorRelation;
        $relation->forceFill([
            'agency_id' => $agency->id, 'creator_id' => $creator->id, 'relationship_status' => RelationshipStatus::Roster, 'is_blacklisted' => false,
            'total_campaigns_completed' => 0, 'total_paid_minor_units' => 0, 'invited_by_user_id' => $admin->id, 'owner_user_id' => $admin->id,
        ])->save();

        return $relation;
    }

    public static function campaign(Agency $agency, Brand $brand, User $admin, string $name): Campaign
    {
        $campaign = new Campaign;
        $campaign->forceFill([
            'agency_id' => $agency->id, 'brand_id' => $brand->id, 'name' => $name, 'description' => 'Two Reels and three Stories per month, organic usage for 6 months.',
            'objective' => CampaignObjective::Awareness, 'status' => CampaignStatus::Active, 'campaign_type' => CampaignType::ForWave,
            'budget_minor_units' => 1_500_000, 'budget_currency' => 'EUR', 'created_by_user_id' => $admin->id, 'published_at' => now(),
            'is_marketplace_visible' => false, 'requires_per_campaign_contract' => false, 'creator_posts_content' => false,
            'listed_on_jobs_board' => true, 'listed_at' => now(), 'listing_duration' => '4 weeks', 'listing_fee' => '€300 per video',
            'listing_languages' => ['en', 'fr'], 'listing_regions' => ['IE', 'FR'], 'listing_examples_url' => 'https://example.com/reference-work',
        ])->save();

        return $campaign;
    }

    public static function wave(Agency $agency, Brand $brand, Campaign $campaign, User $admin, string $name): Wave
    {
        $wave = new Wave;
        $wave->forceFill([
            'agency_id' => $agency->id, 'brand_id' => $brand->id, 'campaign_id' => $campaign->id, 'name' => $name,
            'go_live_on' => now()->addDays(60)->toDateString(), 'status' => WaveStatus::Draft, 'created_by_user_id' => $admin->id,
        ])->save();
        $market = WaveMarket::query()->create(['agency_id' => $agency->id, 'wave_id' => $wave->id, 'name' => 'Slovakia', 'code' => 'SK', 'position' => 1]);
        WaveMarketCountry::query()->create(['agency_id' => $agency->id, 'wave_id' => $wave->id, 'market_id' => $market->id, 'country' => 'SK']);
        $wave->unsetRelation('markets');
        app(TenancyContext::class)->runAs((int) $agency->id, static fn (): bool => app(WaveStepProvisioner::class)->ensure($wave));

        return $wave;
    }

    public static function usp(Wave $wave, string $title): WaveUsp
    {
        $used = WaveUsp::withoutGlobalScopes()->where('wave_id', $wave->id)->pluck('color_key')
            ->map(static fn (mixed $c): string => $c instanceof UspColor ? $c->value : (string) $c)->all();
        $color = UspColor::Violet;
        foreach (UspColor::cases() as $case) {
            if (! in_array($case->value, $used, true)) {
                $color = $case;
                break;
            }
        }
        $usp = new WaveUsp;
        $usp->forceFill([
            'wave_id' => $wave->id, 'agency_id' => $wave->agency_id, 'color_key' => $color,
            'position' => (int) WaveUsp::withoutGlobalScopes()->where('wave_id', $wave->id)->max('position') + 1, 'title' => $title,
        ])->save();

        return $usp;
    }
}
