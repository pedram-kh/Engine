<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl62WalkCleanupSeeder;
use Database\Seeders\Pl62WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-6.2 S11: the walk seeder writes every state through the product's own code; it is idempotent; its clean-up removes the hand-off rows. */

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
});

function stateOf(string $local): array
{
    $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
    $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
    $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
    $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
    foreach (['waves_enabled', 'strategy_enabled', 'creators_scripts_enabled', 'portal_enabled', 'handoff_enabled'] as $flag) {
        Feature::activate($flag);
    }
    $rows = Pl61Current::test()->actingAs($admin)->getJson("/api/v1/agencies/{$agency->ulid}/brands/{$brand->ulid}/waves/{$wave->ulid}/strategy/creators")->assertOk()->json('data');
    $slots = array_merge(...array_map(fn (array $market): array => $market['slots'] ?? [], $rows['markets'] ?? []));

    $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
    $creatorUlid = (string) DB::table('creators')->where('user_id', $user->id)->value('ulid');
    foreach ($slots as $slot) {
        if (($slot['creator']['id'] ?? null) === $creatorUlid) {
            return $slot['handoff'] ?? [];
        }
    }

    return ['missing' => true];
}

it('seeds every hand-off state the walk needs', function (): void {
    $this->seed(Pl62WalkSeeder::class);

    $states = [];
    foreach (array_keys(Pl62WalkSeeder::CREATORS) as $local) {
        $states[$local] = stateOf($local)['state'] ?? 'no-node';
    }

    expect($states)->toBe([
        'hana' => 'not_sent', 'ivana' => 'not_sent', 'oskar' => 'sent', 'emil' => 'viewed', 'filip' => 'acknowledged',
        'zuzana' => 'overdue', 'peter' => 'declined', 'dana' => 'viewed',
    ]);
    expect(stateOf('dana')['update_pending'] ?? null)->toBeTrue()
        ->and(DB::table('handoff_briefs')->count())->toBe(6)
        ->and(DB::table('notifications')->where('type', 'handoff.ack_overdue')->count())->toBe(1)
        ->and(DB::table('notifications')->where('type', 'handoff.agency_alert')->count())->toBeGreaterThanOrEqual(2);
    // Hana has a calendar entry from the other agency; Ivana's script lacks the market language.
    $hana = (int) DB::table('creators')->whereIn('user_id', User::query()->where('email', Pl62WalkSeeder::FIRST)->select('id'))->value('id');
    expect(DB::table('creator_availability_blocks')->where('creator_id', $hana)->where('kind', 'campaign_work')->count())->toBe(1);
});

it('Ivana\'s script lacks the market language and Hana\'s does not (the Send dialog\'s note)', function (): void {
    $this->seed(Pl62WalkSeeder::class);
    $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
    $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
    $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
    $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
    $missing = function (string $local) use ($agency, $brand, $wave, $admin): array {
        $creator = DB::table('creators')->whereIn('user_id', User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->select('id'))->value('id');
        $slot = (string) DB::table('wave_creators')->where('wave_id', $wave->id)->where('creator_id', $creator)->value('ulid');
        foreach (['waves_enabled', 'strategy_enabled', 'creators_scripts_enabled', 'portal_enabled', 'handoff_enabled'] as $flag) {
            Feature::activate($flag);
        }

        return Pl61Current::test()->actingAs($admin)->getJson("/api/v1/agencies/{$agency->ulid}/brands/{$brand->ulid}/waves/{$wave->ulid}/strategy/creators/{$slot}/brief/preview")->assertOk()->json('data.scripts.0.languages_missing');
    };

    expect($missing('ivana'))->toBe(['sk', 'hu'])->and($missing('hana'))->toBe([]);
});

it('is idempotent, the creators can sign in, and the clean-up removes the hand-off rows', function (): void {
    $this->seed(Pl62WalkSeeder::class);
    $counts = fn () => [DB::table('handoff_briefs')->count(), DB::table('users')->count(), DB::table('campaign_assignments')->count(), DB::table('creator_availability_blocks')->count()];
    $before = $counts();
    $this->seed(Pl62WalkSeeder::class);
    expect($counts())->toBe($before);

    foreach (array_keys(Pl62WalkSeeder::CREATORS) as $local) {
        $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
        expect(Hash::check(Pl32WalkSeeder::PASSWORD, $user->password))->toBeTrue();
    }

    $this->seed(Pl62WalkCleanupSeeder::class);
    $this->seed(Pl62WalkCleanupSeeder::class);
    expect(DB::table('handoff_briefs')->count())->toBe(0)->and(DB::table('handoff_brief_versions')->count())->toBe(0)
        ->and(DB::table('creator_availability_blocks')->where('kind', 'campaign_work')->count())->toBe(0)
        ->and(DB::table('notifications')->where('type', 'like', 'handoff.%')->count())->toBe(0);
});

