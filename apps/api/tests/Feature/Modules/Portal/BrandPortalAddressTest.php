<?php

declare(strict_types=1);

use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.1 S5 — the portal address of a brand: unguessable, stable, shareable, and created with the first person.
 */

it('makes keys of 16 characters from a 31-letter alphabet with no look-alike characters, and they do not repeat', function (): void {
    $keys = [];
    for ($i = 0; $i < 500; $i++) {
        $keys[] = BrandPortalAddress::newKey();
    }
    foreach ($keys as $key) {
        expect($key)->toMatch('/^[a-hjkmnp-z2-9]{16}$/')->and(BrandPortalAddress::isWellFormed($key))->toBeTrue();
    }
    expect(count(array_unique($keys)))->toBe(500)
        ->and(BrandPortalAddress::isWellFormed('short'))->toBeFalse()
        ->and(BrandPortalAddress::isWellFormed(str_repeat('l', 16)))->toBeFalse()
        ->and(BrandPortalAddress::isWellFormed(str_repeat('A', 16)))->toBeFalse();
});

it('keeps the same address when people are removed, restored and deleted, and when the last person goes', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $add = fn () => $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'A', 'email' => 'a@client.example.test'])->assertCreated();
    $add();
    $key = BrandPortal::query()->firstOrFail()->public_key;
    $ulid = ClientPerson::query()->firstOrFail()->ulid;
    $base = PortalFixtures::url($w['agency'], $w['brand'], "people/{$ulid}");

    $this->actingAs($w['admin'], 'web')->deleteJson("$base/access")->assertOk();
    $this->actingAs($w['admin'], 'web')->postJson("$base/restore")->assertOk();
    $this->actingAs($w['admin'], 'web')->deleteJson("$base/access")->assertOk();
    $this->actingAs($w['admin'], 'web')->deleteJson($base)->assertNoContent();
    expect(BrandPortal::query()->count())->toBe(1)->and(BrandPortal::query()->firstOrFail()->public_key)->toBe($key);

    $add();
    expect(BrandPortal::query()->count())->toBe(1)->and(BrandPortal::query()->firstOrFail()->public_key)->toBe($key);
});

it('gives every brand its own address, never changes one on a later add, and builds the link from configuration only', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $sibling = Brand::factory()->forAgency($w['agency']->id)->createOne();
    foreach ([$w['brand'], $sibling] as $brand) {
        $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $brand, 'people'), ['name' => 'A', 'email' => 'a@client.example.test'])->assertCreated();
    }
    $keys = BrandPortal::query()->orderBy('id')->pluck('public_key')->all();
    expect($keys)->toHaveCount(2);
    expect($keys[0])->not->toBe($keys[1]);

    config(['portal.url' => 'https://portal.one.example.test/']);
    expect(BrandPortalAddress::url($keys[0]))->toBe("https://portal.one.example.test/b/{$keys[0]}");
    config(['portal.url' => '']);
    expect(BrandPortalAddress::url($keys[0]))->toBeNull();
});

it('never shows the portal address of one brand under another brand or agency', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    config(['portal.url' => 'https://portal.example.test']);
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'A', 'email' => 'a@client.example.test'])->assertCreated();
    $key = BrandPortal::query()->firstOrFail()->public_key;
    $sibling = Brand::factory()->forAgency($w['agency']->id)->createOne();

    $res = $this->actingAs($w['staff'], 'web')->getJson(PortalFixtures::url($w['agency'], $sibling))->assertOk();
    expect($res->json('meta.portal_url'))->toBeNull();
    expect($res->getContent())->not->toContain($key);
});
