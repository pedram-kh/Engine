<?php

declare(strict_types=1);

use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Services\ClientSharingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-4.2 S7: Preview as client is the same builder on the agency stack. PARITY: byte-for-byte what the client's route answers. */

/** @param  array<string, mixed>  $w */
function previewUrl(array $w, string $clientPath): string
{
    $agency = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}";
    if ($clientPath === 'waves') {
        return "{$agency}/client-preview";
    }
    $rest = substr($clientPath, strlen("waves/{$w['wave']->ulid}"));

    return "{$agency}/waves/{$w['wave']->ulid}/client-preview{$rest}";
}

/** @param  array<string, mixed>  $w @return list<string> every client route the first client page set reads, images included */
function previewClientPaths(array $w): array
{
    $wv = $w['wave']->ulid;
    $base = "waves/{$wv}/markets/{$w['sk']}";
    $a = $w['anna'];
    $paths = ['waves', "waves/{$wv}", "waves/{$wv}/usps", "{$base}/personas", "{$base}/matrix", "{$base}/concepts", "{$base}/creators", "waves/{$wv}/markets/{$w['nor']}/creators", "waves/{$wv}/markets/{$w['nor']}/concepts"];
    $concept = $a->get("{$base}/concepts")->json('data.0');
    $lucia = $a->get("{$base}/creators")->json('data.0');
    $paths[] = "{$base}/concepts/{$concept['id']}/images/{$concept['images'][0]['id']}/file";
    $paths[] = "{$base}/creators/{$lucia['id']}/photo";
    foreach ($a->get("{$base}/creators")->json('data') as $creator) {
        foreach ($creator['scripts'] as $s) {
            $paths[] = "{$base}/creators/{$creator['id']}/scripts/{$s['id']}";
        }
    }
    $script = $a->get("{$base}/creators/{$lucia['id']}/scripts/{$lucia['scripts'][0]['id']}")->json('data');
    $paths[] = "{$base}/creators/{$lucia['id']}/scripts/{$script['id']}/images/{$script['hooks'][0]['images'][0]['id']}/file";
    $paths[] = "{$base}/creators/{$lucia['id']}/scripts/{$script['id']}/images/{$script['hooks'][0]['images'][0]['id']}/thumbnail";

    return $paths;
}

it('answers every route with exactly what the client\'s route answers: status, body and headers, for every agency role', function (): void {
    $w = PortalWorld::build();
    $paths = previewClientPaths($w);
    $client = [];
    foreach ($paths as $path) {
        $r = $w['anna']->get($path);
        $client[$path] = [$r->getStatusCode(), $r->getContent() !== false && ! $r->baseResponse instanceof StreamedResponse ? $r->getContent() : $r->streamedContent(), $r->headers->get('Content-Type'), $r->headers->get('Cache-Control')];
    }
    expect(count($client))->toBeGreaterThan(14)->and(collect($client)->pluck(0)->unique()->sort()->values()->all())->toBe([200, 404]);

    foreach (['admin', 'manager', 'staff'] as $role) {
        foreach ($paths as $path) {
            app('auth')->forgetGuards();
            $r = StrategyFixtures::call($w[$role], 'GET', previewUrl($w, $path));
            $got = [$r->getStatusCode(), $r->baseResponse instanceof StreamedResponse ? $r->streamedContent() : $r->getContent(), $r->headers->get('Content-Type'), $r->headers->get('Cache-Control')];
            expect($got)->toBe($client[$path], "{$role} {$path}");
        }
    }
});

it('is a 404 for another agency, another brand, a missing wave and with any flag off; and it writes nothing', function (): void {
    $w = PortalWorld::build();
    $url = previewUrl($w, "waves/{$w['wave']->ulid}");
    $before = [DB::table('client_section_views')->count(), DB::table('audit_logs')->count()];

    StrategyFixtures::call($w['otherAdmin'], 'GET', $url)->assertNotFound();
    StrategyFixtures::call($w['admin'], 'GET', str_replace($w['wave']->ulid, '01ARZ3NDEKTSV4RRFFQ69G5FAV', $url))->assertNotFound();
    StrategyFixtures::call($w['admin'], 'GET', $url)->assertOk();
    // A brand of ANOTHER agency named under this agency: the home of the preview must not list its waves.
    $foreign = Brand::query()->withoutGlobalScopes()->where('agency_id', '!=', $w['agency']->id)->firstOrFail();
    StrategyFixtures::call($w['admin'], 'GET', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$foreign->ulid}/client-preview")->assertNotFound();
    Feature::deactivate('portal_enabled');
    StrategyFixtures::call($w['admin'], 'GET', $url)->assertNotFound();

    expect([DB::table('client_section_views')->count(), DB::table('audit_logs')->count()])->toBe($before);
});

it('shows the agency what is NOT shared exactly as the client sees it: the same fixed 404', function (): void {
    $w = PortalWorld::build();
    app(ClientSharingService::class)->setSection($w['brand'], $w['wave'], $w['admin'], ShareSection::Concepts, $w['sk'], false);
    $client = $w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts");
    app('auth')->forgetGuards();
    $preview = StrategyFixtures::call($w['admin'], 'GET', previewUrl($w, "waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts"));
    expect([$preview->getStatusCode(), $preview->getContent()])->toBe([404, '{"errors":[{"status":"404","code":"not_found","title":"Not found."}]}'])
        ->and($preview->getContent())->toBe($client->getContent());
});