it('refuses the databases named catalyst and catalyst_demo (source pin)', function (): void {
    foreach (['Pl62WalkSeeder', 'Pl62WalkCleanupSeeder'] as $class) {
        $source = (string) file_get_contents(base_path("database/seeders/{$class}.php"));
        expect($source)->toContain("'catalyst'")->and($source)->toContain("'catalyst_demo'")->and($source)->toContain("['local', 'testing']");
    }
});

it('F11: the walk fixes: a BLOCK, two WARNs, applied-then-invited, not selected, re-invited, a second shared wave, working client access', function (): void {
    $this->seed(Pl62WalkSeeder::class);
    // The walk data turn the unified Messages inbox on too: the campaign filter and "Direct" (F7, A2) only exist there.
    expect(Feature::active('messages_v2_inbox_enabled'))->toBeTrue();
    $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
    $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
    $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
    $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
    foreach (['waves_enabled', 'strategy_enabled', 'creators_scripts_enabled', 'portal_enabled', 'handoff_enabled', 'campaign_brand_exclusivity_enabled'] as $flag) {
        Feature::activate($flag);
    }
    $slotOf = function (string $local) use ($wave): string {
        $creator = DB::table('creators')->whereIn('user_id', User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->select('id'))->value('id');

        return (string) DB::table('wave_creators')->where('wave_id', $wave->id)->where('creator_id', $creator)->value('ulid');
    };
    $preview = fn (string $local) => Pl61Current::test()->actingAs($admin)->getJson("/api/v1/agencies/{$agency->ulid}/brands/{$brand->ulid}/waves/{$wave->ulid}/strategy/creators/{$slotOf($local)}/brief/preview")->assertOk()->json('data');

    // BLOCK (held with no end date), WARN (hold ends before film-by), WARN (his own hard block), and a plain ready one with none.
    expect($preview('bruno')['blocked'])->not->toBeNull();
    expect($preview('clara')['blocked'])->toBeNull()->and(array_column($preview('clara')['warnings'], 'code'))->toContain('exclusive_hold_ends_before_film');
    expect($preview('dario')['blocked'])->toBeNull()->and(array_column($preview('dario')['warnings'], 'code'))->toContain('blocked_dates');
    expect($preview('hana')['blocked'])->toBeNull()->and($preview('hana')['warnings'])->toBe([]);

    // The overall setting of the video is written on every approved script.
    expect($preview('hana')['scripts'][0])->toHaveKey('number');
    expect((int) DB::table('wave_scripts')->whereNotNull('setting')->count())->toBeGreaterThanOrEqual(8);

    // Vera: applied, then invited (one assignment, the application settled). Leo: not selected. Mira: declined, then invited again.
    $assignment = fn (string $local) => DB::table('campaign_assignments')->whereIn('creator_id', DB::table('creators')->whereIn('user_id', User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->select('id'))->select('id'))->where('campaign_id', $wave->campaign_id);
    expect($assignment('vera')->count())->toBe(1)->and($assignment('vera')->value('status'))->toBe('invited');
    expect(DB::table('campaign_applications')->whereIn('creator_id', DB::table('creators')->whereIn('user_id', User::query()->where('email', 'vera'.Pl32WalkSeeder::DOMAIN)->select('id'))->select('id'))->value('status'))->toBe('accepted');
    expect($assignment('leo')->value('status'))->toBe('cancelled')->and($assignment('leo')->value('cancelled_reason'))->toBe('not_selected');
    expect($assignment('mira')->value('status'))->toBe('invited')->and((bool) $assignment('mira')->value('previously_declined'))->toBeTrue();

    // A second wave of the brand, shared with the client; and the client can really sign in: the portal key and two people with access.
    $second = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 2')->firstOrFail();
    expect(DB::table('wave_client_shares')->where('wave_id', $second->id)->count())->toBeGreaterThan(0);
    expect(DB::table('brand_portals')->where('brand_id', $brand->id)->count())->toBe(1)
        ->and(DB::table('client_people')->where('brand_id', $brand->id)->where('status', 'active')->count())->toBe(2);
});

it('A4: a creator whose brief is sent is also on the second agency\'s roster, and that agency sees dates and no campaign name', function (): void {
    $this->seed(Pl62WalkSeeder::class);
    $agencyB = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_B_SLUG)->firstOrFail();
    $adminB = User::query()->where('email', Pl32WalkSeeder::B_ADMIN_EMAIL)->firstOrFail();
    $oskarId = DB::table('creators')->whereIn('user_id', User::query()->where('email', 'oskar'.Pl32WalkSeeder::DOMAIN)->select('id'))->value('id');
    expect(DB::table('agency_creator_relations')->where('agency_id', $agencyB->id)->where('creator_id', $oskarId)->where('relationship_status', 'roster')->exists())->toBeTrue();
    $seen = json_encode(Pl61Current::test()->actingAs($adminB)
        ->getJson("/api/v1/agencies/{$agencyB->ulid}/creators/".DB::table('creators')->where('id', $oskarId)->value('ulid').'/availability?from=2026-12-01&to=2027-03-01')
        ->assertOk()->json());
    expect($seen)->toContain('campaign_work')->and($seen)->not->toContain('Bolt Scripts Campaign')->and($seen)->not->toContain('Bolt Food');
});
