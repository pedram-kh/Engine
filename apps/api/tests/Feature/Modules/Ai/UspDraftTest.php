<?php

declare(strict_types=1);

use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\StrategyLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Support\ConceptFixtures;
use Tests\Support\Pl91Fixtures as AI;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1: USP drafts: read, change, accept, throw away. A person accepts every one (ruling Q3); accepting only ADDS a USP.
 */

beforeEach(function (): void {
    Queue::fake();
    Sleep::fake();
});

/** @return list<string> the ulids of the waiting drafts */
function uspDrafts(array $w, int $n = 3): array
{
    AI::fake()->then(AI::uspAnswer(array_map(static fn (int $i): array => ['title' => 'Draft '.$i, 'explainer' => 'Why '.$i], range(1, $n))));
    expect(AI::ask($w)->state->value)->toBe('done');

    return AI::waiting();
}

it('accepting adds USPs after the ones a person wrote, records who and when, and changes none of theirs', function (): void {
    $w = AI::world();
    $mine = ConceptFixtures::usp($w, 'Written by hand');
    $before = $mine->fresh()?->getAttributes();
    [$one, $two, $three] = uspDrafts($w);

    $r = AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$two, $one]], $w['manager'])->assertOk();
    $usps = WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->orderBy('position')->get();
    expect($usps->pluck('title')->all())->toBe(['Written by hand', 'Draft 1', 'Draft 2'])->and($usps[0]?->getAttributes())->toEqual($before)
        ->and(array_column($r->json('data'), 'state'))->toBe(['accepted', 'accepted'])->and(array_column($r->json('data'), 'became'))->toBe([$usps[1]?->ulid, $usps[2]?->ulid]);

    $draft = AiDraft::query()->withoutGlobalScopes()->where('ulid', $one)->firstOrFail();
    expect($draft->decided_by_user_id)->toBe($w['manager']->id)->and($draft->decided_at)->not->toBeNull()->and($draft->became_usp_id)->toBe($usps[1]?->id);
    $audit = AuditLog::query()->where('action', 'ai_drafts.accepted')->sole();
    expect($audit->actor_id)->toBe($w['manager']->id)->and((array) $audit->metadata)->toEqual(['wave' => $w['wave']->ulid, 'market' => null, 'ai_kind' => 'usps', 'ai_drafts' => [$one, $two], 'wave_creator' => null, 'script' => null, 'language' => null]);
    expect(AI::waiting())->toBe([$three]);
});

it('a person changes a draft before accepting it, and the line says it was changed', function (): void {
    $w = AI::world();
    [$one] = uspDrafts($w, 1);
    AI::call($w, 'PATCH', "drafts/{$one}", ['title' => 'My own words'])->assertOk()->assertJsonPath('data.content.title', 'My own words')->assertJsonPath('data.content.explainer', 'Why 1')->assertJsonPath('data.edited', true);
    AI::call($w, 'PATCH', "drafts/{$one}", ['title' => str_repeat('x', StrategyLimits::USP_TITLE + 1)])->assertStatus(422);
    AI::call($w, 'PATCH', "drafts/{$one}", ['title' => ' '])->assertStatus(422);
    AI::call($w, 'PATCH', "drafts/{$one}", ['state' => 'accepted', 'wave_id' => 1])->assertOk()->assertJsonPath('data.state', 'proposed');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$one]])->assertOk()->assertJsonPath('data.0.state', 'accepted_edited');
    expect(WaveUsp::query()->withoutGlobalScopes()->sole()->title)->toBe('My own words');
});

