<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Mail\ClientInvitationMail;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientPersonInviter;
use App\Modules\Portal\Services\ClientAccessViolation;
use App\Modules\Portal\Services\ClientPeopleService;
use App\Modules\Portal\Services\ClientTeamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Pennant\Feature;
use Tests\Support\Pl6x2World;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.2 Team (rulings 2 to 5 of 2026-12-06): a client person invites a colleague of the same brand, the inviter is recorded, the team list
 * shows name, e-mail address and state to people of that brand only, the day limits and the 25-person cap hold, the agency sees "added by client"
 * and can remove or delete such a person. Every "cannot" has a positive control next to it.
 */

const NEW_ADDR = 'newcomer@client.example.test';

function team(PortalClient $who, string $name = 'Nina Newcomer', string $email = NEW_ADDR)
{
    return $who->post('team/invitations', ['name' => $name, 'email' => $email]);
}

/** @param array<string, mixed> $w */
function listUrl(array $w): string
{
    return QuestionnaireWorld::url($w, 'client-access');
}

it('flag off: Team answers the one fixed 404 for read and write, writes nothing and sends nothing', function (): void {
    $w = Pl6x2World::build(flag: false);
    Mail::fake();
    $fixed = $w['anna']->get('team')->assertStatus(404)->getContent();
    expect(team($w['anna'])->assertStatus(404)->getContent())->toBe($fixed)
        ->and(DB::table('client_person_inviters')->count())->toBe(0)
        ->and(ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', NEW_ADDR)->exists())->toBeFalse();
    Mail::assertNothingSent();

    // positive control: the same calls work once the flag is on
    Feature::activate(ClientOnboardingEnabled::NAME);
    $w['anna']->get('team')->assertOk();
    team($w['anna'])->assertStatus(201);
});

it('a signed-out caller gets 401 on both routes', function (): void {
    $w = Pl6x2World::build();
    $nobody = new PortalClient(PortalFixtures::current());
    $nobody->get('team')->assertStatus(401);
    team($nobody)->assertStatus(401);
    $w['anna']->get('team')->assertOk();
});

it('invites a colleague: person invited, inviter recorded, one mail to the address, same sign-in, audit with ids only', function (): void {
    $w = Pl6x2World::build();
    Mail::fake();
    $res = team($w['anna'])->assertStatus(201);
    expect($res->json('data.person.status'))->toBe('invited')->and($res->json('data.person.added_by_client'))->toBeTrue();

    $new = Pl6x2World::person($w, NEW_ADDR);
    $anna = Pl6x2World::person($w, 'anna@client.example.test');
    $row = ClientPersonInviter::query()->withoutGlobalScopes()->where('client_person_id', $new->id)->firstOrFail();
    expect($row->invited_by_client_person_id)->toBe($anna->id)->and($new->added_by_user_id)->toBeNull()->and($new->agency_id)->toBe($w['agency']->id);

    Mail::assertSent(ClientInvitationMail::class, 1);
    Mail::assertSent(ClientInvitationMail::class, fn ($m) => $m->hasTo(NEW_ADDR));

    $audit = AuditLog::query()->where('action', 'client_team.person_added')->firstOrFail();
    $blob = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);
    expect($blob)->toContain($new->ulid)->toContain($anna->ulid)
        ->and(str_contains($blob, 'newcomer@'))->toBeFalse()
        ->and(str_contains($blob, 'Nina'))->toBeFalse();

    // the invited colleague signs in the same way as anyone
    $nina = new PortalClient(PortalFixtures::current());
    $nina->signIn(PortalClient::keyOf($w['brand']), NEW_ADDR)->assertOk();
});

