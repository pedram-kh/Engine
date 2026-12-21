<?php

declare(strict_types=1);

use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Enums\ShotType;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\StrategyLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Laravel\Pennant\Feature;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\Pl92Fixtures as X;
use Tests\Support\ScriptFixtures as F;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.2: the draft of one script for a creator's place. A new one, or the empty parts of a script that is Draft. A text a person wrote is never
 * changed by it.
 */

beforeEach(function (): void {
    Queue::fake();
    Sleep::fake();
});

/** One new-script draft with two lines. @return array<string, mixed> */
function scriptWorld(array $hooks = ['Hook one', 'Hook two', 'Hook three'], array $lines = ['Line one', 'Line two'], array $body = []): array
{
    $w = X::world();
    AI::fake()->then(X::scriptAnswer($hooks, $lines));
    $run = AI::ask($w, $w['new'], $body + X::from($w));
    expect($run->state->value)->toBe('done', (string) $run->failure_code);

    return $w + ['draft' => AI::waiting()[0]];
}

it('a new script: the draft is on the creator\'s page, and accepting it makes the script with its hooks, lines and length', function (): void {
    $w = scriptWorld(body: ['duration_seconds' => 45]);
    $page = AI::call($w, 'GET', $w['new'])->assertOk();
    expect($page->json('data.product'))->toBe(['line' => 'Oat Cup', 'names' => ['Oat Cup']])->and($page->json('data.run.concept'))->toBe($w['concept'])
        ->and($page->json('data.client_sees'))->toBeFalse()->and($page->json('data.drafts.0.content'))->toMatchArray([
            'duration_seconds' => 45, 'hook_1_audio' => 'Hook one', 'hook_1_overlay' => 'On: Hook one', 'hook_1_visual' => 'See: Hook one', 'hook_1_shot' => 'creator_to_camera',
            'hook_3_audio' => 'Hook three', 'line_1_text' => 'Line one', 'line_1_cta' => false, 'line_2_cta' => true,
        ]);
    expect(WaveScript::query()->withoutGlobalScopes()->count())->toBe(0);

    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]], $w['manager'])->assertOk()->assertJsonPath('data.0.state', 'accepted');
    $script = WaveScript::query()->withoutGlobalScopes()->sole();
    expect($script->wave_creator_id)->toBe($w['slot']->id)->and($script->status)->toBe(ScriptStatus::Draft)->and($script->duration_seconds)->toBe(45)
        ->and(X::texts($script))->toBe([
            ['hook_1_audio', 'Hook one', 'ai'], ['hook_1_overlay', 'On: Hook one', 'ai'], ['hook_2_audio', 'Hook two', 'ai'], ['hook_2_overlay', 'On: Hook two', 'ai'],
            ['hook_3_audio', 'Hook three', 'ai'], ['hook_3_overlay', 'On: Hook three', 'ai'], ['line_1', 'Line one', 'ai'], ['line_2', 'Line two', 'ai'],
        ]);
    $lines = WaveScriptLine::query()->withoutGlobalScopes()->orderBy('position')->get();
    expect($lines->pluck('cta')->all())->toBe([false, true])->and($lines[0]?->shot_type)->toBe(ShotType::CreatorToCamera->value)->and($lines[0]?->visual_description)->toBe('See: Line one')
        ->and(AiDraft::query()->withoutGlobalScopes()->sole()->became_script_id)->toBe($script->id);
    expect((array) AuditLog::query()->where('action', 'ai_run.asked')->sole()->metadata)->toEqual([
        'wave' => $w['wave']->ulid, 'market' => $w['mk']['SK'], 'ai_kind' => 'scripts', 'with_file' => false, 'wave_creator' => $w['slot']->ulid, 'script' => null, 'concept' => $w['concept'], 'language' => null,
    ]);
});

