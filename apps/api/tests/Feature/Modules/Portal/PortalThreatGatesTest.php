<?php

declare(strict_types=1);

use App\Modules\Portal\Mail\ClientCodeMail;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.1 S11 — gates from the plan's threat table that no earlier step pins (guessing, limits, equality, sessions, tenancy, matrix, and
 * the wall are in PortalSignInTest, ClientAccessApiTest and PortalWallTest). Each has a break-revert in pl-4-1-break-reverts.md.
 */
function tgWorld(): array
{
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    Cache::flush();
    PortalFixtures::person($w['brand'], 'Ana Client', 'Ana@Client.example.test'); // stored as typed by staff

    return [$w, new PortalClient(PortalFixtures::current()), PortalClient::keyOf($w['brand']) ?: app(BrandPortalAddress::class)->ensure($w['brand'])->public_key];
}

it('CSRF: a state-changing portal request without the token is 419 (the test environment normally skips the check, so it is switched on here)', function (): void {
    [, , $key] = tgWorld();
    app()->detectEnvironment(fn () => 'local');
    $this->withHeaders(['Origin' => PortalClient::ORIGIN, 'Accept' => 'application/json'])
        ->post('/api/v1/portal/code/request', ['key' => $key, 'email' => 'ana@client.example.test'])
        ->assertStatus(419);
});

it('sends the code only to the stored address, however the typed address is spelled; a lookalike gets nothing', function (): void {
    [, $c, $key] = tgWorld();
    Mail::fake();

    $spellings = ['ANA@client.example.test', "  ana@client.example.test\t", 'ａna@client.example.test', 'Ana@Client.Example.TEST'];
    foreach ($spellings as $i => $typed) {
        Cache::flush();
        $c->requestCode($key, $typed)->assertStatus(202);
    }
    Mail::assertSent(ClientCodeMail::class, 4);
    Mail::assertSent(ClientCodeMail::class, fn (ClientCodeMail $m) => $m->to[0]['address'] === 'Ana@Client.example.test');
    Mail::assertNotSent(ClientCodeMail::class, fn (ClientCodeMail $m) => $m->hasTo('ＡNA@client.example.test') || $m->hasTo('ANA@client.example.test'));

    Cache::flush();
    foreach (['anа@client.example.test', 'ana@client.example.test,evil@x.test', "ana@client.example.test\nbcc:evil@x.test", 'ana+x@client.example.test', 'ana@client.example.test.evil.test'] as $bad) {
        $c->requestCode($key, $bad)->assertStatus(202);
    }
    Mail::assertSent(ClientCodeMail::class, 4); // still four: not one of the tricks sent anything
});

it('canary: a hostile name and a code appear in no queue table, no failed job, and no audit row', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    Cache::flush();
    $canary = 'CANARY<script>alert(1)</script>Zq';
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => $canary, 'email' => 'ana@client.example.test'])->assertCreated()
        ->assertJsonPath('data.attributes.name', $canary); // stored and returned as plain text; the screen renders text
    $c = new PortalClient(PortalFixtures::current());
    Auth::guard('web')->logout();
    $c->signIn(PortalClient::keyOf($w['brand']), 'ana@client.example.test')->assertOk();
    $code = (string) $c->lastCode();

    foreach (['jobs', 'failed_jobs', 'audit_logs'] as $table) {
        $dump = json_encode(DB::table($table)->get());
        expect($dump)->not->toContain('CANARY');
        expect($dump)->not->toContain('ana@client.example.test');
        expect($dump)->not->toContain($code);
    }
});

it('a staff address added as a client person works as a client only', function (): void {
    [$w, $c, $key] = tgWorld();
    $person = PortalFixtures::person($w['brand'], 'Staff Twin', $w['staff']->email);
    $c->signIn($key, $w['staff']->email)->assertOk();
    $c->get('me')->assertOk()->assertJsonPath('data.id', $person->ulid);
    expect(ClientPerson::query()->withoutGlobalScopes()->whereKey($person->id)->exists())->toBeTrue();
    // The same browser holds no main session: the agency API still says unauthenticated.
    $this->withHeaders(['Origin' => 'https://app.example.test'])->getJson('/api/v1/me')->assertStatus(401);
});
