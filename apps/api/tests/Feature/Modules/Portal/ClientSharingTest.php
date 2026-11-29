<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Brands\Enums\BrandStatus;
use App\Modules\Portal\Models\WaveClientConcept;
use App\Modules\Portal\Models\WaveClientCreator;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\Wave;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\ConceptFixtures;
use Tests\Support\CreatorFixtures;
use Tests\Support\SharingFixtures;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.2 S3: the sharing model and its agency endpoints (rulings 2, 3, 5, 18). Break-reverts: pl-4-2-break-reverts.md.
 */

it('is a 404 with any of the four flags off, before the role and before the body', function (): void {
    $w = SharingFixtures::world();
    Feature::deactivate('portal_enabled');
    StrategyFixtures::call($w['admin'], 'GET', SharingFixtures::url($w))->assertNotFound();
    SharingFixtures::section($w, 'usps', null)->assertNotFound();
    expect(WaveClientShare::query()->count())->toBe(0);
});

it('lets any agency role see what is shared, and only admin and manager change it', function (): void {
    $w = SharingFixtures::world();
    foreach (['admin', 'manager', 'staff'] as $r) {
        StrategyFixtures::call($w[$r], 'GET', SharingFixtures::url($w))->assertOk()->assertJsonPath('data.usps', false);
    }
    SharingFixtures::section($w, 'usps', null, true, 'staff')->assertForbidden();
    SharingFixtures::section($w, 'usps', null, true, 'admin')->assertOk()->assertJsonPath('data.usps', true);
    SharingFixtures::section($w, 'usps', null, false, 'manager')->assertOk()->assertJsonPath('data.usps', false);
    expect(WaveClientShare::query()->count())->toBe(0);
});

it('answers 404 for another brand, another agency and a missing wave, and never writes', function (): void {
    $w = SharingFixtures::world();
    $url = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['otherBrand']->ulid}/waves/{$w['wave']->ulid}/client-sharing";
    StrategyFixtures::call($w['admin'], 'GET', $url)->assertNotFound();
    $gone = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/01HZZZZZZZZZZZZZZZZZZZZZZZ/client-sharing";
    StrategyFixtures::call($w['admin'], 'GET', $gone)->assertNotFound();
    StrategyFixtures::call($w['otherAdmin'], 'PUT', SharingFixtures::url($w, 'sections'), ['section' => 'usps', 'shared' => true])->assertNotFound();
    expect(WaveClientShare::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('switches a section on and off per market, USPs per wave, idempotently, with one audit row per change', function (): void {
    $w = SharingFixtures::world();
    $sk = $w['mk']['SK'];
    $ro = $w['mk']['RO'];

    SharingFixtures::section($w, 'usps', null)->assertOk();
    SharingFixtures::section($w, 'usps', null)->assertOk(); // again: no second row, no second audit row
    SharingFixtures::section($w, 'personas', $sk)->assertOk()->assertJsonPath('data.markets.0.sections.personas', true);
    SharingFixtures::section($w, 'concepts', $ro)->assertOk();

    expect(WaveClientShare::query()->count())->toBe(3);
    $state = StrategyFixtures::call($w['staff'], 'GET', SharingFixtures::url($w))->json('data');
    expect(collect($state['markets'])->firstWhere('code', 'SK')['sections']['personas'])->toBeTrue()
        ->and(collect($state['markets'])->firstWhere('code', 'RO')['sections']['personas'])->toBeFalse()
        ->and(collect($state['markets'])->firstWhere('code', 'RO')['sections']['concepts'])->toBeTrue();

    SharingFixtures::section($w, 'personas', $sk, false)->assertOk();
    SharingFixtures::section($w, 'personas', $sk, false)->assertOk();
    expect(WaveClientShare::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'wave_client_share.on')->count())->toBe(3)
        ->and(AuditLog::query()->where('action', 'wave_client_share.off')->count())->toBe(1);
    $row = AuditLog::query()->where('action', 'wave_client_share.off')->firstOrFail();
    expect(array_keys($row->after ?? []))->toBe(['wave', 'section', 'market'])
        ->and($row->after['section'])->toBe('personas');
});

it('refuses a market for USPs, no market for the others, and a market of another wave', function (): void {
    $w = SharingFixtures::world();
    SharingFixtures::section($w, 'usps', $w['mk']['SK'])->assertStatus(422)->assertJsonPath('errors.0.code', 'portal.market_rule');
    SharingFixtures::section($w, 'matrix', null)->assertStatus(422)->assertJsonPath('errors.0.code', 'portal.market_rule');
    $second = Wave::factory()->forBrand($w['agency']->id, $w['brand']->id)->withMarkets([['name' => 'Poland', 'code' => 'PL', 'countries' => ['PL']]])->create();
    SharingFixtures::section($w, 'matrix', $second->markets()->firstOrFail()->ulid)->assertNotFound();
    SharingFixtures::section($w, 'nonsense', null)->assertStatus(422);
    expect(WaveClientShare::query()->count())->toBe(0);
});

it('lets Scripts be on only while Creators is on for that market, and Creators off takes Scripts with it', function (): void {
    $w = SharingFixtures::world();
    $sk = $w['mk']['SK'];
    $ro = $w['mk']['RO'];

    SharingFixtures::section($w, 'scripts', $sk)->assertStatus(422)->assertJsonPath('errors.0.code', 'portal.scripts_need_creators');
    SharingFixtures::section($w, 'creators', $ro)->assertOk();
    SharingFixtures::section($w, 'scripts', $sk)->assertStatus(422); // Creators on in RO does not help SK
    SharingFixtures::section($w, 'creators', $sk)->assertOk();
    SharingFixtures::section($w, 'scripts', $sk)->assertOk();
    SharingFixtures::section($w, 'creators', $sk, false)->assertOk();

    expect(WaveClientShare::query()->where('section', 'scripts')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'wave_client_share.off')->count())->toBe(2); // creators and scripts, both audited
});

