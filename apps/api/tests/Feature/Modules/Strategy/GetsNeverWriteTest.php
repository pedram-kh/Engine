<?php

declare(strict_types=1);

use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Models\Wave;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\Support\ConceptFixtures;
use Tests\Support\Pl71Fixtures;
use Tests\Support\Pl91Fixtures;
use Tests\Support\ScriptFixtures as SC;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 ruling 7 / tech-debt row 67: no GET under the waves routes writes. Every GET route whose URI has `/waves` is called
 * (as admin) on two waves: one never provisioned, one whose F1 rows are out of line with the real state. The test counts every
 * INSERT / UPDATE / DELETE / REPLACE the request runs. A GET route with a parameter this test cannot fill FAILS the test:
 * a new route must be added to the map, never silently skipped.
 */

/** @return list<string> write statements run while $run executes */
function getWrites(Closure $run): array
{
    $writes = [];
    DB::listen(static function ($q) use (&$writes): void {
        if (preg_match('/^\s*(insert|update|delete|replace|truncate)\b/i', $q->sql) === 1) {
            $writes[] = $q->sql;
        }
    });
    $run();

    return $writes;
}

it('R7: no GET under the waves routes writes, on an unprovisioned wave and on an out-of-line wave', function (): void {
    $w = SC::world();
    $persona = ConceptFixtures::persona($w, 'SK');
    $usp = ConceptFixtures::usp($w, 'A');
    $concept = ConceptFixtures::make($w, $persona);
    [$slot] = SC::slot($w, 'SK');
    $script = SC::script($slot);
    SC::languages($w, 'SK', ['sk'])->assertSuccessful();

    // Data that arrives with strategy off leaves rows out of line with the real state.
    Feature::deactivate(StrategyEnabled::NAME);
    ConceptFixtures::usp($w, 'B');
    Feature::activate(StrategyEnabled::NAME);

    // PL-7.1: every later flag on too (handoff, footage, editing), so the editing GET is answered, not refused. PL-8: and client ad review
    // (the wave's client-batch list, `GET .../editing/waves/{wave}/client-batches`).
    Pl71Fixtures::allFlags();
    Feature::activate(ClientAdReviewEnabled::NAME);
    Feature::activate(AiEnabled::NAME);   // PL-9.1: the AI drafts' reading routes
    $run = Pl91Fixtures::going($w, ['state' => 'done']);

    $bare = Wave::factory()->forBrand($w['agency']->id, $w['brand']->id)->unprovisioned()->create();

    $params = static fn (Wave $wave): array => [
        'agency' => $w['agency']->ulid, 'brand' => $w['brand']->ulid, 'wave' => $wave->ulid,
        'concept' => $concept, 'script' => $script->ulid, 'slot' => $slot->ulid, 'market' => $w['mk']['SK'],
        'image' => '01HZZZZZZZZZZZZZZZZZZZZZZZ', 'number' => 1, 'creator' => $slot->ulid,
        // PL-7.1: the wave editing spec (`GET .../editing/waves/{waveUlid}/settings`).
        'waveUlid' => $wave->ulid,
        'run' => $run->ulid,
        'language' => 'sk',   // PL-9.2: the page of one translation
    ];

    $gets = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => in_array('GET', $r->methods(), true) && str_contains($r->uri(), '/waves') && ! str_starts_with($r->uri(), 'api/v1/portal/'))
        ->values();
    // PL-4.2: the PORTAL routes (a client person's session, not an agency user) are not read as an agency admin here: they have their own
    // rule, tested in SeenRecordTest (the only write a portal GET may make is the seen row, never from the header, an image or the preview).
    expect($gets->count())->toBeGreaterThan(15);

    $answered = [];
    $ai = [];
    foreach ([$w['wave'], $bare] as $wave) {
        $map = $params($wave);
        foreach ($gets as $route) {
            $url = '/'.$route->uri();
            foreach ($route->parameterNames() as $name) {
                if (! array_key_exists($name, $map)) {
                    throw new RuntimeException("GET {$route->uri()} has a parameter `{$name}` the test cannot fill");
                }
                $url = str_replace('{'.$name.'}', (string) $map[$name], $url);
            }
            $status = 0;
            $writes = getWrites(function () use ($w, $url, &$status): void {
                $status = S::call($w['admin'], 'GET', $url)->getStatusCode();
            });
            if (str_contains($route->uri(), '/editing/')) {
                $answered[] = $status;
            }
            if (str_contains($route->uri(), '/ai')) {
                $ai[$route->getName()][] = $status;
            }
            expect($writes)->toBe([], "GET {$route->uri()} wrote on wave {$wave->ulid}");
        }
    }
    // Control: the editing GETs (PL-7.1 settings, PL-7.2 deliverables, PL-8 client batches) were really answered (200) on both waves, not
    // refused by a flag.
    expect($answered)->toBe([200, 200, 200, 200, 200, 200]);
    // The same for the AI drafts. The bare wave has neither this market nor this run: 404 there.
    ksort($ai);
    expect($ai)->toBe([
        'ai.concepts.show' => [200, 404], 'ai.matrix.show' => [200, 404], 'ai.new-script.show' => [200, 404], 'ai.runs.show' => [200, 404], 'ai.scripts.show' => [200, 404],
        'ai.status' => [200, 200], 'ai.translation.show' => [200, 404], 'ai.usps.show' => [200, 200],
    ]);
});
