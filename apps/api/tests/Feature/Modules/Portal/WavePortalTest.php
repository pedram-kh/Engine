<?php

declare(strict_types=1);

use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Services\ClientSharingService;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalWorld;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * PL-4.2 S4: what the brand's people may read. Field lists are EXACT (an allow-list: a new field breaks these tests until it is decided),
 * and a marker canary proves nothing internal gets through.
 */

/** @return list<string> */
function portalPaths(array $w): array
{
    $wv = $w['wave']->ulid;
    $sk = $w['sk'];
    $paths = ['waves', "waves/{$wv}", "waves/{$wv}/usps", "waves/{$wv}/markets/{$sk}/personas", "waves/{$wv}/markets/{$sk}/matrix", "waves/{$wv}/markets/{$sk}/concepts", "waves/{$wv}/markets/{$sk}/creators", "waves/{$wv}/markets/{$w['nor']}/creators"];
    $creators = $w['anna']->get("waves/{$wv}/markets/{$sk}/creators")->json('data');
    foreach ($creators as $creator) {
        foreach ($creator['scripts'] as $script) {
            $paths[] = "waves/{$wv}/markets/{$sk}/creators/{$creator['id']}/scripts/{$script['id']}";
        }
    }

    return $paths;
}

/** @return list<string> */
function keysOf(array $a): array
{
    $k = array_keys($a);
    sort($k);

    return $k;
}

it('answers every route with exactly the decided fields', function (): void {
    $w = PortalWorld::build();
    $a = $w['anna'];
    $wv = $w['wave']->ulid;
    $sk = $w['sk'];

    $home = $a->get('waves')->assertOk()->json('data.0');
    expect(keysOf($home))->toBe(['id', 'markets', 'name', 'shared_at'])->and(keysOf($home['markets'][0]))->toBe(['code', 'id', 'name']);

    $header = $a->get("waves/{$wv}")->assertOk()->json('data');
    expect(keysOf($header))->toBe(['id', 'markets', 'name', 'usps'])
        ->and(keysOf($header['usps']))->toBe(['approved', 'count', 'decision', 'shared'])
        ->and(keysOf($header['markets'][0]))->toBe(['code', 'id', 'name', 'sections'])
        ->and(keysOf($header['markets'][0]['sections'][0]))->toBe(['approved', 'count', 'decision', 'section', 'shared'])
        ->and(array_column($header['markets'][0]['sections'], 'section'))->toBe(['personas', 'matrix', 'concepts', 'creators', 'scripts']);

    $sections = [$a->get("waves/{$wv}/usps")->json(), $a->get("waves/{$wv}/markets/{$sk}/personas")->json(), $a->get("waves/{$wv}/markets/{$sk}/matrix")->json()];
    foreach ($sections as $section) {
        expect(keysOf($section))->toBe(['data', 'meta'])->and(keysOf($section['meta']))->toBe(['answer', 'comments', 'history'])->and(keysOf($section['meta']['comments']))->toBe(['open', 'resolved']);
    }

    $usps = $a->get("waves/{$wv}/usps")->assertOk()->json('data');
    expect(keysOf($usps))->toBe(['audience_title', 'usps'])->and(keysOf($usps['usps'][0]))->toBe(['color_key', 'explainer', 'id', 'position', 'title']);

    $concept = $a->get("waves/{$wv}/markets/{$sk}/concepts")->assertOk()->json('data.0');
    expect(keysOf($concept))->toBe(['angle', 'answer', 'changed_since_approval', 'comments', 'copy', 'cta', 'decided_at', 'format_visual', 'funnel_note', 'funnel_stage', 'history', 'hook', 'id', 'images', 'key_points', 'links', 'number', 'persona', 'primary_message', 'status', 'title', 'updated', 'usps'])
        ->and(keysOf($concept['images'][0]))->toBe(['has_thumbnail', 'id'])
        ->and(keysOf($concept['comments']))->toBe(['open', 'resolved'])
        ->and(keysOf($concept['links'][0]))->toBe(['domain', 'title', 'url']);

    $creator = $a->get("waves/{$wv}/markets/{$sk}/creators")->assertOk()->json('data.0');
    expect(keysOf($creator))->toBe(['age', 'answer', 'categories', 'comments', 'country_code', 'decision', 'example_links', 'has_photo', 'history', 'id', 'name', 'persona', 'primary_language', 'region', 'scripts', 'slot_code', 'verified'])
        ->and(keysOf($creator['example_links'][0]))->toBe(['domain', 'url'])
        ->and(keysOf($creator['scripts'][0]))->toBe(['answer', 'comments', 'decision', 'id', 'number', 'sent_at', 'version']);

    $script = $a->get("waves/{$wv}/markets/{$sk}/creators/{$creator['id']}/scripts/{$creator['scripts'][0]['id']}")->assertOk()->json('data');
    expect(keysOf($script))->toBe(['answer', 'brief', 'comments', 'concept', 'creator_name', 'decision', 'history', 'hooks', 'id', 'languages', 'lines', 'number', 'sent_at', 'version'])
        ->and(keysOf($script['brief']))->toBe(['angle', 'duration_seconds', 'persona', 'setting', 'usps'])
        ->and(keysOf($script['hooks'][0]))->toBe(['audio', 'images', 'letter', 'overlay', 'ref', 'shot_type', 'visual_description'])
        ->and(keysOf($script['lines'][0]))->toBe(['broll', 'cta', 'images', 'number', 'ref', 'shot_type', 'texts', 'visual_description'])
        ->and(keysOf($script['lines'][0]['broll'][0]))->toBe(['code', 'description', 'shot_type']);
});