it('a draft that was accepted or thrown away is not changed, accepted or thrown away again; all or nothing', function (): void {
    $w = AI::world();
    [$one, $two, $three] = uspDrafts($w);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$one]])->assertOk();
    AI::call($w, 'POST', 'drafts/throw-away', ['drafts' => [$two]])->assertOk()->assertJsonPath('data.0.state', 'thrown_away');
    foreach ([$one, $two] as $gone) {
        AI::call($w, 'PATCH', "drafts/{$gone}", ['title' => 'x'])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.draft_decided');
        AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$three, $gone]])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.draft_decided');
        AI::call($w, 'POST', 'drafts/throw-away', ['drafts' => [$three, $gone]])->assertStatus(409);
    }
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$three, '01HZZZZZZZZZZZZZZZZZZZZZZZ']])->assertNotFound();
    expect(AI::waiting())->toBe([$three])->and(WaveUsp::query()->withoutGlobalScopes()->count())->toBe(1);
    expect(AuditLog::query()->where('action', 'ai_drafts.thrown_away')->sole()->metadata)->toEqual(['wave' => $w['wave']->ulid, 'ai_drafts' => [$two]]);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$three]])->assertOk();   // control
});

it('an approved section refuses a new draft and refuses the accepting of an old one; a person can still throw it away', function (): void {
    $w = AI::world();
    [$one] = uspDrafts($w, 1);
    AI::approve($w, 'usps');
    $usps = WaveUsp::query()->withoutGlobalScopes()->count();

    AI::call($w, 'GET', 'usps')->assertOk()->assertJsonPath('data.approved', true)->assertJsonPath('data.client_sees', true);
    AI::call($w, 'POST', 'usps')->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.section_approved');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$one]])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.section_approved');
    expect(WaveUsp::query()->withoutGlobalScopes()->count())->toBe($usps)->and(AI::waiting())->toBe([$one])->and(AiRun::query()->withoutGlobalScopes()->count())->toBe(1);
    AI::call($w, 'POST', 'drafts/throw-away', ['drafts' => [$one]])->assertOk();
});

it('a new set takes the place of the drafts nobody decided on; decided ones stay', function (): void {
    $w = AI::world();
    [$one, $two] = uspDrafts($w, 2);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$one]])->assertOk();
    $new = uspDrafts($w, 1);
    expect(AI::waiting())->toBe($new);
    $states = AiDraft::query()->withoutGlobalScopes()->get()->mapWithKeys(static fn (AiDraft $d): array => [$d->ulid => $d->state->value]);
    expect($states[$one])->toBe('accepted')->and($states[$two])->toBe('replaced');
});

it('the page says when the USPs were changed after the drafts were written', function (): void {
    $w = AI::world();
    [$one] = uspDrafts($w, 2);
    AI::call($w, 'GET', 'usps')->assertJsonPath('data.changed_since', false);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$one]])->assertOk();
    AI::call($w, 'GET', 'usps')->assertJsonPath('data.changed_since', false);   // accepting one of the set is not a change of its basis
    ConceptFixtures::usp($w, 'Added meanwhile');
    AI::call($w, 'GET', 'usps')->assertJsonPath('data.changed_since', true);
});

it('asks only for as many as there is room for, refuses when the list is full, and never goes over the limit', function (): void {
    $w = AI::world();
    for ($i = 0; $i < StrategyLimits::USP_MAX - 2; $i++) {
        ConceptFixtures::usp($w, 'USP '.$i);
    }
    $drafts = uspDrafts($w, 2);
    expect(AI::fake()->requests[0]->instructions)->toContain('Write exactly 2 USPs');
    ConceptFixtures::usp($w, 'One more by hand');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => $drafts])->assertStatus(422)->assertJsonPath('errors.0.code', 'usp.max_reached');
    expect(WaveUsp::query()->withoutGlobalScopes()->count())->toBe(StrategyLimits::USP_MAX - 1)->and(AI::waiting())->toBe($drafts);   // all or nothing
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$drafts[0]]])->assertOk();
    AI::call($w, 'POST', 'usps')->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');
});

it('a brand with a name and nothing else is refused: there is nothing to go on', function (): void {
    $w = AI::world();
    $w['brand']->update(['description' => null]);
    ConceptFixtures::usp($w, 'Already there, nothing to write from');
    AI::call($w, 'POST', 'usps')->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.nothing_to_go_on');
    expect(AiRun::query()->withoutGlobalScopes()->whereIn('state', ['asked', 'running', 'done'])->count())->toBe(0);
    AI::answers($w, ['core_benefit' => ['text' => 'Soft hands.']]);
    AI::call($w, 'POST', 'usps')->assertStatus(202);   // control
});

