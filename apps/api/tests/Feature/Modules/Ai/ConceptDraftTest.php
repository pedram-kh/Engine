<?php

declare(strict_types=1);

use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Enums\ConceptOrigin;
use App\Modules\Strategy\Enums\FunnelStage;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptUsp;
use App\Modules\Strategy\StrategyLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Laravel\Pennant\Feature;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\Pl92Fixtures as X;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-9.2: drafts of the concepts of one market. Accepting only adds a concept, as if a person had made it, with the mark `ai`. */

beforeEach(function (): void {
    Queue::fake();
    Sleep::fake();
});

it('asks for at least three, and accepting one adds a concept with its persona, its USPs and the mark of the AI', function (): void {
    $w = X::world();
    AI::fake()->then(X::conceptAnswer([
        ['title' => 'From the draft', 'usps' => ['U2', 'U1'], 'funnel_stage' => 'mofu', 'product' => 'Oat Cup'], ['title' => 'Second'], ['title' => 'Third'],
    ]));
    $run = AI::ask($w, $w['concepts']);
    expect($run->state->value)->toBe('done')->and(AI::fake()->requests[0]->instructions)->toContain('Write exactly 3 concepts');

    $page = AI::call($w, 'GET', $w['concepts'])->assertOk();
    $first = $page->json('data.drafts.0');
    expect($page->json('data.drafts'))->toHaveCount(3)->and($first['persona'])->toBe($w['persona']->ulid)->and($page->json('data.closed'))->toBeNull()
        ->and($page->json('data.approved'))->toBeFalse()->and($page->json('data.client_sees'))->toBeFalse()->and($page->json('data.changed_since'))->toBeFalse()
        ->and($first['content'])->toBe([
            'title' => 'From the draft', 'usps' => [$w['u2']->ulid, $w['u1']->ulid], 'funnel_stage' => 'mofu', 'product' => 'Oat Cup', 'angle' => 'An angle.', 'primary_message' => 'A message.',
            'hypothesis' => 'A reason.', 'hook' => 'A hook.', 'format_visual' => 'A picture.', 'key_points' => ['One', 'Two'], 'payoff' => 'An end.', 'cta' => 'A call.',
        ]);

    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$first['id']]], $w['manager'])->assertOk()->assertJsonPath('data.0.state', 'accepted');
    [$byHand, $made] = X::concepts();
    expect($made->only(['title', 'angle', 'primary_message', 'hypothesis', 'hook', 'format_visual', 'payoff', 'cta', 'product', 'key_points']))->toEqual([
        'title' => 'From the draft', 'angle' => 'An angle.', 'primary_message' => 'A message.', 'hypothesis' => 'A reason.', 'hook' => 'A hook.', 'format_visual' => 'A picture.',
        'payoff' => 'An end.', 'cta' => 'A call.', 'product' => 'Oat Cup', 'key_points' => ['One', 'Two'],
    ])->and($made->origin)->toBe(ConceptOrigin::Ai)->and($byHand->origin)->toBe(ConceptOrigin::Manual)->and($made->funnel_stage)->toBe(FunnelStage::Mofu)
        ->and($made->persona_id)->toBe($w['persona']->id)->and($made->market_id)->toBe($w['mkid']['SK'])
        ->and(WaveConceptUsp::query()->withoutGlobalScopes()->where('concept_id', $made->id)->orderBy('position')->pluck('usp_id')->all())->toBe([$w['u2']->id, $w['u1']->id])
        ->and(AiDraft::query()->withoutGlobalScopes()->where('ulid', $first['id'])->sole()->became_concept_id)->toBe($made->id);
    expect(AI::waiting())->toHaveCount(2)->and(AI::call($w, 'GET', $w['concepts'])->json('data.changed_since'))->toBeFalse();
    expect((array) AuditLog::query()->where('action', 'ai_drafts.accepted')->sole()->metadata)->toMatchArray(['market' => $w['mk']['SK'], 'ai_kind' => 'concepts', 'ai_drafts' => [$first['id']]]);
});

it('a concept from a draft is changed like any other, and keeps its mark', function (): void {
    $w = X::world();
    AI::fake()->then(X::conceptAnswer([['title' => 'Draft']]));
    AI::ask($w, $w['concepts']);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    $made = X::concepts()[1];
    S::call($w['staff'], 'PATCH', S::u($w, "concepts/{$made->ulid}"), ['title' => 'By a person'])->assertOk();
    expect(X::concepts()[1]->title)->toBe('By a person')->and(X::concepts()[1]->origin)->toBe(ConceptOrigin::Ai);
});

