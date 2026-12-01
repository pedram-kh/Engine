<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ClientAnswers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConceptFixtures;
use Tests\Support\ScriptFixtures as SF;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 G6 — the client's decision on a version: admin and manager only, a name always, a comment with changes requested, the
 * status moves only on the latest version, the audit row holds no free text, and the 409 when a newer version exists.
 */

beforeEach(fn () => Storage::fake('media'));

function dcDecide(array $w, string $id, int $number, array $body, string $as = 'admin')
{
    return S::call($w[$as], 'POST', SF::url($w, "{$id}/versions/{$number}/decision"), $body);
}

function dcStatus(string $id): string
{
    return (string) DB::table('wave_scripts')->where('ulid', $id)->value('status');
}

it('G6: an approval on the latest version moves the script to Approved; changes requested moves it to Changes requested; every decision is kept', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    S::call($w['staff'], 'POST', SF::url($w, "{$id}/versions"))->assertCreated();

    dcDecide($w, $id, 1, ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'Jana', 'note' => 'Great', 'expected_latest_number' => 1])->assertCreated()->assertJsonPath('meta.script.status', 'approved')
        ->assertJsonPath('meta.script.review.approved_version', 1);
    dcDecide($w, $id, 1, ['status' => 'changes_requested', 'reason' => 'Said so by phone', 'client_name' => 'Jana', 'comment' => 'Shorter', 'note' => 'ignored', 'expected_latest_number' => 1], 'manager')->assertCreated();
    expect(dcStatus($id))->toBe('changes_requested')->and(WaveClientAnswer::query()->count())->toBe(2)
        ->and(ClientAnswers::scriptDecisionsOfScript(WaveScript::query()->firstOrFail()->id)->last()?->note)->toBeNull();
    $decisions = S::call($w['staff'], 'GET', SF::url($w, "{$id}/versions/1"))->json('data.decisions');
    // P1: the approval's typed note is still served in the old field (it is the first comment of the thread now).
    expect($decisions)->toHaveCount(2)->and(array_column($decisions, 'note'))->toContain('Great')
        ->and(array_column($decisions, 'comment'))->toContain('Shorter');
});

it('G6: a decision on an OLDER version is recorded but never moves the status; a newer version is a 409', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    foreach ([1, 2] as $_) {
        S::call($w['staff'], 'POST', SF::url($w, "{$id}/versions"))->assertCreated();
    }
    dcDecide($w, $id, 2, ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'J', 'expected_latest_number' => 1])->assertStatus(409)->assertJsonPath('errors.0.code', 'script.version_changed');
    expect(WaveClientAnswer::query()->count())->toBe(0);

    dcDecide($w, $id, 1, ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'J', 'expected_latest_number' => 2])->assertCreated();
    expect(dcStatus($id))->toBe('client_review')->and(WaveClientAnswer::query()->count())->toBe(1);
    dcDecide($w, $id, 9, ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'J', 'expected_latest_number' => 2])->assertNotFound();
});

it('G6: validation: a reason always, a comment with changes requested, no comment with an approval; nothing is written', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    S::call($w['staff'], 'POST', SF::url($w, "{$id}/versions"))->assertCreated();

    foreach ([
        ['status' => 'approved', 'client_name' => 'J', 'expected_latest_number' => 1], // no reason
        ['status' => 'changes_requested', 'reason' => 'Said so by phone', 'client_name' => 'J', 'expected_latest_number' => 1],
        ['status' => 'changes_requested', 'reason' => 'Said so by phone', 'client_name' => 'J', 'comment' => '  ', 'expected_latest_number' => 1],
        ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'J', 'comment' => 'x', 'expected_latest_number' => 1],
        ['status' => 'draft', 'reason' => 'Said so by phone', 'client_name' => 'J', 'expected_latest_number' => 1],
    ] as $body) {
        expect(dcDecide($w, $id, 1, $body)->status())->toBeIn([422]);
    }
    expect(WaveClientAnswer::query()->count())->toBe(0)->and(dcStatus($id))->toBe('client_review');
});

it('G6: staff are refused; the audit row holds no client name, note or comment', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    S::call($w['staff'], 'POST', SF::url($w, "{$id}/versions"))->assertCreated();
    dcDecide($w, $id, 1, ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'Jana', 'expected_latest_number' => 1], 'staff')->assertForbidden();
    expect(WaveClientAnswer::query()->count())->toBe(0);

    dcDecide($w, $id, 1, ['status' => 'changes_requested', 'reason' => 'Said so by phone', 'client_name' => 'Zuzana-Secret', 'comment' => 'Hostile-comment', 'expected_latest_number' => 1])->assertCreated();
    $rows = AuditLog::query()->get();
    expect(array_keys(ConceptFixtures::lastAudit('wave_client_answer.recorded_on_behalf')))->toBe(['wave', 'market', 'subject', 'item', 'ref', 'by', 'status', 'previous_status', 'copy', 'has_comment']);
    $encoded = (string) json_encode($rows->pluck('metadata'));
    expect(str_contains($encoded, 'Zuzana-Secret') || str_contains($encoded, 'Hostile-comment'))->toBeFalse();
});