it('a bad answer saves nothing', function (string $answer): void {
    $w = AI::world();
    AI::fake()->then($answer, $answer);
    $run = AI::ask($w);
    expect($run->state->value)->toBe('failed')->and($run->failure_code)->toBe('bad_answer')->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'words' => ['Here are your USPs!'],
    'a list' => ['[]'],
    'empty' => ['{"usps":[]}'],
    'another key beside' => [fn () => substr(AI::uspAnswer([[]]), 0, -1).',"note":"x"}'],
    'a field missing' => ['{"usps":[{"title":"a","explainer":"b","creative_angle":"c"}]}'],
    'a field too many' => [fn () => AI::uspAnswer([['approved' => 'yes']])],
    'a title that is only a link' => [fn () => AI::uspAnswer([['title' => 'https://example.test/x']])],
    'a number in place of a text' => [fn () => AI::uspAnswer([['title' => 7]])],
    'more than there is room for' => [fn () => AI::uspAnswer(array_fill(0, StrategyLimits::USP_MAX + 1, []))],
]);

it('one text that is too long does not spoil the answer: the draft is kept, marked, and refused until it fits (ruling R2)', function (string $field, int $max): void {
    $w = AI::world();
    $long = str_repeat('é', $max + 1);
    AI::fake()->then(AI::uspAnswer([['title' => 'Fits'], [$field => $long]]));
    $run = AI::ask($w);
    expect($run->state->value)->toBe('done')->and($run->attempts)->toBe(1)->and($run->failure_code)->toBeNull();   // no second attempt is paid for it
    [$fits, $over] = AI::waiting();

    $page = AI::call($w, 'GET', 'usps')->assertOk();
    expect(array_column($page->json('data.drafts'), 'too_long'))->toBe([[], [$field]])->and($page->json("data.drafts.1.content.{$field}"))->toBe($long);

    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$over]])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.draft_too_long');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$fits, $over]])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.draft_too_long');   // all or nothing
    expect(WaveUsp::query()->withoutGlobalScopes()->count())->toBe(0)->and(AI::waiting())->toBe([$fits, $over]);

    AI::call($w, 'PATCH', "drafts/{$over}", [$field => $long.'!'])->assertStatus(422);   // what a person types must fit
    AI::call($w, 'PATCH', "drafts/{$over}", [$field => str_repeat('é', $max)])->assertOk()->assertJsonPath('data.too_long', [])->assertJsonPath('data.edited', true);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$fits, $over]])->assertOk();
    expect(WaveUsp::query()->withoutGlobalScopes()->count())->toBe(2);
})->with([
    'title' => ['title', StrategyLimits::USP_TITLE], 'explainer' => ['explainer', StrategyLimits::USP_EXPLAINER],
    'creative angle' => ['creative_angle', StrategyLimits::USP_CREATIVE_ANGLE], 'copy line' => ['copy_seed', StrategyLimits::USP_COPY_SEED],
]);

it('two texts too long are shortened one after the other; a draft too long can be thrown away', function (): void {
    $w = AI::world();
    AI::fake()->then(AI::uspAnswer([['title' => str_repeat('a', StrategyLimits::USP_TITLE + 1), 'copy_seed' => str_repeat('b', StrategyLimits::USP_COPY_SEED + 1)]]));
    AI::ask($w);
    [$one] = AI::waiting();
    AI::call($w, 'PATCH', "drafts/{$one}", ['title' => 'Short now'])->assertOk()->assertJsonPath('data.too_long', ['copy_seed']);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$one]])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.draft_too_long');
    AI::call($w, 'POST', 'drafts/throw-away', ['drafts' => [$one]])->assertOk();
    expect(WaveUsp::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('a text at its exact length is accepted as it is', function (): void {
    $w = AI::world();
    AI::fake()->then(AI::uspAnswer([['title' => str_repeat('é', StrategyLimits::USP_TITLE)]]));
    expect(AI::ask($w)->state->value)->toBe('done');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect(WaveUsp::query()->withoutGlobalScopes()->sole()->title)->toBe(str_repeat('é', StrategyLimits::USP_TITLE));
});
