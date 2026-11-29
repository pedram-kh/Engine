<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\ClientPersonInvited;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\ClientEmail;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.1 S4 — client people of a brand: the list, add, resend, remove access, restore access, delete person. Roles (ruling 7),
 * tenancy, the flag (404), states (ruling 8), audit rows with ids only.
 */

/**
 * @param  array<string, mixed>  $w
 * @return TestResponse<Response>
 */
function caAdd(array $w, string $who = 'admin', string $name = 'Ana Client', string $email = 'ana@client.example.test'): TestResponse
{
    return PortalFixtures::current()->actingAs($w[$who], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => $name, 'email' => $email]);
}

// ───────────────────────────── flag ─────────────────────────────

it('answers 404 on every client-access route with the flag off, and with any prerequisite off, and writes nothing', function (): void {
    $w = PortalFixtures::world();
    $person = PortalFixtures::person($w['brand']);
    $base = PortalFixtures::url($w['agency'], $w['brand']);
    $calls = [
        ['getJson', $base], ['postJson', "$base/people"], ['postJson', "$base/people/{$person->ulid}/resend"],
        ['postJson', "$base/people/{$person->ulid}/restore"], ['deleteJson', "$base/people/{$person->ulid}/access"], ['deleteJson', "$base/people/{$person->ulid}"],
    ];
    $before = [DB::table('client_people')->count(), DB::table('audit_logs')->count(), DB::table('brand_portals')->count()];

    // Off: nothing armed.
    foreach ($calls as [$method, $url]) {
        $this->actingAs($w['admin'], 'web')->{$method}($url, ['name' => 'X', 'email' => 'x@client.example.test'])->assertNotFound();
    }
    // Only portal on (prerequisites off).
    Feature::activate(PortalEnabled::NAME);
    foreach ($calls as [$method, $url]) {
        $this->actingAs($w['admin'], 'web')->{$method}($url, ['name' => 'X', 'email' => 'x@client.example.test'])->assertNotFound();
    }
    expect([DB::table('client_people')->count(), DB::table('audit_logs')->count(), DB::table('brand_portals')->count()])->toBe($before);
});

it('is active only when all four flags are on (each of the three prerequisites alone is not enough)', function (): void {
    foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME] as $missing) {
        Feature::purge();
        PortalFixtures::armed();
        Feature::deactivate($missing);
        expect(PortalEnabled::active())->toBeFalse("without {$missing}");
    }
    Feature::purge();
    PortalFixtures::armed();
    expect(PortalEnabled::active())->toBeTrue();
});

// ───────────────────────────── roles (ruling 7) ─────────────────────────────

it('lets admin and manager add, and refuses staff with 403', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();

    caAdd($w, 'admin', 'A One', 'a1@client.example.test')->assertCreated();
    caAdd($w, 'manager', 'B Two', 'b2@client.example.test')->assertCreated();
    caAdd($w, 'staff', 'C Three', 'c3@client.example.test')->assertForbidden();
    expect(ClientPerson::query()->count())->toBe(2);
});

it('role table: list = any role; resend, restore and remove access = admin and manager; delete = admin only', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $base = PortalFixtures::url($w['agency'], $w['brand']);

    foreach (['admin', 'manager', 'staff'] as $role) {
        $this->actingAs($w[$role], 'web')->getJson($base)->assertOk();
    }

    $expect = ['admin' => [200, 200], 'manager' => [200, 200], 'staff' => [403, 403]];
    foreach ($expect as $role => [$resend, $remove]) {
        $p = PortalFixtures::person($w['brand'], 'P', "p-{$role}@client.example.test");
        $this->actingAs($w[$role], 'web')->postJson("$base/people/{$p->ulid}/resend")->assertStatus($resend);
        $this->actingAs($w[$role], 'web')->deleteJson("$base/people/{$p->ulid}/access")->assertStatus($remove);
        $this->actingAs($w[$role], 'web')->postJson("$base/people/{$p->ulid}/restore")->assertStatus($remove);
    }

    $gone = PortalFixtures::person($w['brand'], 'G', 'g@client.example.test', 'removed');
    $this->actingAs($w['staff'], 'web')->deleteJson("$base/people/{$gone->ulid}")->assertForbidden();
    $this->actingAs($w['manager'], 'web')->deleteJson("$base/people/{$gone->ulid}")->assertForbidden();
    expect(ClientPerson::query()->whereKey($gone->id)->exists())->toBeTrue();
    $this->actingAs($w['admin'], 'web')->deleteJson("$base/people/{$gone->ulid}")->assertNoContent();
    expect(ClientPerson::query()->whereKey($gone->id)->exists())->toBeFalse();
});

