<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\ClientCodeIssued;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.1 S6 — the one way in: an email and a one-time code. Codes, limits, the same answer for everyone, remembered
 * browsers, "who am I", sign-out, remove access at once, sign-in history.
 */

/** @return array{0: array<string, mixed>, 1: PortalClient, 2: string, 3: ClientPerson} world, a browser, the brand's key, one listed person */
function psWorld(string $email = 'ana@client.example.test'): array
{
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    Cache::flush();
    PortalFixtures::current()->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Ana Client', 'email' => $email])->assertCreated();
    $person = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', $email)->firstOrFail();
    $client = new PortalClient(PortalFixtures::current());

    return [$w, $client, PortalClient::keyOf($w['brand']), $person];
}

// ───────────────────────────── the happy path ─────────────────────────────

it('signs in with an email and a code, remembers the browser for 30 days, answers who am I, and signs out', function (): void {
    [$w, $c, $key, $person] = psWorld();

    $c->get('csrf-cookie')->assertNoContent();
    $before = $c->cookie;
    $idsBefore = DB::table('portal_sessions')->pluck('id')->all();
    expect($idsBefore)->toHaveCount(1);
    $c->get('me')->assertStatus(401);

    $c->requestCode($key, 'Ana@Client.Example.test ')->assertStatus(202)->assertExactJson(['data' => ['status' => 'ok']]);
    expect($c->codes)->toHaveCount(1)->and($c->lastCode())->toMatch('/^[0-9]{6}$/');
    $res = $c->verify($key, 'ana@client.example.test', $c->lastCode())->assertOk();
    $res->assertJsonPath('data.id', $person->ulid)->assertJsonPath('data.attributes.status', 'active')->assertJsonPath('data.attributes.brand_name', $w['brand']->name)->assertJsonPath('data.attributes.portal_key', $key);

    expect($c->cookie)->not->toBe($before);
    $idsAfter = DB::table('portal_sessions')->pluck('id')->all();
    expect($idsAfter)->toHaveCount(1)->and($idsAfter[0])->not->toBe($idsBefore[0]); // a new session id at sign-in, the old row is gone
    $c->get('me')->assertOk()->assertJsonPath('data.id', $person->ulid);

    $device = (array) DB::table('client_devices')->where('client_person_id', $person->id)->sole();
    expect($device['revoked_at'])->toBeNull();
    expect(abs(strtotime((string) $device['expires_at']) - (time() + 30 * 86400)))->toBeLessThan(120);
    expect(array_keys($device))->not->toContain('ip');
    expect(array_keys($device))->not->toContain('user_agent');
    expect(ClientPerson::query()->withoutGlobalScopes()->findOrFail($person->id)->activated_at)->not->toBeNull();

    $c->post('sign-out')->assertNoContent();
    $c->get('me')->assertStatus(401);
    expect(DB::table('client_devices')->where('client_person_id', $person->id)->value('revoke_reason'))->toBe('sign_out');
});

it('writes the sign-in history as ids only: no email, no name, no code in any audit row', function (): void {
    [$w, $c, $key, $person] = psWorld('zed.unique@client.example.test');
    $c->signIn($key, 'zed.unique@client.example.test')->assertOk();
    $code = $c->lastCode();
    $c->post('sign-out')->assertNoContent();
    $c->verify($key, 'zed.unique@client.example.test', '000000')->assertStatus(422);

    $rows = AuditLog::query()->whereIn('action', ['client_person.signed_in', 'client_person.signed_out', 'client_person.sign_in_failed'])->get();
    expect($rows->pluck('action')->map->value->sort()->values()->all())->toBe(['client_person.sign_in_failed', 'client_person.signed_in', 'client_person.signed_out']);
    $dump = json_encode(DB::table('audit_logs')->get()->all());
    expect($dump)->not->toContain('zed.unique');
    expect($dump)->not->toContain('Ana Client');
    expect($dump)->not->toContain('"'.$code.'"');
    $in = $rows->firstOrFail(fn ($r): bool => $r->action->value === 'client_person.signed_in');
    expect($in->actor_type)->toBe('client_person');
    expect($in->actor_id)->toBe($person->id);
    expect(array_keys($in->after ?? []))->toBe(['client_person', 'brand', 'method', 'device']);
});

// ───────────────────────────── codes ─────────────────────────────

