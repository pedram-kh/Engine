<?php

declare(strict_types=1);

use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Http\Controllers\AgencyFileRequestController;
use App\Modules\Portal\Http\Controllers\PortalFilesController;
use App\Modules\Portal\Http\Controllers\PortalHomeController;
use App\Modules\Portal\Http\Controllers\PortalTeamController;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\Support\Pl6x2World;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.2 gates (the flag, byte for byte, and the brand going away). Break-reverts: pl-6x-2-break-reverts.md.
 *   g1  the route table is the list: EVERY route that reaches a new controller refuses with the flag off (found from the router, not a hand list)
 *   g2  a brand that uses none of this: the existing portal and agency payloads are identical with the flag on and off
 *   g3  a brand archived: its client people are refused on every new route and nothing is lost; a hard delete is stopped by the database (restrict, like every brand table)
 */

const G_ULID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

/** @return list<Illuminate\Routing\Route> */
function g_newRoutes(): array
{
    $new = [PortalHomeController::class, PortalTeamController::class, PortalFilesController::class, AgencyFileRequestController::class];

    return array_values(array_filter(
        iterator_to_array(Route::getRoutes()->getRoutes(), false),
        static fn ($r) => in_array(ltrim(explode('@', (string) ($r->getActionName()))[0], '\\'), $new, true),
    ));
}

it('g1 every route that reaches a new controller refuses with the flag off (and the portal ones with the one fixed body); the same routes are alive with it on', function (): void {
    $w = Pl6x2World::build(flag: false);
    $routes = g_newRoutes();
    expect(count($routes))->toBeGreaterThanOrEqual(14);   // 11 portal + 3 agency today; a new route can only add to this

    $bodies = [];
    foreach ($routes as $r) {
        $method = $r->methods()[0];
        $uri = (string) $r->uri();
        if (str_starts_with($uri, 'api/v1/portal/')) {
            $path = str_replace(['{upload}', '{file}'], G_ULID, substr($uri, strlen('api/v1/portal/')));
            $res = $method === 'GET' ? $w['anna']->get($path) : $w['anna']->post($path);
            $res->assertStatus(404);
            $bodies[] = Arr::except($res->json(), ['error.id', 'id']);
        } else {
            $url = '/'.str_replace(['{agency}', '{brand}', '{fileRequest}'], [$w['agency']->ulid, $w['brand']->ulid, G_ULID], $uri);
            StrategyFixtures::call($w['admin'], $method, $url, $method === 'POST' ? ['title' => 'x'] : [])->assertStatus(404);
        }
    }
    expect(count(array_unique(array_map('json_encode', $bodies))))->toBe(1);
    foreach (['file_requests', 'client_person_inviters', 'brand_client_files', 'client_file_uploads', 'brand_client_activity_marks'] as $t) {
        expect(DB::table($t)->count())->toBe(0);
    }

    // positive control: with the flag on the index routes answer
    Feature::activate(ClientOnboardingEnabled::NAME);
    foreach (['home', 'team', 'files'] as $p) {
        $w['anna']->get($p)->assertOk();
    }
    StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'file-requests'))->assertOk();
});

it('g2 a brand that uses none of this: the existing portal and agency payloads are byte-identical with the flag on and with it off', function (): void {
    $w = Pl6x2World::build(flag: false);
    $capture = function () use ($w): array {
        $out = [];
        foreach (['me', 'questionnaire', 'questionnaire/comments', 'waves'] as $p) {
            $res = $w['anna']->get($p);
            $out[$p] = $res->status().$res->getContent();
        }
        foreach (['client-access', 'file-requests-not-a-route'] as $s) {
            $res = StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, $s));
            $out[$s] = $res->status() === 200 ? $res->getContent() : (string) $res->status();
        }

        return $out;
    };

    $off = $capture();
    Feature::activate(ClientOnboardingEnabled::NAME);
    $on = $capture();

    expect($on)->toBe($off)->and($off['client-access'])->not->toBe('404')->and($off['me'])->toStartWith('200')->and($off['waves'])->toStartWith('200');
    // positive control: the capture can see a difference. Add a client-added person and the agency list changes (flag on only)
    $w['anna']->post('team/invitations', ['name' => 'N', 'email' => 'n@client.example.test'])->assertStatus(201);
    expect($capture()['client-access'])->not->toBe($off['client-access']);
});

it('g2b the waves read says the onboarding features are on by one header, and only with the flag on (no other change)', function (): void {
    $w = Pl6x2World::build(flag: false);
    $off = $w['anna']->get('waves');
    $off->assertOk();
    expect($off->headers->has('X-Portal-Features'))->toBeFalse();
    Feature::activate(ClientOnboardingEnabled::NAME);
    $on = $w['anna']->get('waves');
    $on->assertOk();
    expect($on->headers->get('X-Portal-Features'))->toBe('onboarding')->and($on->getContent())->toBe($off->getContent());
});

it('g3 a brand archived: its client people are refused on every new route and nothing is lost; restored, nothing is lost; a hard delete is stopped by the database', function (): void {
    $w = Pl6x2World::build();
    $w['anna']->post('team/invitations', ['name' => 'N', 'email' => 'n@client.example.test'])->assertStatus(201);
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => 'Logo'])->assertStatus(201);
    Pl6x2World::upload($w, $w['anna'])->assertOk();
    $tables = ['file_requests' => 1, 'client_person_inviters' => 1, 'brand_client_files' => 1];
    foreach ($tables as $t => $n) {
        expect(DB::table($t)->where('brand_id', $w['brand']->id)->count())->toBe($n);
    }

    $w['brand']->delete();   // archive
    foreach (['home', 'team', 'files'] as $p) {
        expect($w['anna']->get($p)->status())->toBeIn([401, 404]);   // the session of an archived brand's people is refused
    }
    foreach ($tables as $t => $n) {
        expect(DB::table($t)->where('brand_id', $w['brand']->id)->count())->toBe($n);
    }
    expect(fn () => DB::transaction(fn () => $w['brand']->forceDelete()))->toThrow(QueryException::class);

    $w['brand']->restore();   // the rows are all still there (people sign in again; the session of an archived brand ends)
    expect($w['brand']->refresh()->trashed())->toBeFalse();
    foreach ($tables as $t => $n) {
        expect(DB::table($t)->where('brand_id', $w['brand']->id)->count())->toBe($n);
    }
});
