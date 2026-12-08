<?php

declare(strict_types=1);

use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Models\BoardCardMovement;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\FootageSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.1 walk fix A7 (Pedram's ruling 2, tech-debt 140): a job back in the pool — given back by its editor, taken off by the agency, or
 * its editor removed from the agency. When none of the creator's jobs is in work any more (no editor, no cut uploaded), the board card
 * returns to the column it came from, and "Ask to re-film" is possible again. One job still in work, a cut uploaded (PL-7.2's states)
 * or a card moved on by hand keeps the card, and the re-film stays refused. Each "stays" has its "moves" control in the same world kind.
 */

/** @param  array<string, mixed>  $w */
function bpCard(array $w): BoardCard
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail();
}

/** @param  array<string, mixed>  $w */
function bpStage(array $w): ?string
{
    return bpCard($w)->column?->stage_key;
}

/** @param  array<string, mixed>  $w */
function bpPutCard(array $w, string $stage): void
{
    $card = bpCard($w);
    $column = BoardColumn::query()->withoutGlobalScopes()->where('board_id', $card->board_id)->where('stage_key', $stage)->firstOrFail();
    $card->update(['column_id' => $column->id]);
}

/**
 * @param  array<string, mixed>  $w
 * @return TestResponse<Response>
 */
function bpRefilm(array $w): TestResponse
{
    $first = Pl63Fixtures::reviewFiles($w)[0];

    return F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$first['clip']['id']}/refilm"), ['note' => 'Too dark.']);
}

/** @param  array<string, mixed>  $w */
function bpGiveBack(array $w, EditingJob $job, ?User $by = null): void
{
    F::as($by ?? $w['admin'])->postJson(F::jobUrl($w, $job, '/unassign'), ['revision' => F::fresh($job)->revision])->assertOk();
}

/** @param  array<string, mixed>  $w */
function bpRemove(array $w, User $member): void
{
    Feature::activate(MemberRemovalEnabled::NAME);
    $platform = User::factory()->createOne(['type' => UserType::PlatformAdmin, 'two_factor_confirmed_at' => now()]);
    Pl61Current::test()->actingAs($platform, 'web_admin')
        ->postJson("/api/v1/admin/agencies/{$w['agency']->ulid}/members/{$member->ulid}/remove", ['reason' => 'The contract ended this month.'])
        ->assertOk();
    // `actingAs(..., 'web_admin')` makes that guard the default; the agency calls that follow sign in on `web` again.
    app('auth')->shouldUse('web');
}

/**
 * A second job of the same creator, on a second script of the same brief, with `$editor` on it (or none) and `$state`.
 *
 * @param  array<string, mixed>  $w
 */
function bpSibling(array $w, ?User $editor, string $state): EditingJob
{
    [$script, $version] = Pl62Fixtures::script($w, $w['slot'], 'A second script');

    return EditingJob::query()->withoutGlobalScopes()->create([
        'agency_id' => $w['agency']->id, 'wave_id' => $w['wave']->id, 'brief_id' => $w['brief']->id, 'script_id' => $script->id,
        'script_version_id' => $version->id, 'creator_id' => $w['brief']->creator_id, 'editor_user_id' => $editor?->id,
        'assignment_source' => $editor === null ? null : EditingJob::SOURCE_CLAIMED, 'assigned_at' => $editor === null ? null : now(),
        'started_at' => now(), 'state' => $state, 'revision' => 0,
    ]);
}

it('give back, take off and removal each return the card to Submitted, with one history line and one audit entry, and re-film works again', function (): void {
    foreach (['the editor gives it back', 'the agency takes the editor off', 'the editor is removed'] as $how) {
        $w = F::approved();
        expect(bpStage($w))->toBe('submitted', $how);
        F::claim($w, $w['job'])->assertOk();
        expect(bpStage($w))->toBe('in_edits', $how);

        match ($how) {
            'the editor gives it back' => bpGiveBack($w, $w['job'], $w['editor']),
            'the agency takes the editor off' => bpGiveBack($w, $w['job']),
            'the editor is removed' => bpRemove($w, $w['editor']),
        };

        expect(F::fresh($w['job'])->editor_user_id)->toBeNull($how)->and(bpStage($w))->toBe('submitted', $how);
        $card = bpCard($w);
        $back = BoardCardMovement::query()->where('card_id', $card->id)->where('triggered_event_key', 'wave_creator.editing_returned')->get();
        expect($back)->toHaveCount(1, $how)->and($back->first()?->to_column_id)->toBe($card->column_id, $how);
        $audit = AuditLog::query()->where('action', 'wave_creator.card_moved')->get()->filter(static fn (AuditLog $a): bool => (F::meta($a)['trigger'] ?? null) === 'editing_returned' && (F::meta($a)['assignment_id'] ?? null) === $w['assignment']->id);
        expect($audit)->toHaveCount(1, $how);

        // Re-film is possible again: the footage goes back to the creator and the job waits.
        bpRefilm($w)->assertOk();
        expect(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::REFILM_ASKED, $how)
            ->and(F::fresh($w['job'])->state)->toBe(EditingJob::ON_HOLD, $how);
    }
});

it('the card returns to the column it came from, not always Submitted (it was in Filming)', function (): void {
    $w = F::approved();
    bpPutCard($w, 'filming');
    F::claim($w, $w['job'])->assertOk();
    expect(bpStage($w))->toBe('in_edits');
    bpGiveBack($w, $w['job']);
    expect(bpStage($w))->toBe('filming');
});

it('a new claim after the return moves the card to In edits again and refuses the re-film again', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    bpGiveBack($w, $w['job']);
    expect(bpStage($w))->toBe('submitted');
    F::claim($w, $w['job'], $w['editor2'])->assertOk();
    expect(bpStage($w))->toBe('in_edits');
    bpRefilm($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');
});

it('another job of the creator still has an editor: the card stays In edits and re-film stays refused; when that one goes back too, the card returns', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    $sibling = bpSibling($w, $w['editor2'], EditingJob::EDITING);

    bpGiveBack($w, $w['job']);
    expect(F::fresh($w['job'])->editor_user_id)->toBeNull()->and(bpStage($w))->toBe('in_edits');
    bpRefilm($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');

    // Control: the last one goes back, the card returns.
    bpGiveBack($w, $sibling);
    expect(bpStage($w))->toBe('submitted');
});

it('a job with a cut uploaded (PL-7.2 state, set here by hand) keeps the card In edits and refuses the re-film, even with no editor on it', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    EditingJob::query()->withoutGlobalScopes()->whereKey($w['job']->id)->update(['state' => EditingJob::IN_REVIEW]);

    bpGiveBack($w, $w['job']);
    $job = F::fresh($w['job']);
    expect($job->editor_user_id)->toBeNull()->and($job->state)->toBe(EditingJob::IN_REVIEW)->and(bpStage($w))->toBe('in_edits');

    // Even with the card moved back by hand, the job itself refuses the re-film (the rule PL-7.2 keeps).
    bpPutCard($w, 'submitted');
    bpRefilm($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');
    expect(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::APPROVED);
});

it('a card moved on by hand (to Client review) stays there after the give-back, and re-film stays refused', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    bpPutCard($w, 'client_review');

    bpGiveBack($w, $w['job']);
    expect(F::fresh($w['job'])->editor_user_id)->toBeNull()->and(bpStage($w))->toBe('client_review');
    expect(BoardCardMovement::query()->where('card_id', bpCard($w)->id)->where('triggered_event_key', 'wave_creator.editing_returned')->count())->toBe(0);
    bpRefilm($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');
});
