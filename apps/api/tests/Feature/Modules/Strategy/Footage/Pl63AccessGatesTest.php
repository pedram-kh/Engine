<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\WaveCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Pennant\Events\FeatureRetrieved;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures as F;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.3 gates G1, G6, G7, G8: who can reach a clip and who is never given a link; the flag off closes every route; a normal campaign
 * does not know the feature exists; the old draft form is closed for a wave creator only.
 */

/** A world with one filled, submitted creator and her first clip. @return array<string, mixed> */
function submittedWorld(): array
{
    $w = F::sent();
    F::fillAndSubmit($w);
    $slot = F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk()->json('data.slots.0');

    return $w + ['firstSlot' => $slot['id'], 'firstClip' => $slot['clip']['id']];
}

it('G1: another creator can never start, read, send parts of, finish, abort or submit this creator\'s footage, and is never given a link', function (): void {
    $w = submittedWorld();
    $other = Creator::factory()->approved()->create();
    $otherUser = $other->user()->firstOrFail();
    $calls = $w['store']->calls;

    $probes = [
        ['getJson', F::creatorUrl($w), []],
        ['postJson', F::creatorUrl($w, "/slots/{$w['firstSlot']}/uploads"), ['size' => 100, 'mime' => 'video/mp4']],
        ['putJson', F::creatorUrl($w, "/slots/{$w['firstSlot']}/said"), ['text' => 'x']],
        ['getJson', F::creatorUrl($w, "/uploads/{$w['firstClip']}"), []],
        ['postJson', F::creatorUrl($w, "/uploads/{$w['firstClip']}/parts"), ['numbers' => [1]]],
        ['postJson', F::creatorUrl($w, "/uploads/{$w['firstClip']}/complete"), []],
        ['deleteJson', F::creatorUrl($w, "/uploads/{$w['firstClip']}"), []],
        ['postJson', F::creatorUrl($w, '/submit'), []],
    ];
    foreach ($probes as [$method, $url, $body]) {
        $r = F::as($otherUser)->{$method}($url, $body);
        expect($r->getStatusCode())->toBe(404, "$method $url")
            ->and($r->getContent())->not->toContain(FakeFootageStorage::CANARY)->and($r->getContent())->not->toContain($w['firstClip']);
    }
    // No storage call at all was made on her behalf.
    expect($w['store']->calls)->toBe($calls);
});

it('G1: a creator\'s own clip id under ANOTHER assignment of hers is a 404 too (the clip is found through the slot, never by its id alone)', function (): void {
    $w = submittedWorld();
    $elsewhere = Campaign::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    $second = CreatorFixtures::assign($elsewhere, $w['creator'], AssignmentStatus::Contracted);
    $r = F::as($w['user'])->getJson("/api/v1/creators/me/assignments/{$second->ulid}/footage/uploads/{$w['firstClip']}");
    expect($r->getStatusCode())->toBe(404);
});

it('G1: another agency, a person who is nobody here, and a signed-out caller can never read, approve, play or download, and never receive a link', function (): void {
    $w = submittedWorld();
    $calls = $w['store']->calls;
    $urls = [
        ['getJson', F::agencyUrl($w)],
        ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/play")],
        ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/download")],
        ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/approve")],
        ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/refilm")],
    ];
    $strangers = ['another agency' => $w['otherAdmin'], 'a creator' => $w['user'], 'an unrelated user' => User::factory()->create()];
    foreach ($strangers as $who => $user) {
        foreach ($urls as [$method, $url]) {
            $r = F::as($user)->{$method}($url, ['note' => 'x']);
            expect($r->getStatusCode())->toBeIn([401, 403, 404], "$who $method $url")
                ->and($r->getContent())->not->toContain(FakeFootageStorage::CANARY);
        }
    }
    foreach ($urls as [$method, $url]) {
        Pl62Fixtures::allFlags();
        auth()->forgetGuards();
        $r = Pl61Current::test()->{$method}($url, ['note' => 'x']);
        expect($r->getStatusCode())->toBe(401, "signed out $method $url")->and($r->getContent())->not->toContain(FakeFootageStorage::CANARY);
    }
    expect($w['store']->calls)->toBe($calls)
        ->and(DB::table('audit_logs')->where('action', 'handoff.footage_clip_downloaded')->count())->toBe(0);
});

