<?php

declare(strict_types=1);

use App\Modules\Ai\Drafting\InternalCodes;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Strategy\Enums\MatrixLevel;
use App\Modules\Strategy\Models\WaveMatrixCell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1: drafts of one market's matrix. A draft is never written over a text a person wrote, nor into an approved section.
 */

beforeEach(function (): void {
    Queue::fake();
    Sleep::fake();
});

/** One persona of Slovakia and two USPs. @return array<string, mixed> */
function matrixWorld(): array
{
    $w = AI::world();

    return $w + ['persona' => C::persona($w), 'u1' => C::usp($w, 'First'), 'u2' => C::usp($w, 'Second'), 'sk' => 'matrix/'.$w['mk']['SK']];
}

/** @param list<array<string, mixed>> $cells @return list<string> */
function matrixDrafts(array $w, array $cells): array
{
    AI::fake()->then(AI::cellAnswer($cells));
    expect(AI::ask($w, $w['sk'])->state->value)->toBe('done');

    return AI::waiting();
}

function matrixByHand(array $w, string $usp, string $line): void
{
    S::call($w['staff'], 'PUT', S::u($w, 'matrix/cells'), ['market' => $w['mk']['SK'], 'cells' => [['persona' => $w['persona']->ulid, 'usp' => $usp, 'level' => 'support', 'message_line' => $line]]])->assertOk();
}

it('asks for the empty cells only, and accepting writes them as AI text with who accepted', function (): void {
    $w = matrixWorld();
    matrixByHand($w, $w['u1']->ulid, 'A person wrote this');
    $drafts = matrixDrafts($w, [['usp' => 'U2', 'message_line' => 'From the draft']]);
    expect(AI::fake()->requests[0]->data)->toContain('"cells_to_fill":[{"persona":"P1","usp":"U2"}]');

    $page = AI::call($w, 'GET', $w['sk'])->assertOk();
    expect($page->json('data.drafts.0.persona'))->toBe($w['persona']->ulid)->and($page->json('data.drafts.0.usp'))->toBe($w['u2']->ulid)
        ->and($page->json('data.drafts.0.content'))->toBe(['level' => 'priority', 'message_line' => 'From the draft', 'rationale' => 'A reason.']);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => $drafts], $w['admin'])->assertOk()->assertJsonPath('data.0.state', 'accepted');

    $cells = WaveMatrixCell::query()->withoutGlobalScopes()->orderBy('usp_id')->get();
    expect($cells->pluck('message_line')->all())->toBe(['A person wrote this', 'From the draft'])->and($cells->pluck('source')->all())->toBe(['manual', 'ai'])
        ->and($cells[1]?->level)->toBe(MatrixLevel::Priority)->and(AiDraft::query()->withoutGlobalScopes()->sole()->became_cell_id)->toBe($cells[1]?->id)
        ->and(AiDraft::query()->withoutGlobalScopes()->sole()->decided_by_user_id)->toBe($w['admin']->id);
});

it('a cell a person wrote while the draft waited is not overwritten: nothing of that press is saved', function (): void {
    $w = matrixWorld();
    $drafts = matrixDrafts($w, [['usp' => 'U1'], ['usp' => 'U2']]);
    matrixByHand($w, $w['u2']->ulid, 'Mine');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => $drafts])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.cell_written');
    expect(WaveMatrixCell::query()->withoutGlobalScopes()->sole()->message_line)->toBe('Mine')->and(AI::waiting())->toBe($drafts);
    // The page does not offer the draft of the written cell any more; cleared again, it does.
    expect(array_column(AI::call($w, 'GET', $w['sk'])->json('data.drafts'), 'id'))->toBe([$drafts[0]]);
    $clear = ['market' => $w['mk']['SK'], 'cells' => [['persona' => $w['persona']->ulid, 'usp' => $w['u2']->ulid, 'clear' => true]]];
    S::call($w['staff'], 'PUT', S::u($w, 'matrix/cells'), $clear)->assertOk();
    expect(array_column(AI::call($w, 'GET', $w['sk'])->json('data.drafts'), 'id'))->toBe($drafts);
    matrixByHand($w, $w['u2']->ulid, 'Mine');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$drafts[0]]])->assertOk();   // control: the empty one can be
    expect(WaveMatrixCell::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('a draft is only for an empty cell: a text from an accepted draft gets no new one until a person clears the cell', function (): void {
    $w = matrixWorld();
    matrixByHand($w, $w['u1']->ulid, 'Mine');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => matrixDrafts($w, [['usp' => 'U2', 'message_line' => 'Draft one']])])->assertOk();
    $cell = WaveMatrixCell::query()->withoutGlobalScopes()->where('usp_id', $w['u2']->id)->sole();
    expect($cell->source)->toBe('ai')->and($cell->edited_at)->toBeNull();
    AI::call($w, 'POST', $w['sk'])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');

    S::call($w['staff'], 'PUT', S::u($w, 'matrix/cells'), ['market' => $w['mk']['SK'], 'cells' => [['persona' => $w['persona']->ulid, 'usp' => $w['u2']->ulid, 'clear' => true]]])->assertOk();
    expect(matrixDrafts($w, [['usp' => 'U2', 'message_line' => 'Draft two']]))->toHaveCount(1);   // control
});