it('never lets a marker through: notes, drafts, hypotheses, rationales, decisions, hidden creators and concepts, other brands and agencies', function (): void {
    $w = PortalWorld::build();
    $body = '';
    foreach (portalPaths($w) as $path) {
        $body .= $w['anna']->get($path)->assertOk()->getContent();
    }
    expect(strlen($body))->toBeGreaterThan(5000);
    foreach (Pl42WalkSeeder::CANARY as $marker) {
        expect($body)->not->toContain($marker);
    }
    foreach (['hypothesis', 'rationale', 'creative_angle', 'copy_seed', 'client_name', 'date_of_birth', 'email', 'bio', 'handle', 'storage_key', 'note', 'comment', 'product', 'payoff', 'agency_id', 'brand_id'] as $forbidden) {
        expect($body)->not->toContain('"'.$forbidden.'"');
    }
});

it('shows only what is ticked and put forward: creators, concepts, the latest sent copy of each script', function (): void {
    $w = PortalWorld::build();
    $a = $w['anna'];
    $wv = $w['wave']->ulid;

    $creators = $a->get("waves/{$wv}/markets/{$w['sk']}/creators")->json('data');
    expect(array_column($creators, 'name'))->toBe(['Lucia Horváthová', 'Martin Kováč']); // not Katarína, Tomáš or the hidden one
    expect($creators[0]['age'])->toBe(29)->and($creators[0]['example_links'])->toHaveCount(3); // the http link is dropped, max 3

    $concepts = $a->get("waves/{$wv}/markets/{$w['sk']}/concepts")->json('data');
    expect(array_column($concepts, 'title'))->toBe(['One Order, No Drama', 'The Fair Price Feast', 'Half-written idea']);

    // Lucia's script 1 shows the SENT copy, not the draft edited since; Martin's script 1 shows version 2 (the one sent for him).
    $lucia = $creators[0]['scripts'];
    expect(array_column($lucia, 'number'))->toBe([1, 2]); // the archived third one is gone
    $martin = $creators[1]['scripts'];
    expect($martin)->toHaveCount(2)->and($martin[0]['version'])->toBe(2)->and($martin[0]['decision'])->toBeNull(); // script 3 was never sent and is not shown; script 2 is the fix-5 walk script
});