it('a script that exists: only its empty hooks and, when no line has a word, its lines are asked for; what a person wrote stays', function (): void {
    $w = X::world();
    $script = F::script($w['slot']);
    [$a, $b] = F::hooksOf($script);
    F::text($a, 'audio', 'A person wrote hook A');
    F::text($b, 'overlay', 'Iba po slovensky', 'sk');   // written in another language only: not empty
    F::line($script, 0);                                  // an empty line that is there is used
    WaveScriptHook::query()->withoutGlobalScopes()->where('script_id', $script->id)->where('position', 2)->update(['visual_description' => 'A person saw this']);

    AI::fake()->then(X::scriptAnswer(['For hook C'], ['Line one', 'Line two']));
    AI::ask($w, "scripts/{$script->ulid}", X::from($w));
    expect(AI::fake()->requests[0]->instructions)->toContain('hooks: exactly 1,')->and(AI::fake()->requests[0]->data)->toContain('A person wrote hook A');   // ruling D1
    expect(array_keys(AI::call($w, 'GET', "scripts/{$script->ulid}")->json('data.drafts.0.content')))->toBe([...array_map(static fn (string $f): string => 'hook_3_'.$f, ['audio', 'overlay', 'visual', 'shot']), ...array_map(static fn (string $f): string => 'line_1_'.$f, ['text', 'visual', 'shot', 'cta']),
        ...array_map(static fn (string $f): string => 'line_2_'.$f, ['text', 'visual', 'shot', 'cta'])]);

    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect(X::texts($script))->toBe([
        ['hook_1_audio', 'A person wrote hook A', 'manual'], ['hook_3_audio', 'For hook C', 'ai'], ['hook_3_overlay', 'On: For hook C', 'ai'], ['line_1', 'Line one', 'ai'], ['line_2', 'Line two', 'ai'],
    ])->and(WaveScript::query()->withoutGlobalScopes()->count())->toBe(1);
    $c = WaveScriptHook::query()->withoutGlobalScopes()->where('script_id', $script->id)->where('position', 2)->sole();
    expect($c->visual_description)->toBe('A person saw this')->and($c->shot_type)->toBe(ShotType::CreatorToCamera->value);
});

it('with lines in the script only hooks are asked for, with every hook written only lines; with nothing empty nothing is asked', function (): void {
    $w = X::world();
    $script = F::script($w['slot']);
    F::line($script, 0, 'A person wrote a line');
    AI::ask($w, "scripts/{$script->ulid}", X::from($w));
    expect(AI::fake()->requests[0]->instructions)->toContain('hooks: exactly 3,')->toContain('lines: an empty list');
    foreach (F::hooksOf($script) as $hook) {
        F::text($hook, 'audio', 'Written');
    }
    AI::call($w, 'POST', "scripts/{$script->ulid}", X::from($w))->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');
    DB::table('wave_script_line_texts')->delete();
    AI::ask($w, "scripts/{$script->ulid}", X::from($w));
    expect(AI::fake()->requests[1]->instructions)->toContain('hooks: an empty list')->toContain('lines: three to eight');
});

/** Hooks A and B written; line 1 and 3 written by a person, 2 and 4 empty. @return array<string, mixed> with `script`, `url` and `lines` (ulids) */
function gapWorld(): array
{
    $w = X::world();
    $script = F::script($w['slot']);
    [$a, $b] = F::hooksOf($script);
    F::text($a, 'audio', 'Hook A by hand');
    F::text($b, 'audio', 'Hook B by hand');
    $lines = [F::line($script, 0, 'Line 1 by hand'), F::line($script, 1), F::line($script, 2, 'Line 3 by hand'), F::line($script, 3, cta: true)];

    return $w + ['script' => $script, 'url' => "scripts/{$script->ulid}", 'lines' => array_map(static fn (WaveScriptLine $l): string => $l->ulid, $lines)];
}

