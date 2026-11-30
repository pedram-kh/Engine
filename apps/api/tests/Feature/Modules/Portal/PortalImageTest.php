<?php

declare(strict_types=1);

use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Services\ClientSharingService;
use App\Modules\Strategy\Models\WaveConcept;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalWorld;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-4.2 S5: images are streamed, and the whole chain (person, share, tick, version) is re-checked on every request. */

/** @return array{0: array<string, mixed>, 1: string, 2: string, 3: array<string, mixed>, 4: string} */
function imageWorld(): array
{
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $base = "waves/{$wv}/markets/{$w['sk']}";
    $concept = $w['anna']->get("{$base}/concepts")->json('data.0');
    $lucia = $w['anna']->get("{$base}/creators")->json('data.0');
    $script = $w['anna']->get("{$base}/creators/{$lucia['id']}/scripts/{$lucia['scripts'][0]['id']}")->json('data');

    return [$w, $base, "{$base}/concepts/{$concept['id']}/images/{$concept['images'][0]['id']}", $script, "{$base}/creators/{$lucia['id']}/scripts/{$script['id']}/images/{$script['hooks'][0]['images'][0]['id']}"];
}

it('streams concept, script and creator images with no-store, nosniff, inline, and no link to the storage', function (): void {
    [$w, $base, $concept, , $script] = imageWorld();
    $a = $w['anna'];
    $lucia = $a->get("{$base}/creators")->json('data.0');

    foreach ([["{$concept}/file", 'image/png'], ["{$script}/file", 'image/png'], ["{$script}/thumbnail", 'image/jpeg'], ["{$base}/creators/{$lucia['id']}/photo", 'image/png']] as [$path, $mime]) {
        $r = $a->get($path)->assertOk();
        expect($r->headers->get('Content-Type'))->toBe($mime)
            ->and($r->headers->get('Cache-Control'))->toContain('no-store')
            ->and($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($r->headers->get('Content-Disposition'))->toStartWith('inline')
            // Ruling (PL-4.2 fix 6): the agency's file name never reaches a client: a neutral name, nothing from the upload.
            ->and($r->headers->get('Content-Disposition'))->toMatch('/^inline; filename="(picture\.(png|jpg)|photo)"$/')
            ->and(strlen($r->streamedContent()))->toBeGreaterThan(50);
    }
    // The JSON never carries an address of a stored object, signed or not.
    $body = $a->get("{$base}/concepts")->getContent().$a->get("{$base}/creators")->getContent()
        .$a->get((string) preg_replace('#/images/[^/]+$#', '', $script))->getContent();   // the script body carries picture refs too
    $names = DB::table('wave_concept_images')->pluck('original_filename')->merge(DB::table('wave_script_version_images')->pluck('original_filename'))->filter()->unique()->all();
    expect($names)->not->toBeEmpty();
    foreach ($names as $name) {
        expect($body)->not->toContain((string) $name)->and($body)->not->toContain('filename');
    }
    foreach (['signature', 'expires', 'X-Amz', 'storage', 'http://', 'media/', 'creators/'.'01'] as $needle) {
        expect($body)->not->toContain($needle);
    }
});

it('answers the same 404 for an unticked concept, a missing thumbnail, a foreign image, a creator without a photo, and another market', function (): void {
    [$w, $base, $concept, $scriptBody, $script] = imageWorld();
    $a = $w['anna'];
    $luciaRow = $a->get("{$base}/creators")->json('data.0');
    $hiddenConcept = WaveConcept::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->where('title', 'CANARY_UNTICKED_CONCEPT')->sole();
    $hiddenImage = DB::table('wave_concept_images')->where('concept_id', $hiddenConcept->id)->value('ulid');
    $martin = $a->get("{$base}/creators")->json('data.1');
    $tickedConcept = $a->get("{$base}/concepts")->json('data.0.id');
    $nobody = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    $paths = [
        "{$base}/concepts/{$hiddenConcept->ulid}/images/{$hiddenImage}/file",   // unticked concept
        "{$base}/concepts/{$hiddenConcept->ulid}/images/{$hiddenImage}/thumbnail",
        "{$base}/concepts/{$tickedConcept}/images/{$hiddenImage}/file",         // an image of another concept
        "{$base}/concepts/{$tickedConcept}/images/{$nobody}/file",
        "{$concept}/thumbnail",                                                   // no thumbnail was made
        "{$base}/creators/{$martin['id']}/photo",                                // no photo
        "{$base}/creators/{$nobody}/photo",
        str_replace($w['sk'], $w['nor'], $concept.'/file'),                       // another (unshared) market
        str_replace($w['sk'], $w['nor'], $script.'/file'),
        "waves/{$nobody}/markets/{$w['sk']}/concepts/{$tickedConcept}/images/{$nobody}/file",
        "{$base}/creators/{$luciaRow['id']}/scripts/{$luciaRow['scripts'][1]['id']}/images/{$scriptBody['hooks'][0]['images'][0]['id']}/file", // an image of another script of hers
    ];
    $first = null;
    foreach ($paths as $path) {
        $r = $a->get($path);
        $got = [$r->getStatusCode(), $r->getContent(), $r->headers->get('Cache-Control')];
        $first ??= $got;
        expect($got[0])->toBe(404)->and($got)->toBe($first, $path);
    }
    expect($first[1])->toBe('{"errors":[{"status":"404","code":"not_found","title":"Not found."}]}');
});

it('ends access on the very next request: sharing off, creator unticked, person removed', function (): void {
    [$w, $base, $concept, , $script] = imageWorld();
    $a = $w['anna'];
    $svc = app(ClientSharingService::class);
    $lucia = $a->get("{$base}/creators")->json('data.0.id');

    $a->get("{$concept}/file")->assertOk();
    $svc->setSection($w['brand'], $w['wave'], $w['admin'], ShareSection::Concepts, $w['sk'], false);
    $a->get("{$concept}/file")->assertNotFound();

    $a->get("{$base}/creators/{$lucia}/photo")->assertOk();
    $a->get("{$script}/file")->assertOk();
    $svc->setCreator($w['brand'], $w['wave'], $w['admin'], PortalWorld::slot($w['wave'], 'Lucia Horváthová')->ulid, false);
    $a->get("{$base}/creators/{$lucia}/photo")->assertNotFound();
    $a->get("{$script}/file")->assertNotFound();

    // A person whose access is removed loses the images on the next request.
    $svc->setCreator($w['brand'], $w['wave'], $w['admin'], PortalWorld::slot($w['wave'], 'Lucia Horváthová')->ulid, true);
    $svc->setSection($w['brand'], $w['wave'], $w['admin'], ShareSection::Concepts, $w['sk'], true);
    $a->get("{$concept}/file")->assertOk();
    DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::ANNA)->update(['status' => 'removed']);
    $a->get("{$concept}/file")->assertUnauthorized();
});

it('gives a signed-out request no image at all', function (): void {
    $w = PortalWorld::build(false);
    $base = "waves/{$w['wave']->ulid}/markets/{$w['sk']}";
    $guest = new PortalClient(PortalFixtures::current());
    $nobody = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    foreach (["{$base}/concepts/{$nobody}/images/{$nobody}/file", "{$base}/concepts/{$nobody}/images/{$nobody}/thumbnail", "{$base}/creators/{$nobody}/photo", "{$base}/creators/{$nobody}/scripts/{$nobody}/images/{$nobody}/file"] as $path) {
        $guest->get($path)->assertUnauthorized();
    }
});