it('G1: a staff member of the SAME agency may look and review (the daily work), a link is minted only by the two POST routes', function (): void {
    $w = submittedWorld();
    $get = F::as($w['staff'])->getJson(F::agencyUrl($w))->assertOk();
    expect($get->getContent())->not->toContain(FakeFootageStorage::CANARY)->and($get->getContent())->not->toContain('X-Amz');
    $play = F::as($w['staff'])->postJson(F::agencyUrl($w, "/clips/{$w['firstClip']}/play"))->assertOk();
    expect($play->getContent())->toContain(FakeFootageStorage::CANARY);
});

it('G6: with the hand-off flag off every footage route is a 404 not_found, creator and agency', function (): void {
    $w = submittedWorld();
    $clip = $w['firstClip'];
    $slot = $w['firstSlot'];
    $creator = [
        ['getJson', F::creatorUrl($w)], ['postJson', F::creatorUrl($w, "/slots/{$slot}/uploads")], ['putJson', F::creatorUrl($w, "/slots/{$slot}/said")],
        ['getJson', F::creatorUrl($w, "/uploads/{$clip}")], ['postJson', F::creatorUrl($w, "/uploads/{$clip}/parts")],
        ['postJson', F::creatorUrl($w, "/uploads/{$clip}/complete")], ['deleteJson', F::creatorUrl($w, "/uploads/{$clip}")], ['postJson', F::creatorUrl($w, '/submit')],
    ];
    foreach ($creator as [$method, $url]) {
        Pl62Fixtures::allFlags();
        Feature::deactivate(HandoffEnabled::NAME);
        $r = Pl61Current::test()->actingAs($w['user'])->{$method}($url, ['size' => 1, 'numbers' => [1], 'text' => 'x']);
        expect($r->getStatusCode())->toBe(404, "$method $url")->and($r->json('errors.0.code'))->toBe('not_found');
    }
    $agency = [
        ['getJson', F::agencyUrl($w)], ['postJson', F::agencyUrl($w, "/clips/{$clip}/play")], ['postJson', F::agencyUrl($w, "/clips/{$clip}/download")],
        ['postJson', F::agencyUrl($w, "/clips/{$clip}/approve")], ['postJson', F::agencyUrl($w, "/clips/{$clip}/refilm")],
    ];
    foreach ($agency as [$method, $url]) {
        Pl62Fixtures::allFlags();
        Feature::deactivate(HandoffEnabled::NAME);
        $r = Pl61Current::test()->actingAs($w['admin'])->{$method}($url, ['note' => 'x']);
        expect($r->getStatusCode())->toBe(404, "$method $url")->and($r->json('errors.0.code'))->toBe('not_found');
    }
});

it('G5: a NORMAL campaign makes no Pennant read of the hand-off flag and no query to a footage table, with every flag on', function (): void {
    $w = CreatorFixtures::world();
    Pl62Fixtures::allFlags();
    $normal = Campaign::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    $creator = CreatorFixtures::invitee($normal, AssignmentStatus::Contracted);
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $normal->id)->firstOrFail();

    $read = new ArrayObject;
    $sql = new ArrayObject;
    Event::listen(FeatureRetrieved::class, static function (FeatureRetrieved $e) use ($read): void {
        $read->append($e->feature);
    });
    DB::listen(static function ($q) use ($sql): void {
        $sql->append($q->sql);
    });

    $user = User::query()->findOrFail($creator->user_id);
    $base = "/api/v1/creators/me/assignments/{$assignment->ulid}";
    // The three draft routes get bodies that pass their own validation, so the request reaches the place where the wave check sits.
    $bodies = [2 => ['mime_type' => 'video/mp4', 'declared_bytes' => 100], 3 => ['upload_id' => 'x'], 4 => ['caption' => 'x', 'links' => [['url' => 'https://example.com/v']]]];
    foreach (['/api/v1/creators/me/assignments', $base, $base.'/drafts/media/init', $base.'/drafts/media/complete', $base.'/drafts'] as $i => $url) {
        Pl62Fixtures::allFlags();
        $read->exchangeArray([]);
        $sql->exchangeArray([]);
        $test = Pl61Current::test()->actingAs($user);
        $i < 2 ? $test->getJson($url)->assertOk() : $test->postJson($url, $bodies[$i]);
        expect(in_array(HandoffEnabled::NAME, $read->getArrayCopy(), true))->toBeFalse($url);
        $touch = array_filter($sql->getArrayCopy(), static fn (string $s): bool => preg_match('/(from|into|update) "(footage_\w+|handoff_\w+)"/', $s) === 1);
        expect($touch)->toBe([], $url);
    }
});