it('ruling D1: with some lines written, each EMPTY line gets a text in its own place and no line is added; what stands there goes along and stays', function (): void {
    $w = gapWorld();
    [$l1, $l2, $l3, $l4] = $w['lines'];
    expect(AI::call($w, 'GET', $w['url'])->json('data.open'))->toBe(['gaps' => [$l2, $l4], 'hooks' => [3], 'lines' => false]);
    AI::fake()->then(X::scriptAnswer(['For hook C'], ['For line 2', 'For line 4']));
    AI::ask($w, $w['url'], X::from($w));
    expect(AI::fake()->requests[0]->instructions)->toContain('lines: exactly 2, one for each line')->toContain('hooks: exactly 1,')
        ->and(array_column(X::sent()['script_so_far']['lines'], 'write'))->toBe([false, true, false, true]);
    $content = (array) AI::call($w, 'GET', $w['url'])->json('data.drafts.0.content');
    expect(array_keys($content))->toBe([
        'hook_3_audio', 'hook_3_overlay', 'hook_3_visual', 'hook_3_shot', "line_{$l2}_text", "line_{$l2}_visual", "line_{$l2}_shot", "line_{$l2}_cta", "line_{$l4}_text", "line_{$l4}_visual", "line_{$l4}_shot", "line_{$l4}_cta",
    ])->and($content["line_{$l2}_text"])->toBe('For line 2')->and($content["line_{$l4}_text"])->toBe('For line 4');

    // Somebody moves the lines meanwhile: a text stays with its own line.
    WaveScriptLine::query()->withoutGlobalScopes()->where('ulid', $l4)->update(['position' => 9]);
    AI::call($w, 'PATCH', 'drafts/'.AI::waiting()[0], ["line_{$l4}_cta" => false])->assertOk();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect(X::texts($w['script']))->toBe([
        ['hook_1_audio', 'Hook A by hand', 'manual'], ['hook_2_audio', 'Hook B by hand', 'manual'], ['hook_3_audio', 'For hook C', 'ai'], ['hook_3_overlay', 'On: For hook C', 'ai'],
        ['line_1', 'Line 1 by hand', 'manual'], ['line_2', 'For line 2', 'ai'], ['line_3', 'Line 3 by hand', 'manual'], ['line_4', 'For line 4', 'ai'],
    ])->and(WaveScriptLine::query()->withoutGlobalScopes()->count())->toBe(4);
    expect(WaveScriptLine::query()->withoutGlobalScopes()->where('ulid', $l4)->sole()->cta)->toBeTrue();   // set by a person on the empty line
    AI::call($w, 'POST', $w['url'], X::from($w))->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');
});

it('ruling D1: English is sent where there is some; a hook or a line written only in a language of the market is sent in that one, and is no gap', function (): void {
    $w = X::world();
    $script = F::script($w['slot']);
    [$a, $b] = F::hooksOf($script);
    F::text($a, 'audio', 'Hook A in English');
    F::text($a, 'audio', 'Háčik A po slovensky', 'sk');
    F::text($b, 'audio', 'Háčik B po slovensky', 'sk');
    F::lineText(F::line($script, 0, 'Line 1 in English'), 'Riadok 1 po slovensky', 'sk');
    F::lineText(F::line($script, 1), 'Riadok 2 po slovensky', 'sk');
    F::line($script, 2);
    AI::fake()->then(X::scriptAnswer(['For hook C'], ['For line 3']));
    AI::ask($w, "scripts/{$script->ulid}", X::from($w));
    $sent = X::sent()['script_so_far'];
    expect(array_map(static fn (array $h): array => [$h['write'], $h['audio'] ?? null], $sent['hooks']))->toBe([[false, 'Hook A in English'], [false, 'Háčik B po slovensky'], [true, null]])
        ->and(array_map(static fn (array $l): array => [$l['write'], $l['text'] ?? null], $sent['lines']))->toBe([[false, 'Line 1 in English'], [false, 'Riadok 2 po slovensky'], [true, null]]);
});

it('ruling D1: a gap somebody filled, or deleted, while the draft waited is named and refused; the other gap can be accepted', function (): void {
    $w = gapWorld();
    [, $l2, , $l4] = $w['lines'];
    AI::ask($w, $w['url'], X::from($w));
    F::lineText(WaveScriptLine::query()->withoutGlobalScopes()->where('ulid', $l2)->sole(), 'A person was faster');
    $taken = ["line_{$l2}_text", "line_{$l2}_visual"];
    expect(AI::call($w, 'GET', $w['url'])->json('data.drafts.0.place_taken'))->toBe($taken);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertStatus(409)->assertJsonPath('errors.0.meta.fields', $taken);
    WaveScriptLine::query()->withoutGlobalScopes()->where('ulid', $l4)->delete();
    expect(AI::call($w, 'GET', $w['url'])->json('data.drafts.0.place_taken'))->toBe([...$taken, "line_{$l4}_text", "line_{$l4}_visual"]);
    AI::call($w, 'PATCH', 'drafts/'.AI::waiting()[0], array_fill_keys([...$taken, "line_{$l4}_text", "line_{$l4}_visual"], null))->assertOk();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect(array_column(array_slice(X::texts($w['script']), 4), 1))->toBe(['Line 1 by hand', 'A person was faster', 'Line 3 by hand']);
});