it('answers the same 404 for unshared, unticked, foreign, other-brand, other-agency and missing ids', function (): void {
    $w = PortalWorld::build();
    $a = $w['anna'];
    $wv = $w['wave']->ulid;
    $sk = $w['sk'];
    $creator = $a->get("waves/{$wv}/markets/{$sk}/creators")->json('data.0');
    $tomas = PortalWorld::slot($w['wave'], 'Tomáš Baláž');
    $hidden = DB::table('wave_creators')->where('wave_id', $w['wave']->id)->whereIn('creator_id', DB::table('creators')->where('display_name', Pl42WalkSeeder::HIDDEN_CREATOR)->select('id'))->value('ulid');
    $snacks = Wave::query()->withoutGlobalScopes()->where('name', 'Snacks Wave')->firstOrFail();
    $other = Wave::query()->withoutGlobalScopes()->where('name', 'Other Agency Wave')->firstOrFail();
    $martinThird = WaveScript::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->where('number', 3)->whereNull('archived_at')->firstOrFail();
    $neverSent = DB::table('wave_scripts')->where('wave_id', $w['wave']->id)->whereNull('archived_at')->whereNotIn('id', DB::table('wave_script_versions')->select('script_id'))->value('ulid');
    $archived = DB::table('wave_scripts')->where('wave_id', $w['wave']->id)->whereNotNull('archived_at')->value('ulid');
    $nobody = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    $paths = [
        "waves/{$wv}/markets/{$w['nor']}/concepts",                    // not shared
        "waves/{$wv}/markets/{$w['nor']}/creators/{$creator['id']}/scripts/{$creator['scripts'][0]['id']}", // another market
        "waves/{$wv}/markets/{$sk}/creators/{$hidden}/scripts/{$neverSent}",
        "waves/{$wv}/markets/{$sk}/creators/{$creator['id']}/scripts/{$neverSent}", // never sent
        "waves/{$wv}/markets/{$sk}/creators/{$creator['id']}/scripts/{$archived}",  // archived
        "waves/{$wv}/markets/{$sk}/creators/{$creator['id']}/scripts/{$martinThird->ulid}", // not hers
        "waves/{$wv}/markets/{$sk}/creators/{$tomas->ulid}/scripts/{$creator['scripts'][0]['id']}", // a slot key is not a tick key
        "waves/{$snacks->ulid}", "waves/{$snacks->ulid}/usps", // another brand of the same agency
        "waves/{$other->ulid}", "waves/{$other->ulid}/usps",   // another agency
        "waves/{$nobody}", "waves/{$nobody}/usps", 'waves/not-a-ulid/usps',
        "waves/{$wv}/markets/{$nobody}/personas", "waves/{$wv}/markets/{$sk}/creators/{$nobody}/scripts/{$nobody}",
    ];
    $bodies = [];
    foreach ($paths as $path) {
        $r = $a->get($path);
        $bodies[$path] = [$r->getStatusCode(), $r->getContent()];
    }
    $expected = $bodies[$paths[0]];
    expect($expected[0])->toBe(404);
    foreach ($bodies as $path => $got) {
        expect($got)->toBe($expected, $path);
    }
});

it('stops showing a section the moment it is switched off, and a creator or concept the moment it is unticked or removed', function (): void {
    $w = PortalWorld::build();
    $a = $w['anna'];
    $wv = $w['wave']->ulid;
    $sk = $w['sk'];
    $svc = app(ClientSharingService::class);

    $svc->setSection($w['brand'], $w['wave'], $w['admin'], ShareSection::Concepts, $sk, false);
    $a->get("waves/{$wv}/markets/{$sk}/concepts")->assertNotFound();
    $sections = array_column($a->get("waves/{$wv}")->json('data.markets.0.sections'), null, 'section');
    expect($sections['concepts']['shared'])->toBeFalse()->and($sections['concepts']['count'])->toBeNull();

    $creator = $a->get("waves/{$wv}/markets/{$sk}/creators")->json('data.1'); // Martin
    $svc->setCreator($w['brand'], $w['wave'], $w['admin'], PortalWorld::slot($w['wave'], 'Martin Kováč')->ulid, false);
    $a->get("waves/{$wv}/markets/{$sk}/creators/{$creator['id']}/scripts/{$creator['scripts'][0]['id']}")->assertNotFound();
    expect(array_column($a->get("waves/{$wv}/markets/{$sk}/creators")->json('data'), 'name'))->toBe(['Lucia Horváthová']);

    // Archiving a script removes it at once.
    $lucia = $a->get("waves/{$wv}/markets/{$sk}/creators")->json('data.0');
    $second = $lucia['scripts'][1]['id'];
    WaveScript::query()->withoutGlobalScopes()->where('ulid', $second)->update(['wave_creator_id' => null, 'archived_at' => now()]);
    $a->get("waves/{$wv}/markets/{$sk}/creators/{$lucia['id']}/scripts/{$second}")->assertNotFound();
    expect($a->get("waves/{$wv}/markets/{$sk}/creators")->json('data.0.scripts'))->toHaveCount(1);
});