it('stores only a keyed hash of the code, and the hash depends on the server key', function (): void {
    [$w, $c, $key, $person] = psWorld();
    $c->requestCode($key, 'ana@client.example.test')->assertStatus(202);
    $code = $c->lastCode();
    $row = (array) DB::table('client_login_codes')->sole();
    expect($row['code_hmac'])->toMatch('/^[0-9a-f]{64}$/');
    expect(json_encode($row))->not->toContain('"'.$code.'"');
    expect(abs(strtotime((string) $row['expires_at']) - (time() + 600)))->toBeLessThan(30);

    config(['portal.code.hmac_key' => 'a-different-server-key']);
    $c->verify($key, 'ana@client.example.test', $code)->assertStatus(422);
});

it('is single use: the same code twice, the second is refused and does not start a session', function (): void {
    [$w, $c, $key] = psWorld();
    $c->requestCode($key, 'ana@client.example.test');
    $code = $c->lastCode();
    $c->verify($key, 'ana@client.example.test', $code)->assertOk();
    $other = new PortalClient(PortalFixtures::current());
    $other->verify($key, 'ana@client.example.test', $code)->assertStatus(422);
    $other->get('me')->assertStatus(401);
    expect(DB::table('client_devices')->count())->toBe(1);
});

it('a new code replaces the previous one', function (): void {
    [$w, $c, $key] = psWorld();
    $c->requestCode($key, 'ana@client.example.test');
    $old = $c->lastCode();
    $c->requestCode($key, 'ana@client.example.test');
    $new = $c->lastCode();
    expect(DB::table('client_login_codes')->whereNull('voided_at')->count())->toBe(1);
    if ($old !== $new) {
        $c->verify($key, 'ana@client.example.test', $old)->assertStatus(422);
    }
    $c->verify($key, 'ana@client.example.test', $new)->assertOk();
});

it('dies after 5 wrong tries, even for the right code afterwards', function (): void {
    [$w, $c, $key] = psWorld();
    $c->requestCode($key, 'ana@client.example.test');
    $right = $c->lastCode();
    $wrong = $right === '123456' ? '654321' : '123456';
    for ($i = 0; $i < 5; $i++) {
        $c->verify($key, 'ana@client.example.test', $wrong)->assertStatus(422);
    }
    $c->verify($key, 'ana@client.example.test', $right)->assertStatus(422);
    expect(DB::table('client_login_codes')->whereNull('consumed_at')->whereNull('voided_at')->count())->toBe(0)
        ->and(DB::table('client_devices')->count())->toBe(0);
    $failures = AuditLog::query()->where('action', 'client_person.sign_in_failed')->get()->map(fn ($r) => ($r->after ?? [])['failure'] ?? null)->all();
    expect($failures)->toBe(['wrong_code', 'wrong_code', 'wrong_code', 'wrong_code', 'too_many_attempts', 'expired_code']);
});

it('refuses a code after 10 minutes', function (): void {
    [$w, $c, $key] = psWorld();
    $c->requestCode($key, 'ana@client.example.test');
    $this->travel(11)->minutes();
    $c->verify($key, 'ana@client.example.test', $c->lastCode())->assertStatus(422);
    $this->travelBack();
});

it('refuses anything that is not six digits without touching the attempt counter wrongly', function (): void {
    [$w, $c, $key] = psWorld();
    $c->requestCode($key, 'ana@client.example.test');
    foreach (['', 'abcdef', '12345', '1234567', '12 456', "12345\n"] as $bad) {
        $c->post('code/verify', ['key' => $key, 'email' => 'ana@client.example.test', 'code' => $bad])->assertStatus(in_array($bad, [''], true) ? 422 : 422);
    }
    $c->verify($key, 'ana@client.example.test', $c->lastCode())->assertStatus(422); // 6 wrong tries in total: dead
});

// ───────────────────────────── the same answer for everyone ─────────────────────────────

it('answers a code request the same for a listed address, an unlisted one, an unknown portal address, a removed person and the flag off', function (): void {
    [$w, $c, $key, $person] = psWorld();
    $removed = PortalFixtures::person($w['brand'], 'Gone', 'gone@client.example.test', 'removed');
    $answers = [];
    $answers['listed'] = $c->requestCode($key, 'ana@client.example.test');
    $answers['unlisted'] = $c->requestCode($key, 'nobody@client.example.test');
    $answers['unknown key'] = $c->requestCode('zzzzzzzzzzzzzzzz', 'ana@client.example.test');
    $answers['malformed key'] = $c->requestCode('x', 'ana@client.example.test');
    $answers['malformed email'] = $c->requestCode($key, 'not an email');
    $answers['removed'] = $c->requestCode($key, 'gone@client.example.test');
    Feature::deactivate(PortalEnabled::NAME);
    $answers['flag off'] = $c->requestCode($key, 'ana@client.example.test');

    foreach ($answers as $label => $r) {
        expect($r->getStatusCode())->toBe(202, $label)->and($r->getContent())->toBe($answers['listed']->getContent(), $label);
    }
    expect($c->codes)->toHaveCount(1); // mail only for the listed one
    expect(AuditLog::query()->where('action', 'like', 'client_person.sign_in%')->count())->toBe(0);
    unset($removed);
});

