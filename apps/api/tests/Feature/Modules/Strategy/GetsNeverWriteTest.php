<?php

declare(strict_types=1);

use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Models\Wave;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\Support\ConceptFixtures;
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

    // Data that arrives with strategy off leaves rows out of line with the real state.
    Feature::deactivate(StrategyEnabled::NAME);
    ConceptFixtures::usp($w, 'B');
    Feature::activate(StrategyEnabled::NAME);

    $bare = Wave::factory()->forBrand($w['agency']->id, $w['brand']->id)->unprovisioned()->create();

    $params = static fn (Wave $wave): array => [
        'agency' => $w['agency']->ulid, 'brand' => $w['brand']->ulid, 'wave' => $wave->ulid,
        'concept' => $concept, 'script' => $script->ulid, 'slot' => $slot->ulid, 'market' => $w['mk']['SK'],
        'image' => '01HZZZZZZZZZZZZZZZZZZZZZZZ', 'number' => 1, 'creator' => $slot->ulid,
    ];

    $gets = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => in_array('GET', $r->methods(), true) && str_contains($r->uri(), '/waves') && ! str_starts_with($r->uri(), 'api/v1/portal/'))
        ->values();
    // PL-4.2: the PORTAL routes (a client person's session, not an agency user) are not read as an agency admin here: they have their own
    // rule, tested in SeenRecordTest (the only write a portal GET may make is the seen row, never from the header, an image or the preview).
    expect($gets->count())->toBeGreaterThan(15);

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
            $writes = getWrites(fn () => S::call($w['admin'], 'GET', $url));
            expect($writes)->toBe([], "GET {$route->uri()} wrote on wave {$wave->ulid}");
        }
    }
});