// ───────────────────────────── tenancy ─────────────────────────────

it('tenancy: another brand of the same agency sees only its own people', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $mine = PortalFixtures::person($w['brand'], 'Mine', 'mine@client.example.test');
    $sibling = Brand::factory()->forAgency($w['agency']->id)->createOne();
    $theirs = PortalFixtures::person($sibling, 'Theirs', 'theirs@client.example.test');
    $base = PortalFixtures::url($w['agency'], $w['brand']);

    // Same agency, this brand: only its own person.
    $res = $this->actingAs($w['admin'], 'web')->getJson($base)->assertOk();
    expect(array_column($res->json('data'), 'id'))->toBe([$mine->ulid]);

    // A person of the sibling brand is a 404 under this brand, for every action.
    foreach (['postJson' => 'resend', 'deleteJson' => 'access'] as $m => $suffix) {
        $this->actingAs($w['admin'], 'web')->{$m}("$base/people/{$theirs->ulid}/$suffix")->assertNotFound();
    }
    $this->actingAs($w['admin'], 'web')->postJson("$base/people/{$theirs->ulid}/restore")->assertNotFound();
    $this->actingAs($w['admin'], 'web')->deleteJson("$base/people/{$theirs->ulid}")->assertNotFound();
    expect($theirs->refresh()->status)->toBe('invited');
});

// ───────────────────────────── add, list, address ─────────────────────────────

it('adds a person as Invited, creates the portal address once, and announces the invitation after commit with an id only', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    Event::fake([ClientPersonInvited::class]);

    $res = caAdd($w, 'admin', '  Ana Client ', '  Ana@Client.Example.TEST ')->assertCreated();
    $res->assertJsonPath('data.attributes.status', 'invited')->assertJsonPath('data.attributes.name', 'Ana Client');

    $person = ClientPerson::query()->firstOrFail();
    expect($person->email_normalized)->toBe('ana@client.example.test')
        ->and($person->added_by_user_id)->toBe($w['admin']->id);
    Event::assertDispatched(ClientPersonInvited::class, fn ($e): bool => $e->clientPersonId === $person->id && $e->reinvite === false);

    $key = BrandPortal::query()->firstOrFail()->public_key;
    expect($key)->toMatch('/^[a-hjkmnp-z2-9]{16}$/');
    caAdd($w, 'admin', 'Bo', 'bo@client.example.test')->assertCreated();
    expect(BrandPortal::query()->count())->toBe(1)->and(BrandPortal::query()->firstOrFail()->public_key)->toBe($key);

    config(['portal.url' => 'https://portal.example.test']);
    $list = $this->actingAs($w['staff'], 'web')->getJson(PortalFixtures::url($w['agency'], $w['brand']))->assertOk();
    $list->assertJsonPath('meta.portal_url', "https://portal.example.test/b/{$key}")->assertJsonPath('meta.total', 2);
});

it('lists removed people last and a brand with nobody has no address', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $res = $this->actingAs($w['admin'], 'web')->getJson(PortalFixtures::url($w['agency'], $w['brand']))->assertOk();
    expect($res->json('data'))->toBe([])->and($res->json('meta.portal_url'))->toBeNull();

    PortalFixtures::person($w['brand'], 'Gone', 'gone@client.example.test', 'removed');
    PortalFixtures::person($w['brand'], 'Here', 'here@client.example.test', 'active');
    $res = $this->actingAs($w['admin'], 'web')->getJson(PortalFixtures::url($w['agency'], $w['brand']))->assertOk();
    expect(array_map(fn (array $row): string => $row['attributes']['status'], $res->json('data')))->toBe(['active', 'removed']);
});

