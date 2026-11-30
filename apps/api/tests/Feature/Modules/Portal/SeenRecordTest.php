<?php

declare(strict_types=1);

use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientSectionView;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-4.2 S8: the seen record (ruling 12). */
/** @return Collection<int, stdClass> */
function seenRows(): Collection
{
    return DB::table('client_section_views')->orderBy('id')->get();
}

afterEach(fn () => Carbon::setTestNow());

it('writes one row per person, section and market when a section answers, throttled to once per five minutes', function (): void {
    Carbon::setTestNow('2026-12-10 10:00:00');
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $base = "waves/{$wv}/markets/{$w['sk']}";
    expect(seenRows())->toHaveCount(0); // signing in and the Home list write nothing

    $w['anna']->get('waves')->assertOk();
    $w['anna']->get("waves/{$wv}")->assertOk();
    $w['anna']->get("{$base}/creators")->assertOk();
    expect(seenRows())->toHaveCount(0 + 1); // the creators page only: Home and the header are not sections

    $w['anna']->get("waves/{$wv}/usps")->assertOk();
    $w['anna']->get("{$base}/concepts")->assertOk();
    $lucia = $w['anna']->get("{$base}/creators")->json('data.0');
    $w['anna']->get("{$base}/creators/{$lucia['id']}/scripts/{$lucia['scripts'][0]['id']}")->assertOk();
    $rows = seenRows();
    expect($rows->pluck('section')->sort()->values()->all())->toBe(['concepts', 'creators', 'scripts', 'usps'])
        ->and($rows->sole('section', 'usps')->market_id)->toBeNull()
        ->and($rows->sole('section', 'concepts')->market_id)->toBe($w['skId'])
        ->and($rows->every(fn ($r) => $r->views === 1))->toBeTrue();
    $columns = array_keys((array) $rows[0]);
    expect($columns)->toBe(['id', 'agency_id', 'brand_id', 'wave_id', 'market_id', 'client_person_id', 'section', 'first_seen_at', 'last_seen_at', 'views']); // no address, no browser, no content

    // Within five minutes: nothing changes.
    Carbon::setTestNow('2026-12-10 10:04:00');
    $w['anna']->get("{$base}/concepts")->assertOk();
    expect(seenRows()->sole('section', 'concepts')->views)->toBe(1);

    // After five minutes: last seen and the count move, first seen does not.
    Carbon::setTestNow('2026-12-10 10:06:00');
    $w['anna']->get("{$base}/concepts")->assertOk();
    $concepts = seenRows()->sole('section', 'concepts');
    expect($concepts->views)->toBe(2)->and($concepts->first_seen_at)->toBe('2026-12-10 10:00:00')->and($concepts->last_seen_at)->toBe('2026-12-10 10:06:00');
});

it('never writes for a miss, an unshared section, an image, the header, or the preview', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $base = "waves/{$wv}/markets/{$w['sk']}";
    $concept = $w['anna']->get("{$base}/concepts")->json('data.0');
    DB::table('client_section_views')->delete();
    $w['anna']->get("waves/{$wv}/markets/{$w['nor']}/concepts")->assertNotFound(); // not shared
    $w['anna']->get('waves/01ARZ3NDEKTSV4RRFFQ69G5FAV/usps')->assertNotFound();

    $w['anna']->get("{$base}/concepts/{$concept['id']}/images/{$concept['images'][0]['id']}/file")->assertOk();
    $w['anna']->get("{$base}/creators/01ARZ3NDEKTSV4RRFFQ69G5FAV/photo")->assertNotFound();
    $w['anna']->get("waves/{$wv}")->assertOk();
    $w['anna']->get('waves')->assertOk();
    expect(seenRows())->toHaveCount(0);

    app('auth')->forgetGuards();
    foreach (['usps', "markets/{$w['sk']}/concepts", "markets/{$w['sk']}/creators", "markets/{$w['sk']}/personas", ''] as $suffix) {
        StrategyFixtures::call($w['admin'], 'GET', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$wv}/client-preview/{$suffix}")->assertOk();
    }
    expect(seenRows())->toHaveCount(0);
});

it('shows the agency who read what and when, to any agency role, and only for its own wave', function (): void {
    Carbon::setTestNow('2026-12-10 10:00:00');
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk();
    $w['anna']->get("waves/{$wv}/usps")->assertOk();
    app('auth')->forgetGuards();

    foreach (['admin', 'manager', 'staff'] as $role) {
        $state = StrategyFixtures::call($w[$role], 'GET', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$wv}/client-sharing")->assertOk()->json('data');
        expect($state['usps_seen'])->toHaveCount(1)->and($state['usps_seen'][0]['name'])->toBe('Anna Client')
            ->and(array_keys($state['usps_seen'][0]))->toBe(['person', 'name', 'first_seen_at', 'last_seen_at', 'views'])
            ->and($state['markets'][0]['seen']['concepts'])->toHaveCount(1)
            ->and($state['markets'][0]['seen']['creators'])->toBe([])
            ->and($state['markets'][1]['seen']['concepts'])->toBe([]);
        app('auth')->forgetGuards();
    }
});

it('is deleted with the person, and pruned after twelve months and not before', function (): void {
    Carbon::setTestNow('2026-12-10 10:00:00');
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $w['anna']->get("waves/{$wv}/usps")->assertOk();
    $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk();
    $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/creators")->assertOk();
    DB::table('client_section_views')->where('section', 'usps')->update(['last_seen_at' => now()->subMonths(12)->subDay()]);
    DB::table('client_section_views')->where('section', 'concepts')->update(['last_seen_at' => now()->subMonths(11)]);

    $this->artisan('portal:prune-seen', ['--dry-run' => true])->expectsOutput('Dry run: 1 would be removed.')->assertSuccessful();
    expect(seenRows())->toHaveCount(3);
    $this->artisan('portal:prune-seen')->expectsOutput('Removed 1.')->assertSuccessful();
    expect(seenRows()->pluck('section')->sort()->values()->all())->toBe(['concepts', 'creators']);

    ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', Pl42WalkSeeder::ANNA)->firstOrFail()->delete();
    expect(seenRows())->toHaveCount(0)->and(ClientSectionView::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('is on the daily schedule', function (): void {
    Artisan::call('schedule:list');
    expect(Artisan::output())->toContain('portal:prune-seen');
});