it('the agency is told which concept came from a draft, also after a person changed it; with the flag off no concept has the key', function (): void {
    $w = X::world();
    AI::fake()->then(X::conceptAnswer([['title' => 'Draft']]));
    AI::ask($w, $w['concepts']);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    $made = X::concepts()[1];
    $marks = static function () use ($w): array {
        $out = [];
        foreach (S::call($w['staff'], 'GET', S::u($w, 'concepts?market='.$w['mk']['SK']))->assertOk()->json('data') as $c) {
            $out[$c['attributes']['title']] = array_key_exists('from_ai', $c['attributes']) ? $c['attributes']['from_ai'] : 'no key';
        }

        return $out;
    };
    expect($marks())->toBe(['One cup, one lift' => false, 'Draft' => true]);
    S::call($w['staff'], 'PATCH', S::u($w, "concepts/{$made->ulid}"), ['title' => 'By a person'])->assertOk()->assertJsonPath('data.attributes.from_ai', true);
    expect($marks())->toBe(['One cup, one lift' => false, 'By a person' => true]);
    Feature::deactivate(AiEnabled::NAME);
    expect($marks())->toBe(['One cup, one lift' => 'no key', 'By a person' => 'no key']);
});

it('a draft is edited one field at a time with the rules of a concept; its USPs are not changed there', function (): void {
    $w = X::world();
    AI::fake()->then(X::conceptAnswer([['title' => 'Draft']]));
    AI::ask($w, $w['concepts']);
    [$id] = AI::waiting();
    $edit = static fn (array $body) => AI::call($w, 'PATCH', "drafts/{$id}", $body);
    $edit(['title' => '  Mine ', 'key_points' => ['A', 'B', 'C'], 'usps' => [], 'persona' => 'x'])->assertOk()->assertJsonPath('data.content.title', 'Mine')
        ->assertJsonPath('data.content.key_points', ['A', 'B', 'C'])->assertJsonPath('data.content.usps', [$w['u1']->ulid])->assertJsonPath('data.edited', true);
    $edit(['title' => ''])->assertStatus(422);
    $edit(['funnel_stage' => 'top'])->assertStatus(422);
    $edit(['key_points' => array_fill(0, StrategyLimits::CONCEPT_KEY_POINTS + 1, 'x')])->assertStatus(422);
    $edit(['key_points' => ['Fine', str_repeat('x', StrategyLimits::CONCEPT_KEY_POINT + 1)]])->assertStatus(422);
    $edit(['hook' => str_repeat('x', StrategyLimits::CONCEPT_HOOK + 1)])->assertStatus(422);
    $edit(['hook' => str_repeat('x', StrategyLimits::CONCEPT_HOOK)])->assertOk();   // control
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$id]])->assertOk()->assertJsonPath('data.0.state', 'accepted_edited');
    expect(X::concepts()[1]->title)->toBe('Mine');
});

it('a list is judged point by point: one too long, or one with a code, marks the field and is refused until it is changed', function (array $points, string $mark, string $code): void {
    $w = X::world();
    AI::fake()->then(X::conceptAnswer([['key_points' => $points]]));
    AI::ask($w, $w['concepts']);
    [$id] = AI::waiting();
    expect(AI::call($w, 'GET', $w['concepts'])->json("data.drafts.0.{$mark}"))->toBe(['key_points']);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$id]])->assertStatus(422)->assertJsonPath('errors.0.code', $code);
    AI::call($w, 'PATCH', "drafts/{$id}", ['key_points' => ['Short']])->assertOk()->assertJsonPath("data.{$mark}", []);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$id]])->assertOk();
})->with([
    'too long' => [['Fine', str_repeat('x', StrategyLimits::CONCEPT_KEY_POINT + 1)], 'too_long', 'ai.draft_too_long'],
    'a code' => [['Fine', 'U2 leads'], 'has_code', 'ai.draft_has_code'],
]);

