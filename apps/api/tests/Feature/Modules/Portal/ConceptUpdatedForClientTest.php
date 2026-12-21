<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptVersion;
use App\Modules\Strategy\Services\ConceptVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\Pick;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk C2 (Pedram, 2026-12-21, Q9): a concept sent again after a change says "Updated by <agency> on <date>" and which fields
 * differ from the copy before. It stays until the client answers. The agency's name, never a person's.
 */

/**
 * @param  array<string, mixed>  $w
 * @return array<string, mixed>
 */
function updatedConcept(array $w): array
{
    app('auth')->forgetGuards();

    return Pick::row($w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts")->assertOk()->json('data'), 'id', $w['concept']['One Order, No Drama']);
}

/** @param  array<string, mixed>  $w  @param  array<string, mixed>  $fields */
function changeAndSend(array $w, array $fields): void
{
    $id = $w['concept']['One Order, No Drama'];
    WaveConcept::withoutGlobalScopes()->where('ulid', $id)->firstOrFail()->forceFill($fields)->save();
    S::call($w['admin'], 'POST', S::u($w, "concepts/{$id}/send"))->assertSuccessful();
}

it('sent again after a change: the agency, the date and exactly the changed fields; nothing before that', function (): void {
    $w = PortalWorld::build();
    expect(updatedConcept($w))->toHaveKey('updated', null);

    // Changed but not sent: the client has seen nothing new.
    WaveConcept::withoutGlobalScopes()->where('ulid', $w['concept']['One Order, No Drama'])->firstOrFail()->forceFill(['hook' => 'A new first line.'])->save();
    expect(updatedConcept($w)['updated'])->toBeNull();

    changeAndSend($w, ['hook' => 'A new first line.', 'cta' => 'Order tonight']);
    $u = updatedConcept($w)['updated'];
    expect(array_keys($u))->toBe(['at', 'by', 'fields'])->and($u['by'])->toBe($w['agency']->name)->and($u['fields'])->toEqualCanonicalizing(['hook', 'cta']);
    foreach (['admin', 'manager', 'staff'] as $who) {
        expect((string) json_encode($u))->not->toContain($w[$who]->name);
    }
});

it('stays on a second visit and goes when the client answers; the next sending is compared with the copy before it only', function (): void {
    $w = PortalWorld::build();
    changeAndSend($w, ['hook' => 'A new first line.']);
    updatedConcept($w);
    $row = updatedConcept($w);
    expect($row['updated'])->not->toBeNull();

    $w['anna']->post("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts/{$row['id']}/answer", ['status' => 'approved', 'copy' => $row['copy'], 'request_id' => (string) Str::uuid()])->assertSuccessful();
    expect(updatedConcept($w)['updated'])->toBeNull();

    changeAndSend($w, ['title' => 'One Order, Still No Drama']);
    expect(updatedConcept($w)['updated']['fields'])->toBe(['title']);
});

it('the number of the copy\'s format is not a field the client sees change', function (): void {
    $copy = static fn (int $v, string $hook): WaveConceptVersion => (new WaveConceptVersion)->forceFill(['content' => ['v' => $v, 'hook' => $hook]]);
    expect(ConceptVersions::changedFields($copy(1, 'Same'), $copy(2, 'Same')))->toBe([])
        ->and(ConceptVersions::changedFields($copy(1, 'Same'), $copy(2, 'Other')))->toBe(['hook']);
});