it('G7: the old draft form (init, complete, submit) is refused for a creator of a wave campaign with the flag on, and unchanged for a normal one', function (): void {
    $w = F::sent();
    $base = "/api/v1/creators/me/assignments/{$w['assignment']->ulid}";
    foreach (['/drafts/media/init' => ['mime_type' => 'video/mp4', 'declared_bytes' => 100], '/drafts/media/complete' => ['upload_id' => 'x'], '/drafts' => ['caption' => 'x', 'links' => [['url' => 'https://example.com/v']]]] as $suffix => $body) {
        $r = F::as($w['user'])->postJson($base.$suffix, $body);
        expect($r->getStatusCode())->toBe(422, $suffix)->and($r->json('errors.0.code'))->toBe('assignment.draft_not_for_wave');
    }

    // The same call for a creator of a normal campaign is not refused for being a wave one (it is judged on its own terms).
    $normal = Campaign::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    $c = CreatorFixtures::invitee($normal, AssignmentStatus::Contracted);
    $a = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $normal->id)->firstOrFail();
    foreach (['/drafts/media/init', '/drafts/media/complete'] as $suffix) {
        $r = F::as(User::query()->findOrFail($c->user_id))->postJson("/api/v1/creators/me/assignments/{$a->ulid}{$suffix}", ['mime_type' => 'video/mp4', 'declared_bytes' => 100, 'upload_id' => 'x']);
        expect($r->json('errors.0.code'))->not->toBe('assignment.draft_not_for_wave', $suffix);
    }
});

it('no signed link is ever written to the log, the audit table, a notification or a stored row', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.json_encode($e->context);
    });
    $w = submittedWorld();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$w['firstClip']}/play"))->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$w['firstClip']}/download"))->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$w['firstClip']}/refilm"), ['note' => 'Please film it brighter.'])->assertOk();

    foreach (['audit_logs', 'notifications', 'footage_clips', 'footage_slots', 'footage_submissions', 'push_deliveries'] as $table) {
        if (! Schema::hasTable($table)) {
            continue;
        }
        $dump = json_encode(DB::table($table)->get());
        expect($dump)->not->toContain(FakeFootageStorage::CANARY)->and($dump)->not->toContain('X-Amz-Signature');
    }
    expect(implode("\n", $logged))->not->toContain(FakeFootageStorage::CANARY)->and(implode("\n", $logged))->not->toContain('X-Amz-Signature');
});