it('a change by hand of a text that came from a draft is marked as a change by a person', function (): void {
    $w = matrixWorld();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => matrixDrafts($w, [['usp' => 'U2', 'message_line' => 'Draft one']])])->assertOk();
    matrixByHand($w, $w['u2']->ulid, 'Now mine');
    $cell = WaveMatrixCell::query()->withoutGlobalScopes()->sole();
    expect($cell->message_line)->toBe('Now mine')->and($cell->edited_at)->not->toBeNull();
});

it('a line or a reason that is too long is kept and marked, and refused until it fits (ruling R2)', function (string $field): void {
    $w = matrixWorld();
    [$fits, $over] = matrixDrafts($w, [['usp' => 'U1'], ['usp' => 'U2', $field => str_repeat('a', 141)]]);
    expect(array_column(AI::call($w, 'GET', $w['sk'])->json('data.drafts'), 'too_long'))->toBe([[], [$field]]);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$fits, $over]])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.draft_too_long');
    expect(WaveMatrixCell::query()->withoutGlobalScopes()->count())->toBe(0);
    AI::call($w, 'PATCH', "drafts/{$over}", [$field => str_repeat('a', 140)])->assertOk()->assertJsonPath('data.too_long', []);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$fits, $over]])->assertOk();
    expect(WaveMatrixCell::query()->withoutGlobalScopes()->count())->toBe(2);
})->with(['message_line', 'rationale']);

it('a line or a reason that names a USP or a persona by a code is kept and marked, and refused until a person wrote it out (walk fix F6)', function (string $field, string $text): void {
    $w = matrixWorld();
    [$clean, $coded] = matrixDrafts($w, [['usp' => 'U1'], ['usp' => 'U2', $field => $text]]);
    $page = AI::call($w, 'GET', $w['sk'])->assertOk();
    expect(array_column($page->json('data.drafts'), 'has_code'))->toBe([[], [$field]])->and($page->json('data.drafts.1.content.'.$field))->toBe($text);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$clean, $coded]])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.draft_has_code');
    expect(WaveMatrixCell::query()->withoutGlobalScopes()->count())->toBe(0);
    // Another field changed: the code still stands there.
    AI::call($w, 'PATCH', "drafts/{$coded}", ['level' => 'support'])->assertOk()->assertJsonPath('data.has_code', [$field]);
    AI::call($w, 'PATCH', "drafts/{$coded}", [$field => 'She cooks at night, so Full until lunch leads'])->assertOk()->assertJsonPath('data.has_code', []);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$clean, $coded]])->assertOk();
    expect(WaveMatrixCell::query()->withoutGlobalScopes()->count())->toBe(2);
})->with([
    'the one Pedram saw' => ['rationale', 'She cooks at night, so U2 leads'], 'in the line' => ['message_line', 'Made for P1'],
    'by its place' => ['rationale', 'Weaker than the second USP'], 'by its number' => ['rationale', 'Goes with USP 2 for persona #1'],
]);

it('a code that stands in the brand\'s own words is no mistake; the next one is', function (): void {
    $w = matrixWorld();
    $w['u2']->update(['explainer' => 'The P3 pot keeps it warm.']);
    $drafts = matrixDrafts($w, [['usp' => 'U1', 'message_line' => 'The P3 pot, warm till noon'], ['usp' => 'U2', 'message_line' => 'The P4 pot']]);
    expect(array_column(AI::call($w, 'GET', $w['sk'])->json('data.drafts'), 'has_code'))->toBe([[], ['message_line']]);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$drafts[0]]])->assertOk();
});

it('a draft from before the checks were kept is judged without them', function (): void {
    $w = matrixWorld();
    matrixDrafts($w, [['usp' => 'U1', 'rationale' => 'U2 is weaker']]);
    AiDraft::query()->withoutGlobalScopes()->update(['checks' => null]);
    expect(AI::call($w, 'GET', $w['sk'])->json('data.drafts.0.has_code'))->toBe(['rationale']);
});

