<?php

declare(strict_types=1);

use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\BrandClientFile;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use App\Modules\Waves\Models\WaveMarket;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Support\Pl6x2World;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.2 Home read (`GET portal/home`): one payload with what needs the signed-in person. Every "cannot" has a positive control next to it.
 */

/** @param array<string, mixed> $w */
function homeOf($who): array
{
    return $who->get('home')->assertOk()->json('data');
}

it('flag off: the fixed 404; signed out: 401; flag on: 200 with exactly these keys (positive control)', function (): void {
    $off = Pl6x2World::build(flag: false);
    $nobody = new PortalClient(PortalFixtures::current());
    $nobody->get('home')->assertStatus(401);   // the sign-in check comes first, flag or not
    $fixed = $off['anna']->get('home')->assertStatus(404)->getContent();
    expect($fixed)->toBe($off['anna']->get('files')->assertStatus(404)->getContent());

    Feature::activate(ClientOnboardingEnabled::NAME);
    expect(array_keys(homeOf($off['anna'])))->toEqualCanonicalizing(['questionnaire', 'waves', 'awaiting_total', 'requests', 'kickoff_url']);
    expect(array_keys(homeOf($off['anna'])['questionnaire']))->toEqualCanonicalizing(['state', 'answered', 'total', 'submitted_at']);
    $nobody->get('home')->assertStatus(401);
});

it('questionnaire state: unsent for a brand that was not sent, open with the answered count, then submitted', function (): void {
    $w = Pl6x2World::build();
    expect(homeOf($w['cora'])['questionnaire'])->toMatchArray(['state' => 'unsent', 'answered' => 0, 'submitted_at' => null]);
    expect(homeOf($w['anna'])['questionnaire']['state'])->toBe('unsent');
    QuestionnaireWorld::send($w)->assertOk();
    $open = homeOf($w['anna'])['questionnaire'];
    expect($open['state'])->toBe('open')->and($open['answered'])->toBe(0)->and($open['total'])->toBeGreaterThan(0);

    $q = collect(QuestionnaireDefinition::questions())->first(fn ($x) => $x->required && $x->kind !== 'file');
    QuestionnaireWorld::answer($w['anna'], $q->key, QuestionnaireWorld::valueFor($q))->assertOk();
    expect(homeOf($w['ben'])['questionnaire']['answered'])->toBe(1);   // a colleague sees the shared count

    QuestionnaireWorld::fillRequired($w, $w['anna']);
    $w['anna']->post('questionnaire/submit')->assertOk();
    $done = homeOf($w['anna'])['questionnaire'];
    expect($done['state'])->toBe('submitted')->and($done['submitted_at'])->not->toBeNull();
});

it('awaiting: each wave carries how many items wait for an answer; changes requested and approved are not awaiting; an answer lowers it', function (): void {
    $w = Pl6x2World::build();
    $before = homeOf($w['anna']);
    expect($before['awaiting_total'])->toBe(7)->and(   // the walk world: 1 concept, the visible creators and scripts without an answer (pinned on purpose)
        $before['awaiting_total'])->toBe(array_sum(array_column($before['waves'], 'awaiting')));

    $wv = $w['wave']->ulid;
    $awaiting = collect();
    foreach (['SK', 'NOR'] as $code) {
        $m = WaveMarket::withoutGlobalScopes()->where('wave_id', $w['wave']->id)->where('code', $code)->value('ulid');
        $res = $w['anna']->get("waves/{$wv}/markets/{$m}/concepts");   // a market whose concepts are not shared is the fixed 404: nothing to count there
        foreach ($res->status() === 200 ? $res->json('data') : [] as $c) {
            if ($c['status'] === 'awaiting') {
                $awaiting->push(['market' => $m] + $c);
            }
        }
    }
    expect($awaiting->count())->toBeGreaterThan(0);
    $first = $awaiting[0];
    $w['anna']->post("waves/{$wv}/markets/{$first['market']}/concepts/{$first['id']}/answer", ['status' => 'changes_requested', 'copy' => $first['copy'], 'reason' => 'Shorter', 'request_id' => (string) Str::uuid()])->assertOk();
    expect(homeOf($w['anna'])['awaiting_total'])->toBe($before['awaiting_total'] - 1);   // changes requested is decided, not awaiting
    $w['anna']->post("waves/{$wv}/markets/{$first['market']}/concepts/{$first['id']}/answer", ['status' => 'approved', 'copy' => $first['copy'], 'request_id' => (string) Str::uuid()])->assertOk();
    expect(homeOf($w['anna'])['awaiting_total'])->toBe($before['awaiting_total'] - 1);   // approved: still not awaiting
});

