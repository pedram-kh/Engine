<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ConceptFixtures;
use Tests\Support\ScriptFixtures as SF;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 G5 — the status of a script: the table of moves, who may make them, the 409, and what a status move does NOT do
 * (it never moves `revision`; editing never moves the status).
 */

function stMove(array $w, string $script, string $to, string $from, string $as = 'admin')
{
    return S::call($w[$as], 'POST', SF::url($w, "{$script}/status"), ['to' => $to, 'expected_from' => $from]);
}

function stNow(string $script): string
{
    return (string) DB::table('wave_scripts')->where('ulid', $script)->value('status');
}

function stSet(string $script, ScriptStatus $status): void
{
    DB::table('wave_scripts')->where('ulid', $script)->update(['status' => $status->value]);
}

it('G5: a new script is Draft; the manual table: Draft to Internal review, Changes requested to Internal review, back to Draft from any other', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    expect(S::call($w['admin'], 'GET', SF::url($w, $id))->json('data.status'))->toBe('draft');

    stMove($w, $id, 'internal_review', 'draft')->assertOk()->assertJsonPath('data.status', 'internal_review');
    stMove($w, $id, 'draft', 'internal_review')->assertOk()->assertJsonPath('data.status', 'draft');

    foreach ([ScriptStatus::InternalReview, ScriptStatus::ClientReview, ScriptStatus::ChangesRequested, ScriptStatus::Approved] as $from) {
        stSet($id, $from);
        stMove($w, $id, 'draft', $from->value)->assertOk()->assertJsonPath('data.status', 'draft');
    }

    stSet($id, ScriptStatus::ChangesRequested);
    stMove($w, $id, 'internal_review', 'changes_requested')->assertOk()->assertJsonPath('data.status', 'internal_review');
});

it('G5: refused moves write nothing: to Approved, Client review or Changes requested by hand; Draft to Draft; Client review or Approved to Internal review', function (): void {
    $w = SF::world();
    $id = SF::api($w);

    foreach (['approved', 'client_review', 'changes_requested', 'nonsense'] as $to) {
        stMove($w, $id, $to, 'draft')->assertStatus(422);
    }
    stMove($w, $id, 'draft', 'draft')->assertStatus(422)->assertJsonPath('errors.0.code', 'script.status_move_refused');

    foreach ([ScriptStatus::ClientReview, ScriptStatus::Approved, ScriptStatus::InternalReview] as $from) {
        stSet($id, $from);
        stMove($w, $id, 'internal_review', $from->value)->assertStatus(422)->assertJsonPath('errors.0.code', 'script.status_move_refused');
        expect(stNow($id))->toBe($from->value);
    }
});

it('G5: expected_from: a different current status is a 409 script.status_changed with the current one; nothing is written', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    stSet($id, ScriptStatus::InternalReview);

    stMove($w, $id, 'internal_review', 'draft')->assertStatus(409)->assertJsonPath('errors.0.code', 'script.status_changed')->assertJsonPath('errors.0.meta.current', 'internal_review');
    expect(stNow($id))->toBe('internal_review');
    expect(ConceptFixtures::auditMeta('wave_script.status_changed'))->toBe([]);
});

it('G5: a status move does not move revision; an edit does not move the status, in any status', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    $revision = fn (): int => (int) WaveScript::query()->where('ulid', $id)->value('revision');
    $before = $revision();

    stMove($w, $id, 'internal_review', 'draft')->assertOk();
    stMove($w, $id, 'draft', 'internal_review')->assertOk();
    expect($revision())->toBe($before);

    foreach (ScriptStatus::cases() as $status) {
        stSet($id, $status);
        $brief = S::call($w['admin'], 'GET', SF::url($w, $id))->json('data.revision');
        S::call($w['admin'], 'PUT', SF::url($w, "{$id}/brief"), ['setting' => 'A kitchen, '.$status->value, 'revision' => (int) WaveScript::query()->where('ulid', $id)->value('brief_revision')])->assertOk();
        expect(stNow($id))->toBe($status->value)
            ->and($revision())->toBeGreaterThan((int) $brief);
    }
});

it('G5: every agency role moves a status; a user with no role in the agency cannot; the audit row has literal keys and no text', function (): void {
    $w = SF::world();
    $id = SF::api($w);

    stMove($w, $id, 'internal_review', 'draft', 'staff')->assertOk();
    stMove($w, $id, 'draft', 'internal_review', 'manager')->assertOk();
    expect(stMove(['staff' => User::factory()->create()] + $w, $id, 'internal_review', 'draft', 'staff')->getStatusCode())->toBeIn([403, 404]);

    $rows = ConceptFixtures::auditMeta('wave_script.status_changed');
    expect($rows)->toHaveCount(2)
        ->and(array_keys($rows[0]))->toBe(['wave', 'market', 'script', 'from_status', 'to_status'])
        ->and($rows[0]['from_status'])->toBe('draft')->and($rows[0]['to_status'])->toBe('internal_review');
});

it('G5: archive keeps the status and restore returns the script as it was; an archived script cannot be moved', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    stSet($id, ScriptStatus::ClientReview);

    S::call($w['admin'], 'POST', SF::url($w, "{$id}/archive"))->assertOk();
    expect(stNow($id))->toBe('client_review');
    stMove($w, $id, 'draft', 'client_review')->assertNotFound();

    S::call($w['admin'], 'POST', SF::url($w, "archived/{$id}/restore"))->assertOk();
    expect(stNow($id))->toBe('client_review')
        ->and(WaveScript::query()->where('ulid', $id)->value('archived_at'))->toBeNull();
});

it('G5: the rail and the script read carry the status', function (): void {
    $w = SF::world();
    [$slot] = SF::slot($w);
    $id = SF::api($w, 'SK', $slot);
    stSet($id, ScriptStatus::Approved);

    $rail = S::call($w['admin'], 'GET', SF::url($w).'?market='.$w['mk']['SK'])->assertOk()->json('data.rail.creators');
    $found = [];
    foreach ($rail as $creator) {
        foreach ($creator['scripts'] as $s) {
            $found[$s['id']] = $s['status'];
        }
    }
    expect($found[$id])->toBe('approved');
});