it('what is and what is not a code of ours', function (string $text, array $codes): void {
    expect(InternalCodes::in($text))->toBe($codes);
})->with([
    ['so U2 leads', ['U2']], ["U2's reason, then P1.", ['U2', 'P1']], ['(U12)', ['U12']], ['usp_3 and USP no. 4', ['USP_3', 'USP NO. 4']], ['Persona 1', ['PERSONA 1']],
    ['the First persona', ['FIRST PERSONA']], ['For a persona 35 to 50', []], ['The P20 phone', []], ['Vitamin B12', []], ['a P2P loan', []], ['Use it 2 times', []],
    ['Two USPs', []], ['', []], ['UP2 you', []],
]);

it('an approved matrix refuses the draft and the accepting, for its own market only', function (): void {
    $w = matrixWorld();
    C::persona($w, 'RO');
    matrixByHand($w, $w['u1']->ulid, 'Mine');
    $drafts = matrixDrafts($w, [['usp' => 'U2']]);
    AI::approve($w, 'matrix', $w['mkid']['SK']);

    AI::call($w, 'POST', $w['sk'])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.section_approved');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => $drafts])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.section_approved');
    expect(WaveMatrixCell::query()->withoutGlobalScopes()->count())->toBe(1);
    AI::call($w, 'GET', $w['sk'])->assertJsonPath('data.approved', true)->assertJsonPath('data.client_sees', true);
    AI::call($w, 'GET', 'matrix/'.$w['mk']['RO'])->assertJsonPath('data.approved', false)->assertJsonPath('data.client_sees', false);
    AI::call($w, 'POST', 'matrix/'.$w['mk']['RO'])->assertStatus(202);   // control
});

it('without personas or USPs there is nothing to go on; a market of another wave is not found', function (): void {
    $w = AI::world();
    AI::call($w, 'POST', 'matrix/'.$w['mk']['SK'])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.nothing_to_go_on');
    AI::call($w, 'POST', 'matrix/'.S::NO_MARKET)->assertNotFound();
    AI::call($w, 'GET', 'matrix/'.S::NO_MARKET)->assertNotFound();
});

it('a USP or a persona that was deleted takes its drafts with it', function (): void {
    $w = matrixWorld();
    [$one, $two] = matrixDrafts($w, [['usp' => 'U1'], ['usp' => 'U2']]);
    $w['u1']->delete();
    expect(AI::waiting())->toBe([$two]);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$one]])->assertNotFound();
    AI::call($w, 'GET', $w['sk'])->assertOk()->assertJsonPath('data.changed_since', true);
});

it('drafts of two sections are not accepted in one press', function (): void {
    $w = matrixWorld();
    $cells = matrixDrafts($w, [['usp' => 'U1']]);
    AI::ask($w);
    $usp = AiDraft::query()->withoutGlobalScopes()->where('kind', 'usps')->orderBy('position')->firstOrFail()->ulid;
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$cells[0], $usp]])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.drafts_mixed');
});

it('a cell that answers with a low level needs no line, the others do, also when a person changes the draft', function (): void {
    $w = matrixWorld();
    [$low] = matrixDrafts($w, [['usp' => 'U1', 'level' => 'low', 'message_line' => null, 'rationale' => null]]);
    AI::call($w, 'PATCH', "drafts/{$low}", ['level' => 'priority'])->assertStatus(422);
    AI::call($w, 'PATCH', "drafts/{$low}", ['level' => 'priority', 'message_line' => 'A line now'])->assertOk()->assertJsonPath('data.content.level', 'priority');
});

it('a bad answer saves nothing', function (array $cells): void {
    $w = matrixWorld();
    matrixByHand($w, $w['u1']->ulid, 'Mine');
    AI::fake()->then(AI::cellAnswer(array_values($cells)), AI::cellAnswer(array_values($cells)));
    $run = AI::ask($w, $w['sk']);
    expect($run->state->value)->toBe('failed')->and($run->failure_code)->toBe('bad_answer')->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'none' => [[]],
    'the cell a person wrote' => [[['usp' => 'U1']]],
    'a USP that does not exist' => [[['usp' => 'U9']]],
    'a persona that does not exist' => [[['persona' => 'P2', 'usp' => 'U2']]],
    'a level that does not exist' => [[['usp' => 'U2', 'level' => 'approved']]],
    'priority without a line' => [[['usp' => 'U2', 'message_line' => null]]],
    'more cells than asked' => [[['usp' => 'U2'], ['usp' => 'U2']]],
    'one field more' => [[['usp' => 'U2', 'locked' => true]]],
]);

it('the same cell twice is a bad answer', function (): void {
    $w = matrixWorld();
    $twice = AI::cellAnswer([['usp' => 'U2'], ['usp' => 'U2']]);
    AI::fake()->then($twice, $twice);
    expect(AI::ask($w, $w['sk'])->failure_code)->toBe('bad_answer');
});