it('answers a code check the same for every failure: one 422, one body', function (): void {
    [$w, $c, $key, $person] = psWorld();
    PortalFixtures::person($w['brand'], 'Gone', 'gone@client.example.test', 'removed');
    $c->requestCode($key, 'ana@client.example.test');
    $right = $c->lastCode();
    $wrong = $right === '111111' ? '222222' : '111111';
    $bodies = [
        'wrong code' => $c->verify($key, 'ana@client.example.test', $wrong),
        'unlisted' => $c->verify($key, 'nobody@client.example.test', $right),
        'unknown key' => $c->verify('zzzzzzzzzzzzzzzz', 'ana@client.example.test', $right),
        'removed' => $c->verify($key, 'gone@client.example.test', $right),
    ];
    Feature::deactivate(PortalEnabled::NAME);
    $bodies['flag off'] = $c->verify($key, 'ana@client.example.test', $right);
    foreach ($bodies as $label => $r) {
        expect($r->getStatusCode())->toBe(422, $label)->and(json_encode($r->json('errors.0.code')))->toBe('"portal.code_invalid"', $label)
            ->and($r->json('errors.0.title') ?? $r->json('errors.0.detail'))->toBe($bodies['wrong code']->json('errors.0.title') ?? $bodies['wrong code']->json('errors.0.detail'), $label);
    }
});

it('takes at least the same minimum time for a listed and an unlisted address', function (): void {
    [$w, $c, $key] = psWorld();
    config(['portal.code.min_response_ms' => 150]);
    foreach (['ana@client.example.test', 'nobody@client.example.test'] as $email) {
        $t = hrtime(true);
        $c->requestCode($key, $email)->assertStatus(202);
        expect((hrtime(true) - $t) / 1e6)->toBeGreaterThan(149.0);
        $t = hrtime(true);
        $c->verify($key, $email, '000000')->assertStatus(422);
        expect((hrtime(true) - $t) / 1e6)->toBeGreaterThan(149.0);
    }
});

it('never lets the code event be queued, serialised or dumped with its code', function (): void {
    $event = new ClientCodeIssued(7, '424242');
    expect(fn () => serialize($event))->toThrow(LogicException::class)
        ->and(print_r($event, true))->not->toContain('424242')
        ->and(json_encode($event))->not->toContain('424242');
});

// ───────────────────────────── limits and locks ─────────────────────────────

it('limits code requests per address (3 in 10 minutes), the same for an unlisted address', function (): void {
    [$w, $c, $key] = psWorld();
    foreach (['ana@client.example.test', 'nobody@client.example.test'] as $email) {
        for ($i = 0; $i < 3; $i++) {
            $c->requestCode($key, $email)->assertStatus(202);
        }
        $c->requestCode($key, $email)->assertStatus(429)->assertJsonPath('errors.0.code', 'portal.too_many_requests');
    }
});

it('limits code requests per IP (30 an hour) across addresses', function (): void {
    [$w, $c, $key] = psWorld();
    for ($i = 0; $i < 30; $i++) {
        $c->requestCode($key, "p{$i}@client.example.test")->assertStatus(202);
    }
    $c->requestCode($key, 'p99@client.example.test')->assertStatus(429);
});

it('limits code checks per address (10 in 10 minutes), right code included', function (): void {
    [$w, $c, $key] = psWorld();
    $c->requestCode($key, 'ana@client.example.test');
    $right = $c->lastCode();
    for ($i = 0; $i < 10; $i++) {
        $c->verify($key, 'ana@client.example.test', $i < 4 ? '000000' : '000001');
    }
    $c->verify($key, 'ana@client.example.test', $right)->assertStatus(422);
    expect(DB::table('client_devices')->count())->toBe(0);
});