it('the team list shows name, e-mail address and state to people of that brand only, never a removed person, never another brand', function (): void {
    $w = Pl6x2World::build();
    team($w['anna'])->assertStatus(201);
    $gone = PortalFixtures::person($w['brand'], 'Zed Gone', 'zed@client.example.test', 'removed');

    $list = $w['ben']->get('team')->assertOk()->json('data');
    $emails = array_column($list['people'], 'email');
    expect($emails)->toContain('anna@client.example.test')->toContain('ben@client.example.test')->toContain(NEW_ADDR);
    expect(array_intersect($emails, ['zed@client.example.test', Pl6x2World::CORA, Pl6x2World::DEV]))->toBe([]);
    $bens = array_values(array_filter($list['people'], fn ($p) => $p['email'] === 'ben@client.example.test'))[0];
    expect($bens['you'])->toBeTrue()->and($bens['status'])->toBeIn(['invited', 'active'])->and($list['max_people'])->toBe(25);
    expect(array_keys($bens))->toEqualCanonicalizing(['id', 'name', 'email', 'status', 'you', 'added_by_client']);

    // another brand's person sees only their own brand
    $other = array_column($w['cora']->get('team')->assertOk()->json('data.people'), 'email');
    expect($other)->toBe([Pl6x2World::CORA]);
    expect($gone->status)->toBe('removed');
});

it('an address already on this brand (listed, removed, or the inviter\'s own) gets ONE answer and nothing is written', function (): void {
    $w = Pl6x2World::build();
    PortalFixtures::person($w['brand'], 'Zed Gone', 'zed@client.example.test', 'removed');
    Mail::fake();
    $before = [ClientPerson::query()->withoutGlobalScopes()->count(), DB::table('client_person_inviters')->count()];

    $bodies = [];
    foreach (['ben@client.example.test', 'zed@client.example.test', 'ANNA@client.example.test'] as $addr) {
        $r = team($w['anna'], 'X Y', $addr)->assertStatus(422);
        expect($r->json('errors.0.code'))->toBe('team_cannot_add');
        $bodies[] = Arr::except($r->json('errors.0'), ['id']);   // `id` is the per-error request id
    }
    expect($bodies[0])->toBe($bodies[1])->and($bodies[1])->toBe($bodies[2]);
    expect([ClientPerson::query()->withoutGlobalScopes()->count(), DB::table('client_person_inviters')->count()])->toBe($before);
    Mail::assertNothingSent();
    team($w['anna'], 'Fresh', 'fresh@client.example.test')->assertStatus(201);
});

it('an address over the per-day limit across all brands is refused with the SAME answer as an address already listed (nothing says where else it is known)', function (): void {
    $w = Pl6x2World::build();
    config(['portal.team.invites_per_address_day' => 1]);
    team($w['cora'], 'Shared', NEW_ADDR)->assertStatus(201);          // brand B invites the address first
    $over = team($w['anna'], 'Shared', NEW_ADDR)->assertStatus(422);   // brand A: over the limit
    $listed = team($w['anna'], 'X', 'ben@client.example.test')->assertStatus(422);
    expect(Arr::except($over->json('errors.0'), ['id']))->toBe(Arr::except($listed->json('errors.0'), ['id']))
        ->and(Pl6x2World::person($w, 'ben@client.example.test')->id)->not->toBeNull()
        ->and(ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->where('email_normalized', NEW_ADDR)->exists())->toBeFalse();
});

it('limits: 10 a day per person, 20 per brand, 100 per agency, a cap of 25 people; the numbers are configuration', function (): void {
    expect(config('portal.team.invites_per_person_day'))->toBe(10)->and(config('portal.team.invites_per_brand_day'))->toBe(20)
        ->and(config('portal.team.invites_per_agency_day'))->toBe(100)->and(config('portal.team.invites_per_address_day'))->toBe(3)->and(config('portal.team.max_people'))->toBe(25);

    $w = Pl6x2World::build();
    config(['portal.team.invites_per_person_day' => 2]);
    team($w['anna'], 'A', 'a1@client.example.test')->assertStatus(201);
    team($w['anna'], 'A', 'a2@client.example.test')->assertStatus(201);
    team($w['anna'], 'A', 'a3@client.example.test')->assertStatus(429)->assertJsonPath('errors.0.code', 'team_too_many_invitations');
    team($w['ben'], 'B', 'b1@client.example.test')->assertStatus(201);      // positive control: another person of the brand is not held back

    config(['portal.team.invites_per_person_day' => 10, 'portal.team.invites_per_brand_day' => 3]);
    team($w['ben'], 'B', 'b2@client.example.test')->assertStatus(429)->assertJsonPath('errors.0.code', 'team_too_many_invitations');
    team($w['cora'], 'C', 'c1@client.example.test')->assertStatus(201);      // another brand is not held back

    config(['portal.team.invites_per_brand_day' => 20, 'portal.team.invites_per_agency_day' => 4]);   // 3 client-sent so far in this agency (a1, a2, b1) + cora's c1 = 4
    team($w['ben'], 'B', 'b3@client.example.test')->assertStatus(429);
});