it('G1: a member of the SAME agency whose invitation was never accepted has no role: the review ability is false for her, every route refuses her, and no link is made', function (): void {
    $w = submittedWorld();
    $calls = $w['store']->calls;
    $pending = $w['staff'];
    AgencyMembership::query()->where('user_id', $pending->id)->where('agency_id', $w['agency']->id)->update(['accepted_at' => null]);

    app(TenancyContext::class)->runAs($w['agency']->id, function () use ($pending): void {
        expect(Gate::forUser($pending)->allows('reviewFootage', WaveCreator::class))->toBeFalse();
    });
    app(TenancyContext::class)->runAs($w['agency']->id, function () use ($w): void {
        expect(Gate::forUser($w['admin'])->allows('reviewFootage', WaveCreator::class))->toBeTrue()
            ->and(Gate::forUser($w['staff'])->allows('reviewFootage', WaveCreator::class))->toBeFalse();   // (still pending here)
    });

    foreach ([['getJson', F::agencyUrl($w)], ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/play")], ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/approve")]] as [$method, $url]) {
        $r = F::as($pending)->{$method}($url, []);
        expect($r->getStatusCode())->toBeIn([401, 403, 404], "$method $url")->and($r->getContent())->not->toContain(FakeFootageStorage::CANARY);
    }
    expect($w['store']->calls)->toBe($calls);
});

it('G1 (row 0.2): a client person with a real portal session is refused on every footage route, creator side and agency side, play and download included, with the same answer as a signed-out caller and no link', function (): void {
    $w = submittedWorld();
    $calls = $w['store']->calls;
    $probes = [
        // creator side: all eight
        ['getJson', F::creatorUrl($w), []],
        ['postJson', F::creatorUrl($w, "/slots/{$w['firstSlot']}/uploads"), ['size' => 100, 'mime' => 'video/mp4']],
        ['putJson', F::creatorUrl($w, "/slots/{$w['firstSlot']}/said"), ['text' => 'x']],
        ['getJson', F::creatorUrl($w, "/uploads/{$w['firstClip']}"), []],
        ['postJson', F::creatorUrl($w, "/uploads/{$w['firstClip']}/parts"), ['numbers' => [1]]],
        ['postJson', F::creatorUrl($w, "/uploads/{$w['firstClip']}/complete"), []],
        ['deleteJson', F::creatorUrl($w, "/uploads/{$w['firstClip']}"), []],
        ['postJson', F::creatorUrl($w, '/submit'), []],
        // agency side: the five, the two link makers among them
        ['getJson', F::agencyUrl($w), []],
        ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/play"), []],
        ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/download"), []],
        ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/approve"), []],
        ['postJson', F::agencyUrl($w, "/clips/{$w['firstClip']}/refilm"), ['note' => 'x']],
    ];
    expect($probes)->toHaveCount(13);

    // The signed-out answers first, from a browser that holds nothing.
    /** @var array<int, array{0: int, 1: string}> $signedOut */
    $signedOut = [];
    foreach ($probes as $i => [$method, $url, $body]) {
        auth()->forgetGuards();
        $r = Pl61Current::test()->{$method}($url, $body);
        $signedOut[$i] = [$r->getStatusCode(), $r->getContent()];
        expect($signedOut[$i][0])->toBe(401);
    }

    // Now a client person of the SAME brand, invited by the agency admin, who signed in through the portal: a real session,
    // proven by the portal itself accepting it.
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Ana Client', 'email' => 'ana@client.example.test'])->assertCreated();
    $portal = new PortalClient(PortalFixtures::current());
    auth()->forgetGuards();
    $portal->signIn(PortalClient::keyOf($w['brand']), 'ana@client.example.test')->assertOk();
    $cookie = (string) $portal->cookie;
    expect($cookie)->not->toBe('')->and($portal->get('me')->getStatusCode())->toBe(200);
    foreach ($probes as $i => [$method, $url, $body]) {
        auth()->forgetGuards();
        $r = $this->withHeaders(['Origin' => PortalClient::ORIGIN])->withUnencryptedCookie('catalyst_portal_session', $cookie)->{$method}($url, $body);
        expect($r->getStatusCode())->toBe($signedOut[$i][0], "$method $url")
            ->and($r->getContent())->toBe($signedOut[$i][1], "$method $url")
            ->and($r->getContent())->not->toContain(FakeFootageStorage::CANARY)->and($r->getContent())->not->toContain('http');
    }
    expect($w['store']->calls)->toBe($calls)
        ->and(DB::table('audit_logs')->where('action', 'handoff.footage_clip_downloaded')->count())->toBe(0);
});