it('no more are asked for than the market has room for; with no room or no persona nothing is asked', function (): void {
    $w = X::world();
    WaveConcept::factory()->count(StrategyLimits::CONCEPT_MAX_PER_MARKET - 2)->create(['wave_id' => $w['wave']->id, 'agency_id' => $w['agency']->id, 'market_id' => $w['mkid']['SK'], 'persona_id' => $w['persona']->id]);
    AI::ask($w, $w['concepts']);
    expect(AI::fake()->requests[0]->instructions)->toContain('Write exactly 1 concepts');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    AI::call($w, 'POST', $w['concepts'])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');
    AI::call($w, 'POST', 'concepts/'.$w['mk']['RO'])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.nothing_to_go_on');   // no persona there
});

it('without a USP nothing is asked', function (): void {
    $w = X::world();
    X::deleteUsps($w, 'u1', 'u2');
    AI::call($w, 'POST', $w['concepts'])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.nothing_to_go_on');
});

it('one idea per persona, and never more than six at once', function (int $personas, int $asked): void {
    $w = X::world();
    for ($i = 1; $i < $personas; $i++) {
        C::persona($w);
    }
    AI::ask($w, $w['concepts']);
    expect(AI::fake()->requests[0]->instructions)->toContain("Write exactly {$asked} concepts")->and(AI::waiting())->toHaveCount($asked);
})->with([[1, 3], [3, 3], [5, 5], [8, 6]]);

it('a wrong answer is refused whole: an unknown persona, USP, stage or field, or no title', function (array $bad): void {
    $w = X::world();
    $answer = X::conceptAnswer([['title' => 'Good'], $bad]);
    AI::fake()->then($answer, $answer);
    $run = AI::ask($w, $w['concepts']);
    expect($run->state->value)->toBe('failed')->and($run->failure_code)->toBe('bad_answer')->and($run->attempts)->toBe(2)->and(AI::waiting())->toBe([]);
})->with([[['persona' => 'P2']], [['persona' => 'U1']], [['usps' => ['U3']]], [['usps' => ['P1']]], [['funnel_stage' => 'top']], [['extra' => 'x']], [['title' => '  ']], [['key_points' => array_fill(0, 9, 'x')]]]);

it('a product that is not one of the brand\'s is left out; a USP deleted since is left out when it is accepted', function (): void {
    $w = X::world();
    AI::fake()->then(X::conceptAnswer([['product' => 'Invented Bar', 'usps' => ['U1', 'U2']]]));
    AI::ask($w, $w['concepts']);
    expect(X::draft()->content)->toMatchArray(['product' => null]);
    X::deleteUsps($w, 'u1');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect(WaveConceptUsp::query()->withoutGlobalScopes()->where('concept_id', X::concepts()[1]->id)->pluck('usp_id')->all())->toBe([$w['u2']->id]);
});

it('the page says when the USPs, the personas or the matrix changed since', function (Closure $change): void {
    $w = X::world();
    AI::ask($w, $w['concepts']);
    expect(AI::call($w, 'GET', $w['concepts'])->json('data.changed_since'))->toBeFalse();
    $change($w);
    expect(AI::call($w, 'GET', $w['concepts'])->json('data.changed_since'))->toBeTrue();
})->with([
    'a USP' => [static fn (array $w) => $w['u1']->update(['title' => 'Changed'])], 'a persona' => [static fn (array $w) => $w['persona']->update(['title' => 'Changed'])],
    'a matrix line' => [static fn (array $w) => $w['persona']->cells()->update(['message_line' => 'Changed'])],
]);

it('the runs and drafts of two markets do not touch each other', function (): void {
    $w = X::world();
    C::persona($w, 'RO');
    AI::ask($w, $w['concepts']);
    $slovak = AI::waiting();
    $romanian = AI::ask($w, 'concepts/'.$w['mk']['RO']);
    expect($romanian->market_id)->toBe($w['mkid']['RO'])->and(array_column(AI::call($w, 'GET', $w['concepts'])->json('data.drafts'), 'id'))->toBe($slovak);
    AI::ask($w, $w['concepts']);
    expect(AiDraft::query()->withoutGlobalScopes()->whereIn('ulid', $slovak)->pluck('state')->map->value->unique()->all())->toBe(['replaced'])
        ->and(AI::call($w, 'GET', 'concepts/'.$w['mk']['RO'])->json('data.drafts'))->toHaveCount(3)->and(AiRun::query()->withoutGlobalScopes()->count())->toBe(3);
});