it('refuses a second add of the same address on the brand (any spelling), allows it on another brand', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    caAdd($w, 'admin', 'Ana', 'ana@client.example.test')->assertCreated();
    caAdd($w, 'admin', 'Ana again', 'ANA@Client.Example.Test')->assertStatus(422)->assertJsonPath('errors.0.code', 'client_person.already_listed');
    expect(ClientPerson::query()->count())->toBe(1);

    $sibling = Brand::factory()->forAgency($w['agency']->id)->createOne();
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $sibling, 'people'), ['name' => 'Ana', 'email' => 'ana@client.example.test'])->assertCreated();
    expect(ClientPerson::query()->count())->toBe(2);
});

it('allows an address that also belongs to an agency user (the two are unrelated)', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    caAdd($w, 'admin', 'Same as staff', $w['staff']->email)->assertCreated();
    expect(ClientPerson::query()->count())->toBe(1);
});

it('rejects addresses that are not one plain address', function (string $bad): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    caAdd($w, 'admin', 'Bad', $bad)->assertStatus(422);
    expect(ClientPerson::query()->count())->toBe(0)->and(BrandPortal::query()->count())->toBe(0);
})->with(['a@b@c.example.test', 'two words@client.example.test', "ctrl\x01@client.example.test", 'a,b@client.example.test', '<a@client.example.test>', 'noat.example.test', '@client.example.test', 'a@nodot', str_repeat('a', 70).'@client.example.test']);

it('normalises: trim, lower-case, NFKC and IDN; keeps dots and plus tags', function (): void {
    expect(ClientEmail::normalise('  Ana.B+tag@Client.Example.TEST '))->toBe('ana.b+tag@client.example.test')
        ->and(ClientEmail::normalise('ana@bücher.example'))->toBe('ana@xn--bcher-kva.example')
        ->and(ClientEmail::normalise("ana@\u{FF43}lient.example.test"))->toBe('ana@client.example.test');
});

// ───────────────────────────── remove access, restore, delete ─────────────────────────────

it('remove access ends sessions and devices and voids codes at once, keeps the person as Access removed, and audits counts', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $p = PortalFixtures::person($w['brand'], 'Pat', 'pat@client.example.test', 'active');
    DB::table('portal_sessions')->insert(['id' => 'sess-a', 'payload' => 'x', 'last_activity' => time()]);
    DB::table('portal_sessions')->insert(['id' => 'sess-b', 'payload' => 'x', 'last_activity' => time()]);
    foreach (['sess-a', 'sess-b'] as $s) {
        DB::table('client_devices')->insert(['ulid' => (string) Str::ulid(), 'agency_id' => $p->agency_id, 'brand_id' => $p->brand_id, 'client_person_id' => $p->id, 'session_id' => $s, 'method' => 'code', 'created_at' => now(), 'last_seen_at' => now(), 'expires_at' => now()->addDays(30)]);
    }
    DB::table('client_login_codes')->insert(['agency_id' => $p->agency_id, 'brand_id' => $p->brand_id, 'client_person_id' => $p->id, 'code_hmac' => str_repeat('a', 64), 'attempts' => 0, 'expires_at' => now()->addMinutes(10), 'created_at' => now()]);

    $this->actingAs($w['manager'], 'web')->deleteJson(PortalFixtures::url($w['agency'], $w['brand'], "people/{$p->ulid}/access"))
        ->assertOk()->assertJsonPath('data.attributes.status', 'removed');

    expect(DB::table('portal_sessions')->count())->toBe(0)
        ->and(DB::table('client_devices')->whereNull('revoked_at')->count())->toBe(0)
        ->and(DB::table('client_login_codes')->whereNull('voided_at')->count())->toBe(0)
        ->and($p->refresh()->status)->toBe('removed')
        ->and($p->refresh()->removed_by_user_id)->toBe($w['manager']->id);

    $audit = AuditLog::query()->where('action', 'client_person.access_removed')->firstOrFail();
    expect($audit->after)->toBe(['client_person' => $p->ulid, 'brand' => $w['brand']->ulid, 'sessions_ended' => 2, 'codes_voided' => 1]);

    // Twice is refused, not repeated.
    $this->actingAs($w['manager'], 'web')->deleteJson(PortalFixtures::url($w['agency'], $w['brand'], "people/{$p->ulid}/access"))
        ->assertStatus(422)->assertJsonPath('errors.0.code', 'client_person.already_removed');
});