it('ruling D1: the wrong number of lines for the gaps is a bad answer', function (array $lines): void {
    $w = gapWorld();
    $bad = X::scriptAnswer(['For hook C'], $lines);
    AI::fake()->then($bad, $bad);
    expect(AI::ask($w, $w['url'], X::from($w))->failure_code)->toBe('bad_answer')->and(AI::waiting())->toBe([]);
})->with([[['One']], [['One', 'Two', 'Three']], [[]]]);

it('the page says that the script changed when a text that was sent changes, or another one is written', function (): void {
    $w = gapWorld();
    AI::ask($w, $w['url'], X::from($w));
    expect(AI::call($w, 'GET', $w['url'])->json('data.changed_since'))->toBeFalse();
    DB::table('wave_script_line_texts')->where('body', 'Line 1 by hand')->update(['body' => 'Line 1 changed']);
    expect(AI::call($w, 'GET', $w['url'])->json('data.changed_since'))->toBeTrue();
});

it('a place somebody wrote in while the draft waited is named, refused, and free again when the person empties it in the draft', function (): void {
    $w = X::world();
    $script = F::script($w['slot']);
    AI::ask($w, "scripts/{$script->ulid}", X::from($w));
    [$id] = AI::waiting();
    F::text(F::hooksOf($script)[1], 'audio', 'A person was faster');

    $taken = ['hook_2_audio', 'hook_2_overlay', 'hook_2_visual'];
    expect(AI::call($w, 'GET', "scripts/{$script->ulid}")->json('data.drafts.0.place_taken'))->toBe($taken);
    $no = AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$id]])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.place_taken');
    expect($no->json('errors.0.meta.fields'))->toBe($taken)->and(X::texts($script))->toBe([['hook_2_audio', 'A person was faster', 'manual']]);
    AI::call($w, 'PATCH', "drafts/{$id}", ['hook_2_audio' => null, 'hook_2_overlay' => '', 'hook_2_visual' => null])->assertOk()->assertJsonPath('data.place_taken', []);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$id]])->assertOk();
    expect(array_slice(array_column(X::texts($script), 1), 0, 4))->toBe(['Sample opening 1, from the pretend AI.', 'Sample words 1', 'A person was faster', 'Sample opening 3, from the pretend AI.']);
});

it('a line somebody wrote takes the place of all lines of the draft', function (): void {
    $w = X::world();
    $script = F::script($w['slot']);
    AI::fake()->then(X::scriptAnswer(['1', '2', '3'], ['One', 'Two']));
    AI::ask($w, "scripts/{$script->ulid}", X::from($w));
    F::line($script, 0, 'Mine');
    expect(AI::call($w, 'GET', "scripts/{$script->ulid}")->json('data.drafts.0.place_taken'))->toBe(['line_1_text', 'line_1_visual', 'line_2_text', 'line_2_visual']);
});

