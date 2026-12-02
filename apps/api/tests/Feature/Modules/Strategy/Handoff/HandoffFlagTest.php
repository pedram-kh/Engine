<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\CampaignType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Support\WaveWording;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 S1 (ruling 1) — `handoff_enabled`: default OFF, needs the other four, and ONE wave-wording rule that a NORMAL
 * campaign answers without touching the flag (no Pennant read, no query).
 */

const HANDOFF_ALL = [WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME, HandoffEnabled::NAME];

function campaignOfType(CampaignType $type): Campaign
{
    return (new Campaign)->forceFill(['campaign_type' => $type]);
}

it('is off by default and needs all four others (every partial state answers off)', function (): void {
    expect(HandoffEnabled::active())->toBeFalse();

    foreach (HANDOFF_ALL as $missing) {
        Feature::purge();
        foreach (array_diff(HANDOFF_ALL, [$missing]) as $name) {
            Feature::activate($name);
        }
        expect(HandoffEnabled::active())->toBeFalse("without {$missing}");
    }

    Feature::purge();
    foreach (HANDOFF_ALL as $name) {
        Feature::activate($name);
    }
    expect(HandoffEnabled::active())->toBeTrue();
});

it('reads its own flag first: off costs one read and does not ask the prerequisites', function (): void {
    $spy = Feature::spy();
    expect(HandoffEnabled::active())->toBeFalse();
    $spy->shouldHaveReceived('active')->once();
});

it('wave wording applies to a for-a-wave campaign with all five on, and to nothing else', function (): void {
    $wave = campaignOfType(CampaignType::ForWave);
    $normal = campaignOfType(CampaignType::Normal);

    expect(WaveWording::applies($wave))->toBeFalse();
    foreach (HANDOFF_ALL as $name) {
        Feature::activate($name);
    }
    expect(WaveWording::applies($wave))->toBeTrue()->and(WaveWording::applies($normal))->toBeFalse();
});

it('a normal campaign never reads the flag: no Pennant read, no query, even with everything on', function (): void {
    foreach (HANDOFF_ALL as $name) {
        Feature::activate($name);
    }
    $normal = campaignOfType(CampaignType::Normal);

    $spy = Feature::spy();
    $queries = 0;
    DB::listen(static function () use (&$queries): void {
        $queries++;
    });

    expect(WaveWording::applies($normal))->toBeFalse()->and($queries)->toBe(0);
    $spy->shouldNotHaveReceived('active');
});

it('is in the admin flag list as off and in docs/feature-flags.md', function (): void {
    $docs = file_get_contents(base_path('../../docs/feature-flags.md'));
    $admin = file_get_contents(base_path('app/Modules/Admin/Http/Controllers/AdminFeatureFlagController.php'));

    expect($docs)->toContain('| `handoff_enabled` |')->and($admin)->toContain('HandoffEnabled::NAME');
});
