<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ScriptVersionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * The staging walk, part 2 (Pedram, 2026-12-21, Q7): the client reads "Concept: <title>" ONLY when the client has that concept, and
 * then the title of the copy the client has. Otherwise neither its title nor its id is anywhere in the answer. The agency is warned
 * in the send step (`with_client`), and is never stopped.
 */

/** Lucia's first script names the concept with this title and is sent. @return array<string, mixed> */
function scriptWithConcept(string $title): array
{
    $w = PortalWorld::build();
    $concept = WaveConcept::withoutGlobalScopes()->where('ulid', $w['concept'][$title])->firstOrFail();
    $script = WaveScript::withoutGlobalScopes()->where('ulid', $w['script']['Lucia Horváthová 1'])->firstOrFail();
    DB::table('wave_scripts')->where('id', $script->id)->update(['concept_id' => $concept->id]);
    app(ScriptVersionService::class)->send($w['brand'], $w['wave'], $w['admin'], $script->ulid);

    return $w + ['c' => $concept, 's' => $script, 'path' => "waves/{$w['wave']->ulid}/markets/{$w['sk']}/creators/{$w['creator']['Lucia Horváthová']}/scripts/{$script->ulid}"];
}

/** @param  array<string, mixed>  $w */
function agencyWithClient(array $w): bool
{
    return (bool) S::call($w['admin'], 'GET', S::u($w, "scripts/{$w['s']->ulid}"))->assertOk()->json('data.brief.concept.with_client');
}

/**
 * @param  array<string, mixed>  $w
 * @return TestResponse<Response>
 */
function clientScript(array $w): TestResponse
{
    app('auth')->forgetGuards();

    return $w['anna']->get($w['path'])->assertOk();
}

it('a concept the client has: its title and its id; the title is the one of the copy the client has, never the agency\'s newer one', function (): void {
    $w = scriptWithConcept('One Order, No Drama');
    expect(clientScript($w)->json('data.concept'))->toBe(['id' => $w['c']->ulid, 'title' => 'One Order, No Drama'])->and(agencyWithClient($w))->toBeTrue();

    // Renamed and the script sent again, the concept not: the client still reads the title it knows.
    $w['c']->forceFill(['title' => 'CANARY_WORKING_TITLE'])->save();
    app(ScriptVersionService::class)->send($w['brand'], $w['wave'], $w['admin'], $w['s']->ulid);
    $res = clientScript($w);
    expect($res->json('data.concept.title'))->toBe('One Order, No Drama')->and(str_contains((string) $res->getContent(), 'CANARY_WORKING_TITLE'))->toBeFalse();
});

it('a concept never put forward: no concept, and neither its title nor its id anywhere in what the client reads', function (): void {
    $w = scriptWithConcept('CANARY_UNTICKED_CONCEPT');
    $res = clientScript($w);
    $list = $w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/creators")->assertOk();

    expect($res->json('data'))->toHaveKey('concept', null)->and($res->json('data.version'))->toBeGreaterThan(1);
    foreach ([$res, $list] as $r) {
        expect(str_contains((string) $r->getContent(), 'CANARY_UNTICKED_CONCEPT'))->toBeFalse()->and(str_contains((string) $r->getContent(), $w['c']->ulid))->toBeFalse();
    }
    expect(agencyWithClient($w))->toBeFalse();   // the send step warns, and the script was sent all the same
});

it('a copy alone is not enough: put forward but the Concepts are not shared, or withdrawn again, the client reads neither', function (Closure $hide): void {
    $w = scriptWithConcept('One Order, No Drama');
    expect(DB::table('wave_concept_versions')->where('concept_id', $w['c']->id)->count())->toBeGreaterThan(0)->and(clientScript($w)->json('data.concept.id'))->toBe($w['c']->ulid);
    $hide($w);

    $res = clientScript($w);
    expect($res->json('data'))->toHaveKey('concept', null)->and(str_contains((string) $res->getContent(), $w['c']->ulid))->toBeFalse()
        ->and(str_contains((string) $res->getContent(), 'One Order, No Drama'))->toBeFalse()->and(agencyWithClient($w))->toBeFalse();
})->with([
    'the section is off' => [fn (array $w) => S::call($w['admin'], 'PUT', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$w['wave']->ulid}/client-sharing/sections", ['section' => 'concepts', 'market' => $w['sk'], 'shared' => false])->assertSuccessful()],
    'withdrawn' => [fn (array $w) => S::call($w['admin'], 'PUT', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$w['wave']->ulid}/client-sharing/concepts/{$w['c']->ulid}", ['put_forward' => false])->assertSuccessful()],
]);