it('the 25-person cap counts invited and active people, not removed ones, and the agency may add beyond it', function (): void {
    $w = Pl6x2World::build();
    config(['portal.team.max_people' => 3]);           // anna, ben + one more
    team($w['anna'], 'A', 'a1@client.example.test')->assertStatus(201);
    team($w['anna'], 'A', 'a2@client.example.test')->assertStatus(422)->assertJsonPath('errors.0.code', 'team_full');
    // a removed person does not count: remove the new one, then room again
    $a1 = Pl6x2World::person($w, 'a1@client.example.test');
    app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $a1);
    team($w['anna'], 'A', 'a2@client.example.test')->assertStatus(201);
    // the agency adds beyond the cap
    StrategyFixtures::call($w['admin'], 'POST', listUrl($w).'/people', ['name' => 'Agency Added', 'email' => 'agency-added@client.example.test'])->assertStatus(201);
    expect(ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->whereIn('status', ['invited', 'active'])->count())->toBe(4);
});

it('validation: an empty name or a bad address is team_invalid and writes nothing', function (): void {
    $w = Pl6x2World::build();
    team($w['anna'], '   ', 'ok@client.example.test')->assertStatus(422);
    team($w['anna'], 'Ok', 'not-an-address')->assertStatus(422)->assertJsonPath('errors.0.code', 'team_invalid');
    team($w['anna'], str_repeat('n', 161), 'ok@client.example.test')->assertStatus(422);
    expect(DB::table('client_person_inviters')->count())->toBe(0);
    team($w['anna'], 'Ok', 'ok@client.example.test')->assertStatus(201);
});

it('a person removed a moment ago can invite nobody (re-read under lock); an archived brand is the fixed 404', function (): void {
    $w = Pl6x2World::build();
    $anna = Pl6x2World::person($w, 'anna@client.example.test');
    $team = app(ClientTeamService::class);
    $team->invite($anna, 'Positive', 'positive@client.example.test');   // control: the live person can

    app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $anna);
    expect(fn () => $team->invite($anna->refresh(), 'Late', 'late@client.example.test'))->toThrow(ClientAccessViolation::class);
    expect(ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'late@client.example.test')->exists())->toBeFalse();

    $ben = Pl6x2World::person($w, 'ben@client.example.test');
    $w['brand']->delete();
    try {
        $team->invite($ben, 'Late', 'late2@client.example.test');
        $thrown = null;
    } catch (ClientAccessViolation $e) {
        $thrown = $e->status;
    }
    expect($thrown)->toBe(404);
});

it('the agency\'s own invitation counters are untouched by client invitations (and move when the agency adds)', function (): void {
    $w = Pl6x2World::build();
    $key = 'portal:invite:brand:'.$w['brand']->id;
    team($w['anna'])->assertStatus(201);
    expect(RateLimiter::attempts($key))->toBe(0);
    StrategyFixtures::call($w['admin'], 'POST', listUrl($w).'/people', ['name' => 'Agency Added', 'email' => 'agency-added@client.example.test'])->assertStatus(201);
    expect(RateLimiter::attempts($key))->toBe(1);
});