it('a section the agency stopped sharing counts for nothing (the concept that waited no longer counts); the rest stays', function (): void {
    $w = Pl6x2World::build();
    $before = homeOf($w['anna'])['awaiting_total'];
    $sk = WaveMarket::withoutGlobalScopes()->where('wave_id', $w['wave']->id)->where('code', 'SK')->value('ulid');
    $url = "waves/{$w['wave']->ulid}/markets/{$sk}/concepts";
    $w['anna']->get($url)->assertOk();
    DB::table('wave_client_shares')->where('wave_id', $w['wave']->id)->where('section', 'concepts')->delete();
    $w['anna']->get($url)->assertStatus(404);
    expect(homeOf($w['anna'])['awaiting_total'])->toBe($before - 1);
});

it('the wave list is the Strategy tab\'s list plus the awaiting count (nothing else added, nothing removed)', function (): void {
    $w = Pl6x2World::build();
    $today = $w['anna']->get('waves')->assertOk()->json('data');
    $home = homeOf($w['anna'])['waves'];
    expect($home)->toHaveCount(count($today))->and(count($today))->toBeGreaterThan(0);
    foreach ($home as $i => $row) {
        expect(array_keys($row))->toEqualCanonicalizing([...array_keys($today[$i]), 'awaiting'])->and(Arr::except($row, ['awaiting']))->toBe($today[$i]);
    }
});

it('open file requests of THEIR brand only: open ones, newest state; withdrawn and fulfilled are gone; another brand sees none (positive: it sees its own)', function (): void {
    $w = Pl6x2World::build();
    $open = StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => 'Logo files'])->assertStatus(201)->json('data.id');
    $gone = StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => 'Old one'])->json('data.id');
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, "file-requests/{$gone}/withdraw"))->assertOk();

    $mine = homeOf($w['anna'])['requests'];
    expect(array_column($mine, 'id'))->toBe([$open])->and(array_keys($mine[0]))->toEqualCanonicalizing(['id', 'title', 'requested_at']);
    expect(homeOf($w['cora'])['requests'])->toBe([]);
    $other = StrategyFixtures::call($w['admin'], 'POST', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['otherBrand']->ulid}/file-requests", ['title' => 'Cora only'])->assertStatus(201)->json('data.id');
    expect(array_column(homeOf($w['cora'])['requests'], 'id'))->toBe([$other])->and(array_column(homeOf($w['anna'])['requests'], 'id'))->toBe([$open]);
});

it('the kick-off link: null until the agency saves one; https only (a stored http link is never returned)', function (): void {
    $w = Pl6x2World::build();
    expect(homeOf($w['anna'])['kickoff_url'])->toBeNull();
    StrategyFixtures::call($w['manager'], 'PUT', QuestionnaireWorld::url($w, 'client-settings/booking-link'), ['booking_url' => 'https://cal.example.test/kick'])->assertOk();
    expect(homeOf($w['anna'])['kickoff_url'])->toBe('https://cal.example.test/kick');
    DB::table('brand_client_settings')->where('brand_id', $w['brand']->id)->update(['booking_url' => 'http://cal.example.test/kick']);
    expect(homeOf($w['anna'])['kickoff_url'])->toBeNull();
});

it('leaks nothing: no canary marker, no other brand, no agency person or address, no file or footage key (positive: the allowed content is there)', function (): void {
    $w = Pl6x2World::build();
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => 'Logo files'])->assertStatus(201);
    $up = (string) $w['anna']->post('files/uploads', ['name' => 'a.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    expect($up)->not->toBe('')->and(BrandClientFile::query()->withoutGlobalScopes()->count())->toBe(0);

    $json = json_encode(homeOf($w['anna']), JSON_THROW_ON_ERROR);
    expect($json)->toContain('Logo files')->and($json)->toContain('Scripts Wave 1');
    foreach (array_merge(Pl42WalkSeeder::CANARY, [Pl32WalkSeeder::ADMIN_EMAIL, Pl32WalkSeeder::MANAGER_EMAIL, Pl32WalkSeeder::STAFF_EMAIL, 'Second Brand', 'Foreign Brand', 'footage', 'object_key', 'a.pdf', 'ben@client', 'anna@client', '.pdf']) as $needle) {
        expect(str_contains($json, $needle))->toBeFalse("Home leaked {$needle}");
    }
});