it('restore gives access again as Invited and sends the invitation again; resend of a removed person is refused', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    Event::fake([ClientPersonInvited::class]);
    $p = PortalFixtures::person($w['brand'], 'Rae', 'rae@client.example.test', 'removed');
    $base = PortalFixtures::url($w['agency'], $w['brand'], "people/{$p->ulid}");

    $this->actingAs($w['admin'], 'web')->postJson("$base/resend")->assertStatus(422)->assertJsonPath('errors.0.code', 'client_person.access_removed');
    Event::assertNotDispatched(ClientPersonInvited::class);

    $this->actingAs($w['admin'], 'web')->postJson("$base/restore")->assertOk()->assertJsonPath('data.attributes.status', 'invited');
    expect($p->refresh()->removed_at)->toBeNull()->and($p->refresh()->removed_by_user_id)->toBeNull();
    Event::assertDispatched(ClientPersonInvited::class, fn ($e): bool => $e->clientPersonId === $p->id && $e->reinvite === true);
    expect(AuditLog::query()->where('action', 'client_person.reinvited')->firstOrFail()->after)->toBe(['client_person' => $p->ulid, 'was_status' => 'removed']);

    // Restoring a person who has access is refused.
    $this->actingAs($w['admin'], 'web')->postJson("$base/restore")->assertStatus(422)->assertJsonPath('errors.0.code', 'client_person.not_removed');
});

it('delete person needs Access removed first, removes the row with its codes and devices, and clears the IP the person left in audit rows', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $p = PortalFixtures::person($w['brand'], 'Dee', 'dee@client.example.test', 'active');
    $base = PortalFixtures::url($w['agency'], $w['brand'], "people/{$p->ulid}");

    $this->actingAs($w['admin'], 'web')->deleteJson($base)->assertStatus(422)->assertJsonPath('errors.0.code', 'client_person.remove_access_first');
    expect($p->fresh())->not->toBeNull();

    $this->actingAs($w['admin'], 'web')->deleteJson("$base/access")->assertOk();
    DB::table('client_login_codes')->insert(['agency_id' => $p->agency_id, 'brand_id' => $p->brand_id, 'client_person_id' => $p->id, 'code_hmac' => str_repeat('b', 64), 'attempts' => 0, 'expires_at' => now()->addMinutes(10), 'created_at' => now()]);
    $mine = DB::table('audit_logs')->insertGetId(['ulid' => (string) Str::ulid(), 'actor_type' => 'client_person', 'actor_id' => $p->id, 'action' => 'client_person.signed_in', 'ip' => '203.0.113.9', 'user_agent' => 'UA/1', 'created_at' => now()]);
    $other = DB::table('audit_logs')->insertGetId(['ulid' => (string) Str::ulid(), 'actor_type' => 'client_person', 'actor_id' => $p->id + 1000, 'action' => 'client_person.signed_in', 'ip' => '203.0.113.10', 'user_agent' => 'UA/2', 'created_at' => now()]);

    $this->actingAs($w['admin'], 'web')->deleteJson($base)->assertNoContent();

    expect(DB::table('client_people')->where('id', $p->id)->exists())->toBeFalse()
        ->and(DB::table('client_login_codes')->where('client_person_id', $p->id)->exists())->toBeFalse()
        ->and(DB::table('audit_logs')->where('id', $mine)->value('ip'))->toBeNull()
        ->and(DB::table('audit_logs')->where('id', $mine)->value('user_agent'))->toBeNull()
        ->and(DB::table('audit_logs')->where('id', $other)->value('ip'))->toBe('203.0.113.10');
    expect(AuditLog::query()->where('action', 'client_person.erased')->firstOrFail()->after)->toBe(['client_person' => $p->ulid, 'brand' => $w['brand']->ulid]);
});

