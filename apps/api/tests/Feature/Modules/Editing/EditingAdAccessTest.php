<?php

declare(strict_types=1);

use App\Modules\Agencies\Services\MemberRemoval;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl61Current;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.2 step i (refusals) and the flag: every refusal is the same 404 (or 401 for a session that is not an agency one), each with a
 * positive control on the same call: an editor who does not hold the job, an editor of another agency, staff trying to upload, a
 * creator, a client person, a removed member. With `editing_enabled` off every PL-7.2 route is 404 before anything is read, no query
 * touches the new tables, and the pages the agency uses answer byte-identically (a wave with no job; a wave with ads).
 */

/**
 * The PL-7.2 calls of the editor on a job with one uploaded version and one open upload.
 *
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function pl72Calls(array $w, string $ad, string $upload, string $version): array
{
    return [
        'page' => ['GET', F::jobUrl($w, $w['job'], '/ads'), []],
        'start' => ['POST', F::url($w, "/ads/{$ad}/uploads"), ['size' => 5000, 'filename' => 'a.mp4', 'mime' => 'video/mp4']],
        'parts' => ['POST', F::url($w, "/ad-uploads/{$upload}/parts"), ['parts' => [1]]],
        'resume' => ['GET', F::url($w, "/ad-uploads/{$upload}"), []],
        'play' => ['POST', F::url($w, "/versions/{$version}/play"), []],
        'download' => ['POST', F::url($w, "/versions/{$version}/download"), []],
        'thumbnail' => ['POST', F::url($w, "/versions/{$version}/thumbnail"), ['size' => 100]],
        'deliverables' => ['GET', F::url($w, "/waves/{$w['wave']->ulid}/deliverables"), []],
    ];
}

/** @return array{0: string, 1: string, 2: string} an ad (second, empty), an open upload (first ad) and an uploaded version (third ad) */
function pl72Setup(array $w): array
{
    $ads = A::ads($w);
    $version = (string) A::upload($w, (string) $ads[2]['id'])->json('data.id');
    $upload = (string) A::start($w, (string) $ads[0]['id'], 5000)->json('data.upload');

    return [(string) $ads[1]['id'], $upload, $version];
}

/** @return TestResponse<Response> */
function pl72Call(User $u, array $call): TestResponse
{
    return F::as($u)->json($call[0], $call[1], $call[2]);
}

it('an editor who does not hold the job: 404 on every call; the job\'s editor gets through (control)', function (): void {
    $w = A::claimed();
    [$ad, $upload, $version] = pl72Setup($w);
    foreach (pl72Calls($w, $ad, $upload, $version) as $name => $call) {
        pl72Call($w['editor2'], $call)->assertNotFound()->assertJsonPath('errors.0.code', 'not_found');
    }
    F::as($w['editor2'])->postJson(F::jobUrl($w, $w['job'], '/submit'))->assertNotFound();
    F::as($w['editor2'])->postJson(F::url($w, "/ad-uploads/{$upload}/complete"))->assertNotFound();
    F::as($w['editor2'])->deleteJson(F::url($w, "/ad-uploads/{$upload}"))->assertNotFound();
    expect(A::version($upload)->status)->toBe('uploading');
    foreach (pl72Calls($w, $ad, $upload, $version) as $name => $call) {
        expect(pl72Call($w['editor'], $call)->status())->toBeIn([200, 201], $name);
    }
});

it('an editor and an admin of another agency: 404 by the real ulids, through their own agency; the owners get through (control)', function (): void {
    $a = A::claimed();
    [$ad, $upload, $version] = pl72Setup($a);
    $b = F::sent();
    foreach (['editor', 'admin'] as $who) {
        foreach (pl72Calls($a, $ad, $upload, $version) as $name => $call) {
            if ($name === 'deliverables') {
                continue;   // the wave is checked below
            }
            $call[1] = str_replace($a['agency']->ulid, $b['agency']->ulid, $call[1]);
            pl72Call($b[$who], $call)->assertNotFound();
        }
        F::as($b[$who])->getJson(F::url($b, "/waves/{$a['wave']->ulid}/deliverables"))->assertNotFound();
        // and through agency A's own address: not a member, refused before any editing code
        expect(F::as($b[$who])->getJson(F::jobUrl($a, $a['job'], '/ads'))->status())->toBeIn([403, 404]);
    }
    A::page($a)->assertOk();
    A::deliverables($a, $a['admin'])->assertOk();
});