it('R2: ten wrong guesses in an hour do not lock the person: a fresh correct code signs in', function (): void {
    [$w, $c, $key, $person] = psWorld();
    config(['portal.code.limits.verify_per_email' => ['max' => 1000, 'minutes' => 10], 'portal.code.limits.request_per_email' => ['max' => 1000, 'minutes' => 10], 'portal.code.limits.request_per_email_day' => ['max' => 1000, 'minutes' => 10]]);
    for ($i = 0; $i < 12; $i++) {
        $c->requestCode($key, 'ana@client.example.test');
        $c->verify($key, 'ana@client.example.test', $c->lastCode() === '000000' ? '000001' : '000000');
    }
    expect(AuditLog::query()->where('action', 'client_person.sign_in_failed')->count())->toBe(12);
    $codes = count($c->codes);
    $c->requestCode($key, 'ana@client.example.test')->assertStatus(202);
    expect($c->codes)->toHaveCount($codes + 1);
    $c->verify($key, 'ana@client.example.test', (string) end($c->codes))->assertOk();
    expect(DB::table('client_devices')->count())->toBe(1);
});

it('R1: 300 requests for invented addresses do not stop a listed person getting a code', function (): void {
    [$w, $c, $key] = psWorld();
    config(['portal.code.limits.request_per_ip' => ['max' => 100000, 'minutes' => 60]]);
    for ($i = 0; $i < 305; $i++) {
        $c->requestCode($key, 'nobody'.$i.'@client.example.test')->assertStatus(202);
    }
    $before = count($c->codes);
    $c->requestCode($key, 'ana@client.example.test')->assertStatus(202);
    expect($c->codes)->toHaveCount($before + 1);
});

it('R1: reaching the per-portal limit with listed addresses answers like any other request and sends no mail', function (): void {
    [$w, $c, $key] = psWorld();
    config(['portal.code.limits.request_per_portal' => ['max' => 2, 'minutes' => 60]]);
    foreach (['ana2', 'ana3'] as $n) {
        PortalFixtures::current()->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Person '.$n, 'email' => $n.'@client.example.test'])->assertCreated();
    }
    $c = new PortalClient(PortalFixtures::current());
    Auth::guard('web')->logout();
    $first = $c->requestCode($key, 'ana@client.example.test');
    $second = $c->requestCode($key, 'ana2@client.example.test');
    expect(count($c->codes))->toBe(2);
    $over = $c->requestCode($key, 'ana3@client.example.test');
    $unknown = $c->requestCode($key, 'nobody@client.example.test');
    expect($over->status())->toBe($first->status())->and($over->status())->toBe($unknown->status())
        ->and($over->getContent())->toBe($unknown->getContent())->and($over->getContent())->toBe($second->getContent())
        ->and(count($c->codes))->toBe(2);
});

// ───────────────────────────── remembered browser, remove access ─────────────────────────────

it('remembers the browser for 30 days and not beyond', function (): void {
    [$w, $c, $key] = psWorld();
    $c->signIn($key, 'ana@client.example.test')->assertOk();
    $this->travel(29)->days();
    $c->get('me')->assertOk();
    $this->travel(2)->days();
    $c->get('me')->assertStatus(401);
    $this->travelBack();
});

it('remove access ends the session at once, on the very next request, and the person cannot come back until restored', function (): void {
    [$w, $c, $key, $person] = psWorld();
    $c->signIn($key, 'ana@client.example.test')->assertOk();
    $c->get('me')->assertOk();

    $this->actingAs($w['admin'], 'web')->deleteJson(PortalFixtures::url($w['agency'], $w['brand'], "people/{$person->ulid}/access"))->assertOk();
    $c->get('me')->assertStatus(401);
    $c->requestCode($key, 'ana@client.example.test')->assertStatus(202);
    expect($c->codes)->toHaveCount(1); // only the sign-in code; nothing after removal
    $c->verify($key, 'ana@client.example.test', (string) end($c->codes))->assertStatus(422);

    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], "people/{$person->ulid}/restore"))->assertOk();
    $c->signIn($key, 'ana@client.example.test')->assertOk();
    $c->get('me')->assertOk();
});