it('only a script that is Draft takes a draft: refused when asked, when the job runs, when the answer is saved and when it is accepted', function (ScriptStatus $status): void {
    $w = X::world();
    $script = F::script($w['slot']);
    $url = "scripts/{$script->ulid}";
    $set = static fn (ScriptStatus $s) => WaveScript::query()->withoutGlobalScopes()->whereKey($script->id)->update(['status' => $s->value]);

    $set($status);
    AI::call($w, 'POST', $url, X::from($w))->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.script_not_draft');
    expect(AI::call($w, 'GET', $url)->json('data.closed'))->toBe('ai.script_not_draft');

    $set(ScriptStatus::Draft);
    AI::call($w, 'POST', $url, X::from($w))->assertStatus(202);
    $set($status);
    expect(AI::work(X::run())->failure_code)->toBe('script_not_draft')->and(AI::fake()->requests)->toBe([]);

    $set(ScriptStatus::Draft);
    AI::fake()->then(function () use ($set, $status): string {
        $set($status);

        return X::scriptAnswer(['1', '2', '3'], ['One']);
    });
    $late = AI::ask($w, $url, X::from($w));
    expect($late->failure_code)->toBe('script_not_draft')->and($late->cost_micros)->toBeGreaterThan(0)->and(AI::waiting())->toBe([]);

    $set(ScriptStatus::Draft);
    AI::ask($w, $url, X::from($w));
    $set($status);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.script_not_draft');
    expect(X::texts($script))->toBe([]);
    $set(ScriptStatus::Draft);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();   // control
})->with([ScriptStatus::InternalReview, ScriptStatus::ClientReview, ScriptStatus::ChangesRequested, ScriptStatus::Approved]);

it('a script archived or deleted while the run goes does not become a new one', function (Closure $gone, string $when): void {
    $w = X::world();
    $script = F::script($w['slot']);
    $url = "scripts/{$script->ulid}";
    if ($when === 'before') {
        AI::call($w, 'POST', $url, X::from($w))->assertStatus(202);
        $gone($script);
        $run = AI::work(X::run());
        expect(AI::fake()->requests)->toBe([]);
    } else {
        AI::fake()->then(function () use ($gone, $script): string {
            $gone($script);

            return X::scriptAnswer(['1', '2', '3'], ['One']);
        });
        $run = AI::ask($w, $url, X::from($w));
    }
    expect($run->state->value)->toBe('refused')->and($run->failure_code)->toBe('script_gone')->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'archived' => [static fn (WaveScript $s) => $s->forceFill(['archived_at' => now(), 'wave_creator_id' => null])->save()],
    'deleted' => [static function (WaveScript $s): void {
        DB::table('wave_script_hooks')->where('script_id', $s->id)->delete();
        DB::table('wave_scripts')->where('id', $s->id)->delete();
    }],
])->with(['before', 'during']);

it('three creators are drafted for at the same time, and all three can be removed while their runs go', function (): void {
    $w = X::world();
    $slots = [$w['slot'], F::slot($w)[0], F::slot($w)[0]];
    foreach ($slots as $slot) {
        AI::call($w, 'POST', "creators/{$slot->ulid}/script", X::from($w))->assertStatus(202)->assertJsonPath('data.started', true);
    }
    AI::call($w, 'POST', $w['new'], X::from($w))->assertStatus(202)->assertJsonPath('data.started', false);   // control: one per place
    foreach ($slots as $slot) {
        $slot->delete();
    }
    $runs = AiRun::query()->withoutGlobalScopes()->get();
    expect($runs)->toHaveCount(3)->and($runs->pluck('wave_creator_id')->unique()->all())->toBe([null]);
    expect(AI::work($runs->firstOrFail())->failure_code)->toBe('script_gone')->and(AI::fake()->requests)->toBe([]);
});

it('a creator with three live scripts gets no draft of a fourth', function (): void {
    $w = scriptWorld();
    for ($i = 0; $i < StrategyLimits::SCRIPTS_PER_CREATOR; $i++) {
        F::api($w, slot: $w['slot']);
    }
    AI::call($w, 'POST', $w['new'], X::from($w))->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertStatus(422);
    expect(AI::waiting())->toBe([$w['draft']])->and(WaveScript::query()->withoutGlobalScopes()->count())->toBe(StrategyLimits::SCRIPTS_PER_CREATOR);
});