it('shows a person of the same brand the same, and a person of another brand only their own wave', function (): void {
    $w = PortalWorld::build();
    $ben = new PortalClient(PortalFixtures::current());
    $ben->signIn($w['key'], Pl42WalkSeeder::BEN)->assertOk();
    app('auth')->forgetGuards();
    expect($ben->get('waves')->json())->toBe($w['anna']->get('waves')->json());

    $snacks = Wave::query()->withoutGlobalScopes()->where('name', 'Snacks Wave')->firstOrFail();
    $dora = new PortalClient(PortalFixtures::current());
    $dora->signIn(PortalClient::keyOf(Brand::query()->findOrFail($snacks->brand_id)), Pl42WalkSeeder::DORA)->assertOk();
    app('auth')->forgetGuards();
    expect(array_column($dora->get('waves')->json('data'), 'name'))->toBe(['Snacks Wave']);
    $dora->get("waves/{$w['wave']->ulid}/usps")->assertNotFound();
});

it('has no portal route that needs a client session to be skipped: signed-out is 401 on every data route', function (): void {
    $w = PortalWorld::build(false);
    $guest = new PortalClient(PortalFixtures::current());
    foreach (portalPathsFor($w) as $path) {
        $guest->get($path)->assertUnauthorized();
    }
});

/** @return list<string> */
function portalPathsFor(array $w): array
{
    $wv = $w['wave']->ulid;

    return ['waves', "waves/{$wv}", "waves/{$wv}/usps", "waves/{$wv}/markets/{$w['sk']}/concepts"];
}

it('shows nothing empty to the client: an empty hook is dropped (letters kept), a language with no text anywhere is dropped, a blank row is not sent', function (): void {
    $w = PortalWorld::build();
    $a = $w['anna'];
    $body = function (string $market, string $name, int $number) use ($a, $w): array {
        $base = "waves/{$w['wave']->ulid}/markets/{$market}/creators";
        $creator = current(array_filter((array) $a->get($base)->json('data'), static fn (array $c): bool => $c['name'] === $name));
        $script = current(array_filter($creator['scripts'], static fn (array $s): bool => $s['number'] === $number));

        return $a->get("{$base}/{$creator['id']}/scripts/{$script['id']}")->assertOk()->json('data');
    };

    // Martin's script 2 was sent with an empty hook B and not a word of Hungarian.
    $two = $body($w['sk'], 'Martin Kováč', 2);
    expect($two['languages'])->toBe(['en', 'sk'])
        ->and(array_column($two['hooks'], 'letter'))->toBe(['A', 'C'])
        ->and(array_keys($two['hooks'][0]['audio']))->toBe(['en', 'sk'])
        ->and(array_keys($two['lines'][0]['texts']))->toBe(['en', 'sk'])
        ->and($two['lines'][0]['broll'])->toBe([])      // a B-roll with no description is not sent
        ->and($two['hooks'][1]['visual_description'])->toBeNull();

    // Lucia's script 2 (a newer sent version) has text in all three languages and every field filled: nothing is taken away.
    $three = $body($w['sk'], 'Lucia Horváthová', 2);
    expect($three['languages'])->toBe(['en', 'sk', 'hu'])
        ->and($three['hooks'])->toHaveCount(1)
        ->and(array_keys($three['hooks'][0]['overlay']))->toBe(['en', 'sk', 'hu'])
        ->and($three['lines'][0]['broll'])->toHaveCount(1);
});