it('checks the device on every request: a revoked device, an archived brand, a suspended agency and the flag off all answer 401', function (): void {
    [$w, $c, $key, $person] = psWorld();
    $c->signIn($key, 'ana@client.example.test')->assertOk();

    DB::table('client_devices')->where('client_person_id', $person->id)->update(['revoked_at' => now()]);
    $c->get('me')->assertStatus(401);
    DB::table('client_devices')->where('client_person_id', $person->id)->update(['revoked_at' => null]);

    $c2 = new PortalClient(PortalFixtures::current());
    Cache::flush();
    $c2->signIn($key, 'ana@client.example.test')->assertOk();
    $c2->get('me')->assertOk();
    Feature::deactivate(PortalEnabled::NAME);
    $c2->get('me')->assertStatus(401);
    Feature::activate(PortalEnabled::NAME);

    $c3 = new PortalClient(PortalFixtures::current());
    Cache::flush();
    $c3->signIn($key, 'ana@client.example.test')->assertOk();
    $w['brand']->delete();
    $c3->get('me')->assertStatus(401);
    $w['brand']->restore();

    $c4 = new PortalClient(PortalFixtures::current());
    Cache::flush();
    $c4->signIn($key, 'ana@client.example.test')->assertOk();
    DB::table('agencies')->where('id', $w['agency']->id)->update(['suspended_at' => now()]);
    $c4->get('me')->assertStatus(401);
});

it('signing in from a second browser makes a second device and signing out of one leaves the other', function (): void {
    [$w, $a, $key, $person] = psWorld();
    $b = new PortalClient(PortalFixtures::current());
    $a->signIn($key, 'ana@client.example.test')->assertOk();
    $b->signIn($key, 'ana@client.example.test')->assertOk();
    expect(DB::table('client_devices')->where('client_person_id', $person->id)->count())->toBe(2);
    $a->post('sign-out')->assertNoContent();
    $a->get('me')->assertStatus(401);
    $b->get('me')->assertOk();
});

// ───────────────────────────── separate people ─────────────────────────────

it('the same address on two brands is two people: a code for one brand signs in nothing on the other', function (): void {
    [$w, $c, $key, $person] = psWorld();
    $sibling = Brand::factory()->forAgency($w['agency']->id)->createOne();
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $sibling, 'people'), ['name' => 'Ana Two', 'email' => 'ana@client.example.test'])->assertCreated();
    $keyB = PortalClient::keyOf($sibling);
    expect($keyB)->not->toBe($key);

    $c->requestCode($key, 'ana@client.example.test');
    $codeA = $c->lastCode();
    $c->verify($keyB, 'ana@client.example.test', $codeA)->assertStatus(422);
    $c->verify($key, 'ana@client.example.test', $codeA)->assertOk()->assertJsonPath('data.id', $person->ulid);
    expect(ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'ana@client.example.test')->count())->toBe(2);
});

it('an address that is also an agency user is unrelated: signing in as the person gives no agency session', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Same', 'email' => $w['staff']->email])->assertCreated();
    $c = new PortalClient(PortalFixtures::current());
    $c->signIn(PortalClient::keyOf($w['brand']), $w['staff']->email)->assertOk();
    $c->get('me')->assertOk()->assertJsonPath('data.type', 'client_people');
    expect($w['staff']->refresh()->last_login_at)->toBeNull();
});

// ───────────────────────────── gaps found by the break-reverts ─────────────────────────────

it('refuses the right code on a code that already used its 5 tries, even if nothing voided it', function (): void {
    [$w, $c, $key] = psWorld();
    $c->requestCode($key, 'ana@client.example.test');
    DB::table('client_login_codes')->update(['attempts' => 5]);
    $c->verify($key, 'ana@client.example.test', $c->lastCode())->assertStatus(422);
    expect(DB::table('client_devices')->count())->toBe(0);
});

it('limits code checks per address even when the code itself has tries left', function (): void {
    [$w, $c, $key] = psWorld();
    config(['portal.code.max_wrong_attempts' => 1000]);
    $c->requestCode($key, 'ana@client.example.test');
    $right = $c->lastCode();
    $wrong = $right === '000000' ? '000001' : '000000';
    for ($i = 0; $i < 10; $i++) {
        $c->verify($key, 'ana@client.example.test', $wrong)->assertStatus(422);
    }
    $c->verify($key, 'ana@client.example.test', $right)->assertStatus(422);
    expect(DB::table('client_devices')->count())->toBe(0);
});

it('answers 401 for a person whose row says removed or erased even if their device was never revoked', function (): void {
    [$w, $c, $key, $person] = psWorld();
    $c->signIn($key, 'ana@client.example.test')->assertOk();
    DB::table('client_people')->where('id', $person->id)->update(['status' => 'removed']);
    $c->get('me')->assertStatus(401);

    DB::table('client_people')->where('id', $person->id)->update(['status' => 'active']);
    Cache::flush();
    $c2 = new PortalClient(PortalFixtures::current());
    $c2->signIn($key, 'ana@client.example.test')->assertOk();
    DB::table('client_people')->where('id', $person->id)->update(['erased_at' => now()]);
    $c2->get('me')->assertStatus(401);
});