it('ruling T2: the product line is what was typed, else the concept\'s product, else the brand\'s only one; with none of them it is asked for', function (): void {
    $w = X::world();
    $line = function (array $more = []) use ($w): mixed {
        AI::ask($w, $w['new'], $more + X::from($w));
        $all = AI::fake()->requests;

        return X::sent(count($all) - 1)['product_line'];
    };
    expect($line())->toBe('Oat Cup')->and($line(['product' => ' A cup of  instant oats ']))->toBe('A cup of  instant oats');
    X::concepts()[0]->update(['product' => 'Oat Cup, big']);
    expect($line())->toBe('Oat Cup, big')->and($line(['product' => 'Typed']))->toBe('Typed');

    X::concepts()[0]->update(['product' => null]);
    AI::answers($w, ['products' => [['name' => 'Oat Cup'], ['name' => 'Oat Bar']]]);
    expect(AI::call($w, 'GET', $w['new'])->json('data.product'))->toBe(['line' => null, 'names' => ['Oat Cup', 'Oat Bar']]);
    AI::call($w, 'POST', $w['new'], X::from($w))->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.product_needed');
    AI::call($w, 'POST', $w['new'], ['product' => str_repeat('x', 161)] + X::from($w))->assertStatus(422);
    expect($line(['product' => 'Oat Bar']))->toBe('Oat Bar');
    // Not on the run's line: only how long it was.
    expect(json_encode(X::run()->getAttributes()))->not->toContain('Oat Bar')->and(X::run()->sent_fields)->toMatchArray(['product.line' => 7]);
});