it('Client access: only a client-added person carries added_by_client and the inviter id (the row of everyone else is unchanged); flag off shows neither key', function (): void {
    $w = Pl6x2World::build();
    team($w['anna'])->assertStatus(201);
    StrategyFixtures::call($w['admin'], 'POST', listUrl($w).'/people', ['name' => 'Agency Added', 'email' => 'agency-added@client.example.test'])->assertStatus(201);
    $anna = Pl6x2World::person($w, 'anna@client.example.test');

    $rows = [];
    foreach (Pl6x2World::rows(StrategyFixtures::call($w['staff'], 'GET', listUrl($w))->assertOk(), 'data') as $r) {
        $rows[$r['attributes']['email']] = $r;
    }
    expect($rows[NEW_ADDR]['attributes']['added_by_client'])->toBeTrue()->and($rows[NEW_ADDR]['attributes']['invited_by'])->toBe($anna->ulid)
        ->and($rows['agency-added@client.example.test']['attributes'])->not->toHaveKey('added_by_client')->and($rows['agency-added@client.example.test']['attributes'])->not->toHaveKey('invited_by')
        ->and($rows['ben@client.example.test']['attributes'])->not->toHaveKey('added_by_client');

    Feature::deactivate(ClientOnboardingEnabled::NAME);
    $off = StrategyFixtures::call($w['staff'], 'GET', listUrl($w))->assertOk()->json('data');
    foreach ($off as $r) {
        expect($r['attributes'])->not->toHaveKey('added_by_client');
        expect($r['attributes'])->not->toHaveKey('invited_by');
    }
});

it('the agency can remove and delete a client-added person; deleting the inviter keeps the badge with no inviter; deleting the invitee removes the mark', function (): void {
    $w = Pl6x2World::build();
    team($w['anna'], 'N', NEW_ADDR)->assertStatus(201);
    team($w['anna'], 'M', 'm@client.example.test')->assertStatus(201);
    $n = Pl6x2World::person($w, NEW_ADDR);
    $m = Pl6x2World::person($w, 'm@client.example.test');
    $base = StrategyFixtures::call($w['admin'], 'GET', listUrl($w));

    // a manager can remove, not delete; staff can do neither (positive: the admin can)
    StrategyFixtures::call($w['staff'], 'DELETE', listUrl($w).'/people/'.$n->ulid.'/access')->assertStatus(403);
    app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['manager'], $n);
    expect($n->refresh()->status)->toBe('removed');
    StrategyFixtures::call($w['manager'], 'DELETE', listUrl($w).'/people/'.$n->ulid)->assertStatus(403);
    StrategyFixtures::call($w['admin'], 'DELETE', listUrl($w).'/people/'.$n->ulid)->assertStatus(204);
    expect(ClientPersonInviter::query()->withoutGlobalScopes()->where('client_person_id', $n->id)->exists())->toBeFalse();   // invitee gone: mark gone

    // the inviter is deleted: m keeps the badge, the inviter id is null
    $anna = Pl6x2World::person($w, 'anna@client.example.test');
    app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $anna);
    StrategyFixtures::call($w['admin'], 'DELETE', listUrl($w).'/people/'.$anna->ulid)->assertStatus(204);
    $row = array_values(array_filter(Pl6x2World::rows(StrategyFixtures::call($w['admin'], 'GET', listUrl($w)), 'data'), fn ($r) => $r['attributes']['email'] === 'm@client.example.test'))[0];
    expect($row['attributes']['added_by_client'])->toBeTrue()->and($row['attributes']['invited_by'])->toBeNull()
        ->and(ClientPersonInviter::query()->withoutGlobalScopes()->where('client_person_id', $m->id)->value('invited_by_client_person_id'))->toBeNull();
    expect($base->status())->toBe(200);
});

it('another agency\'s user and a person of another brand cannot touch this brand\'s client access (positive: the right admin can)', function (): void {
    $w = Pl6x2World::build();
    team($w['anna'])->assertStatus(201);
    $n = Pl6x2World::person($w, NEW_ADDR);
    StrategyFixtures::call($w['admin'], 'GET', listUrl($w))->assertOk();
    foreach (['GET' => listUrl($w), 'DELETE' => listUrl($w).'/people/'.$n->ulid.'/access'] as $method => $url) {
        expect(StrategyFixtures::call($w['otherAdmin'], $method, $url)->status())->toBeIn([403, 404]);
    }
    expect($n->refresh()->status)->toBe('invited');
    // Cora (other brand) invites: lands on HER brand only
    team($w['cora'], 'C', 'c@client.example.test')->assertStatus(201);
    expect(ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'c@client.example.test')->value('brand_id'))->toBe($w['otherBrand']->id);
});