it('staff (and admin, manager) cannot upload, finish, abort, submit or send a thumbnail; they read; the editor can (control)', function (): void {
    $w = A::claimed();
    [$ad, $upload, $version] = pl72Setup($w);
    foreach (['staff', 'manager', 'admin'] as $who) {
        A::start($w, $ad, 5000, [], $w[$who])->assertNotFound();
        F::as($w[$who])->postJson(F::url($w, "/ad-uploads/{$upload}/complete"))->assertNotFound();
        F::as($w[$who])->deleteJson(F::url($w, "/ad-uploads/{$upload}"))->assertNotFound();
        F::as($w[$who])->postJson(F::url($w, "/ad-uploads/{$upload}/parts"), ['parts' => [1]])->assertNotFound();
        A::submit($w, $w[$who])->assertNotFound();
        F::as($w[$who])->postJson(F::url($w, "/versions/{$version}/thumbnail"), ['size' => 100])->assertNotFound();
        A::page($w, $w[$who])->assertOk();
        F::as($w[$who])->postJson(F::url($w, "/versions/{$version}/play"))->assertOk();
    }
    expect(EditingAdVersion::query()->withoutGlobalScopes()->whereIn('status', EditingAdVersion::OPEN)->count())->toBe(1);
    A::start($w, $ad, 5000)->assertCreated();
});

it('a creator (the one who filmed it) is refused every call; the editor gets through (control)', function (): void {
    $w = A::claimed();
    [$ad, $upload, $version] = pl72Setup($w);
    foreach (pl72Calls($w, $ad, $upload, $version) as $name => $call) {
        expect(pl72Call($w['user'], $call)->status())->toBeIn([403, 404], $name);
        expect(pl72Call($w['editor'], $call)->status())->toBeIn([200, 201], $name);
    }
});

it('a client person (portal session) is refused every call as unauthenticated; the editor gets through (control)', function (): void {
    $w = A::claimed();
    [$ad, $upload, $version] = pl72Setup($w);
    $person = PortalFixtures::person($w['brand'], 'Client Person', 'client.person@client.example.test', 'active');
    // Controls first: signing a portal person in makes `web_portal` the test's default guard for the rest of the test.
    foreach (pl72Calls($w, $ad, $upload, $version) as $name => $call) {
        expect(pl72Call($w['editor'], $call)->status())->toBeIn([200, 201], $name);
    }
    F::allFlags();
    foreach (pl72Calls($w, $ad, $upload, $version) as $name => $call) {
        Pl61Current::test()->actingAs($person, 'web_portal')->json($call[0], $call[1], $call[2])->assertUnauthorized();
    }
});

it('a removed editor is refused every call; the files they uploaded stay, attributed to them; a remaining member gets through (control)', function (): void {
    $w = A::claimed();
    [$ad, $upload, $version] = pl72Setup($w);
    app(MemberRemoval::class)->remove($w['agency'], $w['admin'], $w['editor'], 'Removed in a test.');
    foreach (pl72Calls($w, $ad, $upload, $version) as $name => $call) {
        expect(pl72Call($w['editor'], $call)->status())->toBeIn([403, 404], $name);
    }
    // pl72Setup uploaded the version to the third ad
    $page = A::page($w, $w['manager'])->assertOk();
    expect($page->json('data.ads.2.current_version'))->toBe($version)->and($page->json('data.ads.2.versions.0.uploaded_by.id'))->toBe($w['editor']->ulid)
        ->and(A::version($version)->status)->toBe('uploaded');
});