it('the concept must be one of the same market, and the length one of the allowed', function (): void {
    $w = X::world();
    $elsewhere = C::make($w, C::persona($w, 'RO'));
    AI::call($w, 'POST', $w['new'], ['concept' => $elsewhere])->assertNotFound();
    AI::call($w, 'POST', $w['new'])->assertStatus(422);
    AI::call($w, 'POST', $w['new'], ['duration_seconds' => 33] + X::from($w))->assertStatus(422);
    AI::call($w, 'POST', $w['new'], X::from($w))->assertStatus(202);   // control
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('a concept that is only a title gives nothing to write from', function (): void {
    $w = X::world();
    $bare = C::make($w, $w['persona'], ['title' => 'Only a title', 'usps' => []]);
    AI::call($w, 'POST', $w['new'], ['concept' => $bare])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.nothing_to_go_on');
});

it('a draft is edited with the rules of a script; its length is not changed there, and an emptied draft is not accepted', function (): void {
    $w = scriptWorld(['Hook one', 'Hook two', 'Hook three'], ['Line one']);
    $edit = static fn (array $body) => AI::call($w, 'PATCH', "drafts/{$w['draft']}", $body);
    $edit(['hook_1_audio' => ' Mine ', 'line_1_cta' => false, 'hook_1_shot' => 'close_up', 'duration_seconds' => 15, 'hook_9_audio' => 'x'])->assertOk()
        ->assertJsonPath('data.content.hook_1_audio', 'Mine')->assertJsonPath('data.content.line_1_cta', false)->assertJsonPath('data.content.duration_seconds', 30)->assertJsonMissingPath('data.content.hook_9_audio');
    $edit(['hook_1_audio' => str_repeat('x', StrategyLimits::HOOK_AUDIO + 1)])->assertStatus(422);
    $edit(['hook_1_shot' => 'drone'])->assertStatus(422);
    $edit(['line_1_cta' => 'yes'])->assertStatus(422);
    $edit(['line_1_cta' => null])->assertStatus(422);
    $edit(['hook_1_audio' => null, 'hook_1_overlay' => null, 'hook_2_audio' => null, 'hook_2_overlay' => null, 'hook_3_audio' => null, 'hook_3_overlay' => null, 'line_1_text' => null])->assertOk();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.draft_empty');
    expect(WaveScript::query()->withoutGlobalScopes()->count())->toBe(0);
    $edit(['line_1_text' => 'Only this'])->assertOk();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    expect(X::texts(WaveScript::query()->withoutGlobalScopes()->sole()))->toBe([['line_1', 'Only this', 'manual']]);   // a person's words: no mark
});

it('a text a person changed in the draft is theirs when it is accepted, also when they put the old words back; the rest keeps the mark', function (): void {
    $w = scriptWorld();
    $edit = static fn (array $body) => AI::call($w, 'PATCH', "drafts/{$w['draft']}", $body)->assertOk();
    $edit(['hook_1_audio' => 'Mine', 'line_2_text' => 'Also mine']);
    $edit(['hook_2_overlay' => 'Tried']);
    $edit(['hook_2_overlay' => 'On: Hook two']);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    expect(array_column(X::texts(WaveScript::query()->withoutGlobalScopes()->sole()), 2, 0))->toBe([
        'hook_1_audio' => 'manual', 'hook_1_overlay' => 'ai', 'hook_2_audio' => 'ai', 'hook_2_overlay' => 'manual', 'hook_3_audio' => 'ai', 'hook_3_overlay' => 'ai',
        'line_1' => 'ai', 'line_2' => 'manual',
    ]);
    // Changing line 2 in the draft does not make it line 1.
    expect(array_slice(array_column(X::texts(WaveScript::query()->withoutGlobalScopes()->sole()), 1), 6))->toBe(['Line one', 'Also mine']);
});

it('the agency reads which texts came from a draft; with the flag off the key is not there', function (): void {
    $w = scriptWorld();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    $script = WaveScript::query()->withoutGlobalScopes()->sole();
    F::text(F::hooksOf($script)[0], 'audio', 'Slovensky', 'sk');
    $read = static fn (): mixed => S::call($w['staff'], 'GET', F::url($w, $script->ulid))->assertOk();
    expect($read()->json('data.hooks.0.ai_texts'))->toEqualCanonicalizing(['audio:en', 'overlay:en'])->and($read()->json('data.lines.0.ai_texts'))->toBe(['en']);
    Feature::deactivate(AiEnabled::NAME);
    expect($read()->json('data.hooks.0'))->not->toHaveKey('ai_texts')->and($read()->json('data.lines.0'))->not->toHaveKey('ai_texts');
});

it('a hook or a line that a person changes afterwards is a person\'s text again', function (): void {
    $w = scriptWorld();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    $script = WaveScript::query()->withoutGlobalScopes()->sole();
    $hook = F::hooksOf($script)[0];
    $line = WaveScriptLine::query()->withoutGlobalScopes()->orderBy('position')->firstOrFail();
    S::call($w['staff'], 'PUT', F::url($w, "{$script->ulid}/hooks/{$hook->ulid}"), ['texts' => ['audio' => ['en' => 'By hand']], 'revision' => $hook->revision])->assertOk();
    S::call($w['staff'], 'PUT', F::url($w, "{$script->ulid}/lines/{$line->ulid}"), ['texts' => ['en' => 'By hand'], 'revision' => $line->revision])->assertOk();
    expect(X::texts($script)[0])->toBe(['hook_1_audio', 'By hand', 'manual'])->and(X::texts($script)[1])->toBe(['hook_1_overlay', 'On: Hook one', 'ai'])->and(X::texts($script)[6])->toBe(['line_1', 'By hand', 'manual']);
});

it('a wrong answer is refused whole', function (Closure $spoil): void {
    $w = X::world();
    $answer = (array) json_decode(X::scriptAnswer(['1', '2', '3'], ['One', 'Two']), true);
    $bad = (string) json_encode($spoil($answer));
    AI::fake()->then($bad, $bad);
    $run = AI::ask($w, $w['new'], X::from($w));
    expect($run->failure_code)->toBe('bad_answer')->and(AI::waiting())->toBe([]);
})->with([
    'two hooks of three' => [static fn (array $a): array => ['hooks' => array_slice($a['hooks'], 0, 2)] + $a],
    'four hooks' => [static fn (array $a): array => ['hooks' => [...$a['hooks'], $a['hooks'][0]]] + $a],
    'no line' => [static fn (array $a): array => ['lines' => []] + $a],
    'too many lines' => [static fn (array $a): array => ['lines' => array_fill(0, 13, $a['lines'][0])] + $a],
    'an empty hook' => [static fn (array $a): array => ['hooks' => [['audio' => ' '] + $a['hooks'][0], $a['hooks'][1], $a['hooks'][2]]] + $a],
    'an unknown shot' => [static fn (array $a): array => ['lines' => [['shot_type' => 'drone'] + $a['lines'][0]]] + $a],
    'a call that is a word' => [static fn (array $a): array => ['lines' => [['cta' => 'yes'] + $a['lines'][0]]] + $a],
]);

it('lines that were not asked for are refused', function (): void {
    $w = X::world();
    $script = F::script($w['slot']);
    F::line($script, 0, 'Mine');
    $bad = X::scriptAnswer(['1', '2', '3'], ['One']);
    AI::fake()->then($bad, $bad);
    expect(AI::ask($w, "scripts/{$script->ulid}", X::from($w))->failure_code)->toBe('bad_answer');
});

it('an archived script has no page; the page of a place says when the concept changed since', function (): void {
    $w = scriptWorld();
    expect(AI::call($w, 'GET', $w['new'])->json('data.changed_since'))->toBeFalse();
    X::concepts()[0]->update(['angle' => 'Changed']);
    expect(AI::call($w, 'GET', $w['new'])->json('data.changed_since'))->toBeTrue();
    $script = F::script($w['slot']);
    AI::call($w, 'GET', "scripts/{$script->ulid}")->assertOk()->assertJsonPath('data.drafts', []);   // the draft of a NEW script is not on this page
    $script->forceFill(['archived_at' => now(), 'wave_creator_id' => null])->save();
    AI::call($w, 'GET', "scripts/{$script->ulid}")->assertNotFound();
    AI::call($w, 'POST', "scripts/{$script->ulid}", X::from($w))->assertNotFound();
});

it('staging walk, part 2: an accepted new script names the concept its draft was asked with', function (): void {
    $w = scriptWorld();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    $script = WaveScript::query()->withoutGlobalScopes()->sole();
    expect($script->concept_id)->toBe(WaveConcept::query()->withoutGlobalScopes()->where('ulid', $w['concept'])->value('id'))
        ->and(S::call($w['staff'], 'GET', S::u($w, "scripts/{$script->ulid}"))->assertOk()->json('data.brief.concept.id'))->toBe($w['concept']);
});

it('staging walk, part 2: a script that names a concept is not asked for one, and another one that is sent along is not used', function (): void {
    $w = X::world();
    $own = F::concept($w['slot']);
    $own->forceFill(['title' => 'THE SCRIPT ITSELF NAMES THIS', 'angle' => 'Its own angle', 'hook' => 'Its own hook'])->save();
    $script = F::script($w['slot'], ['concept_id' => $own->id]);
    $other = WaveConcept::factory()->create(['persona_id' => $own->persona_id, 'title' => 'ANOTHER CONCEPT ALTOGETHER']);

    AI::ask($w, "scripts/{$script->ulid}", ['product' => 'Oat Cup', 'concept' => $other->ulid]);
    expect(X::run()->concept_id)->toBe($own->id)->and(AI::fake()->requests[0]->data)->toContain('THE SCRIPT ITSELF NAMES THIS');
    AI::lacks(AI::fake()->requests[0]->data, 'ANOTHER CONCEPT ALTOGETHER');
});

it('staging walk, part 2: a script from before concepts is asked for one, and accepting the draft makes it the script\'s concept', function (): void {
    $w = X::world();
    $script = F::script($w['slot'], ['concept_id' => null]);
    AI::call($w, 'POST', "scripts/{$script->ulid}", ['product' => 'Oat Cup'])->assertStatus(422);
    AI::fake()->then(X::scriptAnswer(['A', 'B', 'C'], ['One', 'Two']));
    AI::ask($w, "scripts/{$script->ulid}", X::from($w));
    expect($script->refresh()->concept_id)->toBeNull();   // a draft that waits changes nothing

    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect($script->refresh()->concept_id)->toBe(WaveConcept::query()->withoutGlobalScopes()->where('ulid', $w['concept'])->value('id'))->and($script->status)->toBe(ScriptStatus::Draft);
});

it('staging walk, part 2: a draft whose concept was deleted meanwhile does not become a script', function (): void {
    $w = scriptWorld();
    S::call($w['admin'], 'DELETE', S::u($w, "concepts/{$w['concept']}"))->assertSuccessful();

    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.concept_gone');
    expect(WaveScript::query()->withoutGlobalScopes()->count())->toBe(0);
});