it('ticks and unticks a creator, only through its own wave, with audit ids only', function (): void {
    $w = SharingFixtures::world();
    $slot = CreatorFixtures::slot($w, CreatorFixtures::applicant($w['campaign']));

    SharingFixtures::creator($w, $slot->ulid, true, 'staff')->assertForbidden();
    SharingFixtures::creator($w, $slot->ulid)->assertOk();
    SharingFixtures::creator($w, $slot->ulid)->assertOk();
    $tick = WaveClientCreator::query()->firstOrFail();
    expect(WaveClientCreator::query()->count())->toBe(1)
        ->and($tick->creator_id)->toBe($slot->creator_id)
        ->and(strlen($tick->ulid))->toBe(26)
        ->and($tick->ulid)->not->toBe($slot->ulid)
        ->and(AuditLog::query()->where('action', 'wave_client_creator.put_forward')->count())->toBe(1);
    $log = AuditLog::query()->where('action', 'wave_client_creator.put_forward')->firstOrFail();
    expect(array_keys($log->after ?? []))->toBe(['wave', 'market', 'wave_creator']);

    SharingFixtures::creator($w, '01HZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    SharingFixtures::creator($w, $slot->ulid, false)->assertOk();
    expect(WaveClientCreator::query()->count())->toBe(0);
});

it('a slot of another wave cannot be ticked through this wave', function (): void {
    $w = SharingFixtures::world();
    $second = Wave::factory()->forBrand($w['agency']->id, $w['brand']->id)->withMarkets([['name' => 'Poland', 'code' => 'PL', 'countries' => ['PL']]])->create();
    $other = WaveCreator::factory()->create(['wave_id' => $second->id, 'agency_id' => $w['agency']->id, 'market_id' => $second->markets()->firstOrFail()->id]);
    SharingFixtures::creator($w, $other->ulid)->assertNotFound();
    expect(WaveClientCreator::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('removes the tick when the creator of the slot is replaced, and when the slot is removed', function (): void {
    $w = SharingFixtures::world();
    $slot = CreatorFixtures::slot($w, CreatorFixtures::applicant($w['campaign']));
    $new = CreatorFixtures::applicant($w['campaign']);
    SharingFixtures::creator($w, $slot->ulid)->assertOk();
    expect(WaveClientCreator::query()->count())->toBe(1);

    StrategyFixtures::call($w['manager'], 'POST', CreatorFixtures::url($w, $slot->ulid.'/replace'), ['creator' => $new->ulid])->assertOk();
    expect(WaveClientCreator::query()->count())->toBe(0)
        ->and(CreatorFixtures::fresh($slot)->creator_id)->toBe($new->id);

    SharingFixtures::creator($w, $slot->ulid)->assertOk();
    expect(WaveClientCreator::query()->count())->toBe(1);
    StrategyFixtures::call($w['manager'], 'DELETE', CreatorFixtures::url($w, $slot->ulid))->assertSuccessful();
    expect(WaveClientCreator::query()->count())->toBe(0);
});

it('ticks and unticks a concept (a tick PER concept), and deleting the concept removes the tick', function (): void {
    $w = SharingFixtures::world();
    $persona = ConceptFixtures::persona($w);
    $a = ConceptFixtures::make($w, $persona);
    $b = ConceptFixtures::make($w, $persona, ['title' => 'Second']);

    SharingFixtures::concept($w, $a, true, 'staff')->assertForbidden();
    SharingFixtures::concept($w, $a)->assertOk();
    SharingFixtures::concept($w, $a)->assertOk();
    expect(WaveClientConcept::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'wave_client_concept.put_forward')->count())->toBe(1);
    $state = StrategyFixtures::call($w['staff'], 'GET', SharingFixtures::url($w))->json('data.markets.0.concepts');
    expect(collect($state)->where('put_forward', true))->toHaveCount(1)->and($state)->toHaveCount(2);

    SharingFixtures::concept($w, $b)->assertOk();
    SharingFixtures::concept($w, $b, false)->assertOk();
    expect(WaveClientConcept::query()->count())->toBe(1);

    WaveConcept::query()->where('ulid', $a)->firstOrFail()->delete();
    expect(WaveClientConcept::query()->count())->toBe(0);
});

it('is read-only for an archived brand', function (): void {
    $w = SharingFixtures::world();
    $w['brand']->forceFill(['status' => BrandStatus::Archived])->save();
    SharingFixtures::section($w, 'usps', null)->assertStatus(422)->assertJsonPath('errors.0.code', 'wave.brand_archived');
    expect(WaveClientShare::query()->count())->toBe(0);
});