it('flag off: the 13 PL-7.2 routes are 404 for every role with real ids, write nothing and read no ads table; on, they answer (control)', function (): void {
    $w = A::claimed();
    [$ad, $upload, $version] = pl72Setup($w);
    $ids = ['agency' => $w['agency']->ulid, 'job' => $w['job']->ulid, 'ad' => $ad, 'upload' => $upload, 'version' => $version, 'waveUlid' => $w['wave']->ulid];
    $routes = [];
    /** @var RoutingRoute $route */
    // PL-7.2's own routes by name (PL-7.3 adds ads.approve, ads.changes and versions.comments: EditingFlagOffTest covers all 47).
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();
        if (! preg_match('/^editing\.(jobs\.ads|jobs\.submit|ads\.uploads\.|versions\.(thumbnail|play|download)|waves\.deliverables)/', $name)) {
            continue;
        }
        $uri = '/'.preg_replace_callback('/\{(\w+)\}/', static fn (array $m): string => $ids[$m[1]], $route->uri());
        $routes[$name] = [(string) collect($route->methods())->reject(static fn (string $m): bool => $m === 'HEAD')->first(), $uri, ['size' => 100, 'parts' => [1], 'filename' => 'a.mp4', 'mime' => 'video/mp4']];
    }
    expect($routes)->toHaveCount(13);
    $before = [EditingAd::query()->withoutGlobalScopes()->get()->toJson(), EditingAdVersion::query()->withoutGlobalScopes()->get()->toJson(), A::store()->calls];

    Feature::deactivate(EditingEnabled::NAME);
    $sql = [];
    DB::listen(static function ($q) use (&$sql): void {
        $sql[] = (string) $q->sql;
    });
    foreach (['admin', 'manager', 'staff', 'editor'] as $who) {
        foreach ($routes as [$method, $uri, $body]) {
            Pl61Current::test()->actingAs($w[$who])->json($method, $uri, $body)->assertNotFound()->assertJsonPath('errors.0.code', 'not_found');
        }
    }
    expect(array_values(array_filter($sql, static fn (string $s): bool => (bool) preg_match('/editing_/', $s))))->toBe([])
        ->and([EditingAd::query()->withoutGlobalScopes()->get()->toJson(), EditingAdVersion::query()->withoutGlobalScopes()->get()->toJson(), A::store()->calls])->toBe($before);

    A::page($w)->assertOk();
    A::deliverables($w, $w['admin'])->assertOk();
});

it('flag on and off: the footage review, the board and the wave\'s creators answer the same but for the job\'s own word (staging walk C10), for a wave with no job and one with ads', function (string $world): void {
    if ($world === 'no_job') {
        $w = F::sent();
    } else {
        $w = A::claimed();
        A::uploadAll($w);
        A::submit($w)->assertOk();
    }
    $urls = [Pl63Fixtures::agencyUrl($w), "/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/board", CreatorFixtures::url($w)];
    $read = static function () use ($w, $urls): array {
        $out = [];
        foreach ($urls as $url) {
            $out[$url] = F::body(Pl61Current::test()->actingAs($w['admin'])->getJson($url)->assertOk());
        }

        return $out;
    };
    F::allFlags();
    $on = $read();
    F::allFlags();
    Feature::deactivate(EditingEnabled::NAME);
    $sql = [];
    DB::listen(static function ($q) use (&$sql): void {
        $sql[] = (string) $q->sql;
    });
    $off = $read();
    // PL-7.3 walk C5: with the flag on, the board card of a job in review carries the `ads` line (and only then); with it off the
    // board is the flag-on board without that key, byte for byte otherwise. The other two pages are identical as they were.
    $board = $urls[1];
    $onBoard = json_decode($on[$board], true, 512, JSON_THROW_ON_ERROR);
    $ads = array_map(static fn (array $c): mixed => $c['attributes']['ads'] ?? null, $onBoard['data']['cards']);
    expect($ads)->toBe($world === 'no_job' ? [null] : [['state' => 'in_review', 'approved' => 0, 'total' => 3]]);
    foreach ($onBoard['data']['cards'] as $i => $card) {
        unset($onBoard['data']['cards'][$i]['attributes']['ads']);
    }
    $word = '/,"editing":\[\{"job":"[0-9A-Z]{26}","script":"[0-9A-Z]{26}","script_number":1,"state":"in_review","editor":"[^"]+"\}\]/';
    expect(preg_match_all($word, $on[$urls[2]]))->toBe($world === 'no_job' ? 0 : 1);
    $same = $on;
    $same[$urls[2]] = (string) preg_replace($word, '', $on[$urls[2]]);
    expect(json_decode($off[$board], true, 512, JSON_THROW_ON_ERROR))->toBe($onBoard)
        ->and(array_diff_key($off, [$board => true]))->toBe(array_diff_key($same, [$board => true]))
        ->and(array_values(array_filter($sql, static fn (string $s): bool => str_contains($s, 'editing_'))))->toBe([]);
})->with(['no_job', 'with_ads']);