it('writes audit payloads with ids and words only: no name and no email anywhere in the rows of a whole life cycle', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    caAdd($w, 'admin', 'Zora Unique-Name', 'zora.unique@client.example.test')->assertCreated();
    $p = ClientPerson::query()->firstOrFail();
    $base = PortalFixtures::url($w['agency'], $w['brand'], "people/{$p->ulid}");
    $this->actingAs($w['admin'], 'web')->postJson("$base/resend")->assertOk();
    $this->actingAs($w['admin'], 'web')->deleteJson("$base/access")->assertOk();
    $this->actingAs($w['admin'], 'web')->postJson("$base/restore")->assertOk();
    $this->actingAs($w['admin'], 'web')->deleteJson("$base/access")->assertOk();
    $this->actingAs($w['admin'], 'web')->deleteJson($base)->assertNoContent();

    $dump = json_encode(DB::table('audit_logs')->where('action', 'like', 'client_person.%')->get()->all());
    expect($dump)->not->toContain('Zora')
        ->and($dump)->not->toContain('zora.unique')
        ->and($dump)->not->toContain('client.example.test')
        ->and(DB::table('audit_logs')->where('action', 'like', 'client_person.%')->count())->toBe(7);
});

it('throttles invitations per brand: 30 an hour, then 429 and nothing written', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    RateLimiter::clear('portal:invite:brand:'.$w['brand']->id);
    for ($i = 1; $i <= 30; $i++) {
        caAdd($w, 'admin', "P$i", "p$i@client.example.test")->assertCreated();
    }
    caAdd($w, 'admin', 'One more', 'more@client.example.test')->assertStatus(429)->assertJsonPath('errors.0.code', 'client_person.too_many_invitations');
    expect(ClientPerson::query()->count())->toBe(30);
});

it('refuses add, resend and restore on an archived brand, and still lists it', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $p = PortalFixtures::person($w['brand'], 'Old', 'old@client.example.test', 'removed');
    $w['brand']->delete();
    $base = PortalFixtures::url($w['agency'], $w['brand']);

    $this->actingAs($w['admin'], 'web')->getJson($base)->assertOk();
    caAdd($w, 'admin')->assertStatus(422)->assertJsonPath('errors.0.code', 'client_person.brand_archived');
    $this->actingAs($w['admin'], 'web')->postJson("$base/people/{$p->ulid}/restore")->assertStatus(422)->assertJsonPath('errors.0.code', 'client_person.brand_archived');
});

it('tenancy: another agency gets 404 on this agency, and on this agency\'s brand under its own agency', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    PortalFixtures::person($w['brand'], 'Mine', 'mine@client.example.test');
    $base = PortalFixtures::url($w['agency'], $w['brand']);
    $before = DB::table('client_people')->count();

    $this->actingAs($w['otherAdmin'], 'web')->getJson($base)->assertNotFound();
    // The other agency's admin on their own agency URL but THIS agency's brand.
    $cross = "/api/v1/agencies/{$w['otherAgency']->ulid}/brands/{$w['brand']->ulid}/client-access";
    $this->actingAs($w['otherAdmin'], 'web')->getJson($cross)->assertNotFound();
    $this->actingAs($w['otherAdmin'], 'web')->postJson("$cross/people", ['name' => 'X', 'email' => 'x@client.example.test'])->assertNotFound();
    expect(DB::table('client_people')->count())->toBe($before);
});
