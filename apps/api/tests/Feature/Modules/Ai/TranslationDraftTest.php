<?php

declare(strict_types=1);

use App\Core\Enums\Locale;
use App\Modules\Ai\Drafting\AgainstOriginal;
use App\Modules\Ai\Drafting\Asked;
use App\Modules\Ai\Drafting\Languages;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Providers\Fake\FakeAiProvider;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveScriptHookText;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\StrategyLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Testing\Fakes\QueueFake;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\Pl92Fixtures as X;
use Tests\Support\ScriptFixtures as F;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.2: the translation of one script into one language of its market, and the rulings T1 to T5 of 2026-12-14. The Slovak below is invented by
 * the author of the tests, who does not speak it.
 */

beforeEach(function (): void {
    Queue::fake();
    Sleep::fake();
});

const SAID = ['speaker' => 'woman'];

/** @return array<string, mixed> the world with a written script, `sk` its Slovak page and `hooks`, `lines` their ulids */
function translationWorld(): array
{
    $w = X::world();
    $script = X::written($w);
    $ids = static fn (string $t): array => DB::table($t)->where('script_id', $script->id)->orderBy('position')->pluck('ulid')->all();

    return $w + ['script' => $script, 'sk' => "scripts/{$script->ulid}/languages/sk", 'hooks' => $ids('wave_script_hooks'), 'lines' => $ids('wave_script_lines')];
}

/** A finished draft into Slovak with these five texts. @param list<string> $texts @return array<string, mixed> */
function slovakDraft(array $texts, array $body = SAID): array
{
    $w = translationWorld();
    AI::fake()->then(X::textsAnswer($texts));
    $run = AI::ask($w, $w['sk'], $body);
    expect($run->state->value)->toBe('done', (string) $run->failure_code);

    return $w + ['draft' => AI::waiting()[0]];
}

const GOOD = ['Mám 90 sekúnd, kým príde výťah.', 'Raňajky presne za 90 sekúnd', 'Toto sú celé moje raňajky.', 'Má 14 g bielkovín a 2,5 g cukru.', 'Zaleješ, počkáš, zješ. Skús Oat Cup.'];

it('every English text is translated once, shown beside its place, and accepted into the script with the mark of the AI', function (): void {
    $w = slovakDraft(GOOD);
    expect(X::sent()['texts'])->toBe([
        ['n' => 1, 'kind' => 'hook, spoken', 'text' => 'I have 90 seconds before the lift comes.', 'translate' => true],
        ['n' => 2, 'kind' => 'on the screen', 'text' => 'Breakfast in 90 seconds flat', 'translate' => true],
        ['n' => 3, 'kind' => 'hook, spoken', 'text' => 'This is my whole breakfast.', 'translate' => true],
        ['n' => 4, 'kind' => 'line, spoken', 'text' => 'It has 14 g of protein and 2.5 g of sugar.', 'translate' => true],
        ['n' => 5, 'kind' => 'line, spoken', 'text' => 'Pour, wait, eat. Try the Oat Cup.', 'translate' => true],
    ]);
    $page = AI::call($w, 'GET', $w['sk'])->assertOk();
    [$a, $b] = $w['hooks'];
    [$l1, $l2] = $w['lines'];
    expect($page->json('data.drafts.0.content'))->toBe(["hook_{$a}_audio" => GOOD[0], "hook_{$a}_overlay" => GOOD[1], "hook_{$b}_audio" => GOOD[2], "line_{$l1}_text" => GOOD[3], "line_{$l2}_text" => GOOD[4]])
        ->and($page->json('data.language'))->toBe(['code' => 'sk', 'offered' => true, 'weak' => false])->and($page->json('data.run.language'))->toBe('sk')
        ->and($page->json('data.product.line'))->toBe('Oat Cup');
    foreach (['too_long', 'has_code', 'place_taken', 'number_missing', 'check_on_screen'] as $mark) {
        expect($page->json("data.drafts.0.{$mark}"))->toBe([], $mark);   // the control of every mark below
    }
    expect($page->json('data.drafts.0.speaker_not_said'))->toBeFalse()->and(X::texts($w['script'], 'sk'))->toBe([]);

    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]], $w['manager'])->assertOk();
    expect(X::texts($w['script'], 'sk'))->toBe([
        ['hook_1_audio', GOOD[0], 'ai'], ['hook_1_overlay', GOOD[1], 'ai'], ['hook_2_audio', GOOD[2], 'ai'], ['line_1', GOOD[3], 'ai'], ['line_2', GOOD[4], 'ai'],
    ]);
    expect(array_column(X::texts($w['script']), 2))->toBe(['manual', 'manual', 'manual', 'manual', 'manual']);   // the English is as it was
    expect(AiDraft::query()->withoutGlobalScopes()->sole()->became_script_id)->toBe($w['script']->id);
    expect((array) AuditLog::query()->where('action', 'ai_drafts.accepted')->sole()->metadata)->toMatchArray(['ai_kind' => 'translation', 'script' => $w['script']->ulid, 'language' => 'sk']);
    AI::call($w, 'POST', $w['sk'], SAID)->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');
});

it('only what is empty in that language is translated; the rest goes along so that the script is understood', function (): void {
    $w = translationWorld();
    F::text(F::hooksOf($w['script'])[0], 'audio', 'Napísal to človek', 'sk');
    AI::fake()->then((string) json_encode(['texts' => [['n' => 5, 'text' => GOOD[4]], ['n' => 2, 'text' => GOOD[1]], ['n' => 3, 'text' => GOOD[2]], ['n' => 4, 'text' => GOOD[3]]]]));
    AI::ask($w, $w['sk'], SAID);
    expect(array_column(X::sent()['texts'], 'translate'))->toBe([false, true, true, true, true]);
    AI::lacks(AI::fake()->requests[0]->data, 'Napísal');
    // In the order of the script, whatever the order of the answer.
    expect(array_keys(X::draft()->content ?? []))->toBe(["hook_{$w['hooks'][0]}_overlay", "hook_{$w['hooks'][1]}_audio", "line_{$w['lines'][0]}_text", "line_{$w['lines'][1]}_text"]);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect(X::texts($w['script'], 'sk')[0])->toBe(['hook_1_audio', 'Napísal to človek', 'manual']);
});

/** GOOD is accepted into the Slovak script, then a person changes hook A's spoken text and wrote nothing else. @return array<string, mixed> */
function translatedWorld(): array
{
    $w = slovakDraft(GOOD);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    $hook = F::hooksOf($w['script'])[0];
    S::call($w['staff'], 'PUT', F::url($w, "{$w['script']->ulid}/hooks/{$hook->ulid}"), ['texts' => ['audio' => ['sk' => 'Upravil to človek']], 'revision' => $hook->revision])->assertOk();

    return $w;
}

const AGAIN = SAID + ['again' => true];

it('ruling D2: "translate again" asks for the AI texts nobody touched, and accepting replaces them; a text a person edited is neither offered nor replaced', function (): void {
    $w = translatedWorld();
    [$a, $b] = $w['hooks'];
    [$l1, $l2] = $w['lines'];
    $untouched = ["hook_{$a}_overlay", "hook_{$b}_audio", "line_{$l1}_text", "line_{$l2}_text"];
    expect(AI::call($w, 'GET', $w['sk'])->json('data.open'))->toBe(['empty' => [], 'again' => $untouched]);
    AI::call($w, 'POST', $w['sk'], SAID)->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');   // it has to be asked for
    AI::call($w, 'POST', $w['sk'], SAID + ['again' => 'yes'])->assertStatus(422);

    AI::ask($w, $w['sk'], AGAIN);
    expect(array_column(X::sent(1)['texts'], 'translate'))->toBe([false, true, true, true, true]);
    AI::lacks(AI::fake()->requests[1]->data, 'Upravil', 'Raňajky');   // the Slovak that is there does not go out
    $draft = AI::call($w, 'GET', $w['sk'])->json('data.drafts.0');
    expect(array_keys($draft['content']))->toBe($untouched)->and($draft['replaces'])->toBe($untouched)->and($draft['place_taken'])->toBe([]);
    expect(array_column(X::texts($w['script'], 'sk'), 1))->toBe(['Upravil to človek', GOOD[1], GOOD[2], GOOD[3], GOOD[4]]);   // nothing before a person accepts

    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect(X::texts($w['script'], 'sk'))->toBe([
        ['hook_1_audio', 'Upravil to človek', 'manual'], ['hook_1_overlay', 'Slovak: Breakfast in 90 seconds flat', 'ai'], ['hook_2_audio', 'Slovak: This is my whole breakfast.', 'ai'],
        ['line_1', 'Slovak: It has 14 g of protein and 2.5 g of sugar.', 'ai'], ['line_2', 'Slovak: Pour, wait, eat. Try the Oat Cup.', 'ai'],
    ]);
});

it('ruling D2: a text that a person edits while the new draft is written, or while it waits, is not replaced', function (string $when): void {
    $w = translatedWorld();
    $line = static fn (): WaveScriptLine => WaveScriptLine::query()->withoutGlobalScopes()->where('ulid', $w['lines'][0])->sole();
    $byHand = static fn () => S::call($w['staff'], 'PUT', F::url($w, "{$w['script']->ulid}/lines/{$w['lines'][0]}"), ['texts' => ['sk' => 'Ručne'], 'revision' => $line()->revision])->assertOk();
    $field = "line_{$w['lines'][0]}_text";
    if ($when === 'before the job') {
        AI::call($w, 'POST', $w['sk'], AGAIN)->assertStatus(202);
        $byHand();
        expect(AI::work(X::run())->state->value)->toBe('done')->and(X::draft()->content)->not->toHaveKey($field);
    } else {
        if ($when === 'while the model writes') {
            AI::fake()->then(function () use ($byHand): string {
                $byHand();

                return (string) json_encode(['texts' => array_map(static fn (int $n): array => ['n' => $n, 'text' => "Nové {$n}"], [2, 3, 4, 5])], JSON_UNESCAPED_UNICODE);
            });
            AI::ask($w, $w['sk'], AGAIN);
        } else {
            AI::ask($w, $w['sk'], AGAIN);
            $byHand();
        }
        expect(AI::call($w, 'GET', $w['sk'])->json('data.drafts.0.place_taken'))->toBe([$field]);
        AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.place_taken')->assertJsonPath('errors.0.meta.fields', [$field]);
        AI::call($w, 'PATCH', 'drafts/'.AI::waiting()[0], [$field => null])->assertOk();
    }
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();
    expect(X::texts($w['script'], 'sk')[3])->toBe(['line_1', 'Ručne', 'manual'])->and(X::texts($w['script'], 'sk')[4][2])->toBe('ai');
})->with(['before the job', 'while the model writes', 'while it waits']);

it('ruling D2: a text a person changed in the DRAFT before accepting is a person\'s text and is never offered again', function (): void {
    $w = slovakDraft(GOOD);
    $field = "line_{$w['lines'][1]}_text";
    AI::call($w, 'PATCH', "drafts/{$w['draft']}", [$field => 'Skús to', "hook_{$w['hooks'][0]}_overlay" => 'Za 90 sekúnd'])->assertOk();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    expect(array_column(X::texts($w['script'], 'sk'), 2))->toBe(['ai', 'manual', 'ai', 'ai', 'manual'])
        ->and(AI::call($w, 'GET', $w['sk'])->json('data.open.again'))->toBe(["hook_{$w['hooks'][0]}_audio", "hook_{$w['hooks'][1]}_audio", "line_{$w['lines'][0]}_text"]);
});

it('ruling D2: with only texts of people there is nothing to translate again, and a draft for empty texts never replaces AI text', function (): void {
    $w = translatedWorld();
    foreach (['wave_script_hook_texts', 'wave_script_line_texts'] as $table) {
        DB::table($table)->where('language', 'sk')->update(['origin' => 'manual']);
    }
    expect(AI::call($w, 'GET', $w['sk'])->json('data.open'))->toBe(['empty' => [], 'again' => []]);
    AI::call($w, 'POST', $w['sk'], AGAIN)->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.nothing_to_draft');

    DB::table('wave_script_line_texts')->where('language', 'sk')->delete();
    AI::ask($w, $w['sk'], SAID);
    expect(X::draft()->replacesAiText())->toBe([]);
    $line = WaveScriptLine::query()->withoutGlobalScopes()->where('ulid', $w['lines'][0])->sole();
    F::lineText($line, 'Iný návrh', 'sk')->forceFill(['origin' => 'ai'])->save();   // AI text that came there another way: not asked for, so it stays
    expect(AI::call($w, 'GET', $w['sk'])->json('data.drafts.0.place_taken'))->toBe(["line_{$w['lines'][0]}_text"]);
});

it('T1: who speaks must be said; the model is told, the run and the draft do not keep it, and "not said" is on the draft', function (string $speaker, string $told, bool $mark): void {
    $w = translationWorld();
    AI::call($w, 'POST', $w['sk'])->assertStatus(422)->assertJsonPath('errors.0.meta.field', 'speaker');
    AI::call($w, 'POST', $w['sk'], ['speaker' => 'female'])->assertStatus(422);
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe(0);

    $run = AI::ask($w, $w['sk'], ['speaker' => $speaker]);
    $others = array_diff(['A woman speaks.', 'A man speaks.', 'Nobody said whether a woman or a man speaks.'], [$told]);
    expect(X::sent()['speaker'])->toBe($speaker)->and(AI::fake()->requests[0]->instructions)->toContain($told);
    AI::lacks(AI::fake()->requests[0]->instructions, ...$others);
    expect(AI::call($w, 'GET', $w['sk'])->json('data.drafts.0.speaker_not_said'))->toBe($mark);
    $kept = (string) json_encode([$run->getAttributes(), X::draft()->getAttributes(), AuditLog::query()->pluck('metadata')]);
    expect($kept)->toContain('speaker.gender');
    expect(($run->sent_fields ?? [])['speaker.gender'] ?? null)->toBe(1);   // the same for all three: the length of the word would tell which one it was
    AI::lacks($kept, 'woman', '"man"', '\\"man\\"');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertOk();   // the mark refuses nothing
})->with([['woman', 'A woman speaks.', false], ['man', 'A man speaks.', false], ['not_said', 'Nobody said whether a woman or a man speaks.', true]]);

it('T1 and T2: what the person said travels encrypted in the job, not in the log', function (): void {
    $w = translationWorld();
    $fake = Queue::getFacadeRoot();
    Queue::swap($fake instanceof QueueFake ? $fake->queue : throw new RuntimeException('The queue is not faked.'));   // the real one: the row in `jobs`
    AI::call($w, 'POST', $w['sk'], ['speaker' => 'woman', 'product' => 'A MARKED cup'])->assertStatus(202);
    $payload = (string) DB::table('jobs')->where('queue', 'ai')->value('payload');
    expect($payload)->toContain('WriteAiDrafts');
    AI::lacks($payload, 'MARKED', 'woman');
    expect(json_encode(X::run()->getAttributes()))->not->toContain('MARKED');
});

it('T2: the product line goes out; without one it is asked for', function (): void {
    $w = translationWorld();
    AI::ask($w, $w['sk'], SAID);
    AI::ask($w, $w['sk'], SAID + ['product' => 'Instant oats in a paper cup']);
    expect(X::sent(0)['product_line'])->toBe('Oat Cup')->and(X::sent(1)['product_line'])->toBe('Instant oats in a paper cup')->and(X::sent(1)['product_names'])->toBe(['Oat Cup']);
    DB::table('brand_questionnaire_answers')->delete();
    AI::call($w, 'POST', $w['sk'], SAID)->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.product_needed');
});

it('T4: a number of the original that is missing marks the field, also one of two, and the mark goes when a person puts it back', function (int $at, string $text, bool $marked): void {
    $w = slovakDraft(array_replace(GOOD, [$at => $text]));
    $field = array_keys(X::draft()->content ?? [])[$at];
    $mark = static fn (): mixed => AI::call($w, 'GET', $w['sk'])->json('data.drafts.0.number_missing');
    expect($mark())->toBe($marked ? [$field] : []);
    AI::call($w, 'PATCH', "drafts/{$w['draft']}", [$field => GOOD[$at]])->assertOk();
    expect($mark())->toBe([]);
})->with([
    'gone' => [0, 'Mám chvíľu, kým príde výťah.', true], 'another' => [0, 'Mám 60 sekúnd, kým príde výťah.', true], 'one of two' => [3, 'Má 14 g bielkovín a málo cukru.', true],
    'a part of it' => [3, 'Má 14 g bielkovín a 2 g cukru.', true], 'inside a longer one' => [0, 'Mám 190 sekúnd, kým príde výťah.', true], 'as a word' => [0, 'Mám deväťdesiat sekúnd, kým príde výťah.', true],
    'the comma of another language' => [3, 'Má 14 gramov bielkovín, 2,5 g cukru.', false], 'in another order' => [3, 'Cukru 2,5 g, bielkovín 14 g.', false], 'one more' => [0, 'Mám 90 sekúnd, 1 šancu.', false],
]);

it('T3: an on-screen line that lost its number, or half of its words, is marked; a spoken line that became short is not', function (int $at, string $text, bool $marked): void {
    $w = slovakDraft(array_replace(GOOD, [$at => $text]));
    $field = array_keys(X::draft()->content ?? [])[$at];
    expect(AI::call($w, 'GET', $w['sk'])->json('data.drafts.0.check_on_screen'))->toBe($marked ? [$field] : []);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();   // a mark to look at: the person decides
})->with([
    'lost the number' => [1, 'Raňajky presne za chvíľu dnes', true], 'two words of five' => [1, 'Za 90', true], 'three words of five' => [1, 'Za 90 sekúnd', false], 'spoken and short' => [2, 'Hotovo.', false],
]);

it('T3 and T4: numbers and words are compared like this', function (string $text, array $numbers): void {
    expect(AgainstOriginal::numbers($text))->toBe($numbers);
})->with([
    ['10,000 people', ['10000']], ['10 000 ľudí', ['10000']], ["10\u{00A0}000", ['10000']], ['2.5 or 2,5', ['25', '25']], ['At 7:30, 2 of 10', ['730', '2', '10']], ['100% for 12 euros', ['100', '12']],
    ['in 2 2026 years', ['2', '2026']], ['none', []],
]);

it('T4: a number the English says twice must be there twice', function (): void {
    $checks = AgainstOriginal::checks(['line_1_text' => 'Buy 2, get 2 free']);
    expect(AgainstOriginal::numbersMissing($checks, ['line_1_text' => 'Kúp 2, dostaneš ďalšie zadarmo']))->toBe(['line_1_text'])
        ->and(AgainstOriginal::numbersMissing($checks, ['line_1_text' => 'Kúp 2, 2 dostaneš zadarmo']))->toBe([]);   // control
});

it('T3: a short on-screen line cannot be "much shorter"', function (): void {
    $checks = AgainstOriginal::checks(['hook_1_overlay' => 'So good', 'hook_2_overlay' => 'Three whole words', 'hook_3_audio' => 'Three whole words']);
    expect(AgainstOriginal::onScreenToCheck($checks, ['hook_1_overlay' => 'Super', 'hook_2_overlay' => 'Super', 'hook_3_audio' => 'Super']))->toBe(['hook_2_overlay'])
        ->and(AgainstOriginal::onScreenToCheck($checks, ['hook_2_overlay' => null]))->toBe([])->and(AgainstOriginal::onScreenToCheck(null, ['hook_2_overlay' => 'x']))->toBe([]);
});

it('T5: nothing is in the script until a person accepts, and nothing says that a native speaker read it', function (): void {
    $w = slovakDraft(GOOD);
    expect(WaveScriptHookText::query()->withoutGlobalScopes()->where('language', 'sk')->count())->toBe(0);
    $said = AI::call($w, 'GET', $w['sk'])->getContent().AI::fake()->requests[0]->data;
    AI::lacks(strtolower((string) $said), 'native', 'proofread');
});

it('too long and codes hold for a translation too', function (string $text, string $mark, string $code): void {
    $w = slovakDraft(array_replace(GOOD, [2 => $text]));
    expect(AI::call($w, 'GET', $w['sk'])->json("data.drafts.0.{$mark}"))->toBe(["hook_{$w['hooks'][1]}_audio"]);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertStatus(422)->assertJsonPath('errors.0.code', $code);
    expect(X::texts($w['script'], 'sk'))->toBe([]);
})->with([[str_repeat('x', StrategyLimits::HOOK_AUDIO + 1), 'too_long', 'ai.draft_too_long'], ['Persona 2 raňajkuje', 'has_code', 'ai.draft_has_code']]);

it('a text that a person wrote since, or whose line is gone, is named and refused; the others can be accepted', function (): void {
    $w = slovakDraft(GOOD);
    F::text(F::hooksOf($w['script'])[1], 'audio', 'Rýchlejší človek', 'sk');
    $revision = DB::table('wave_script_lines')->where('ulid', $w['lines'][0])->value('revision');
    S::call($w['staff'], 'DELETE', F::url($w, "{$w['script']->ulid}/lines/{$w['lines'][0]}"), ['revision' => $revision, 'confirm' => true])->assertSuccessful();
    $taken = ["hook_{$w['hooks'][1]}_audio", "line_{$w['lines'][0]}_text"];
    expect(AI::call($w, 'GET', $w['sk'])->json('data.drafts.0.place_taken'))->toBe($taken);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.place_taken')->assertJsonPath('errors.0.meta.fields', $taken);
    AI::call($w, 'PATCH', "drafts/{$w['draft']}", array_fill_keys($taken, null))->assertOk();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    expect(X::texts($w['script'], 'sk'))->toBe([['hook_1_audio', GOOD[0], 'ai'], ['hook_1_overlay', GOOD[1], 'ai'], ['hook_2_audio', 'Rýchlejší človek', 'manual'], ['line_1', GOOD[4], 'ai']]);
});

it('lines that change places keep their own translation', function (): void {
    $w = slovakDraft(GOOD);
    DB::table('wave_script_lines')->where('ulid', $w['lines'][0])->update(['position' => 9]);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertOk();
    expect(array_slice(X::texts($w['script'], 'sk'), 3))->toBe([['line_1', GOOD[4], 'ai'], ['line_2', GOOD[3], 'ai']]);
});

it('the page says when the English changed since; a script that is not Draft any more takes no translation', function (): void {
    $w = slovakDraft(GOOD);
    expect(AI::call($w, 'GET', $w['sk'])->json('data.changed_since'))->toBeFalse();
    DB::table('wave_script_line_texts')->where('language', 'en')->limit(1)->update(['body' => 'Changed']);
    expect(AI::call($w, 'GET', $w['sk'])->json('data.changed_since'))->toBeTrue();
    $w['script']->update(['status' => ScriptStatus::Approved]);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$w['draft']]])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.script_not_draft');
});

it('a script without a word of English has nothing to translate', function (): void {
    $w = X::world();
    $script = F::script($w['slot']);
    AI::call($w, 'POST', "scripts/{$script->ulid}/languages/sk", SAID)->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.nothing_to_go_on');
});

it('two languages of one script are asked for at the same time and do not touch each other', function (): void {
    $w = translationWorld();
    $hu = "scripts/{$w['script']->ulid}/languages/hu";
    AI::call($w, 'POST', $w['sk'], SAID)->assertStatus(202)->assertJsonPath('data.started', true);
    AI::call($w, 'POST', $w['sk'], SAID)->assertStatus(202)->assertJsonPath('data.started', false);
    AI::call($w, 'POST', $hu, SAID)->assertStatus(202)->assertJsonPath('data.started', true);
    foreach (AiRun::query()->withoutGlobalScopes()->orderBy('id')->get() as $run) {
        AI::work($run);
    }
    expect(X::sent(0)['language'])->toBe('Slovak')->and(X::sent(1)['language'])->toBe('Hungarian')->and(AI::call($w, 'GET', $hu)->json('data.drafts'))->toHaveCount(1);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => AI::waiting()])->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.drafts_mixed');
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [(string) AI::call($w, 'GET', $hu)->json('data.drafts.0.id')]])->assertOk();
    expect(X::texts($w['script'], 'hu'))->toHaveCount(5)->and(X::texts($w['script'], 'sk'))->toBe([]);
});

it('the languages of the app besides English and Norwegian are offered, two with a warning; another one of the market is written by hand', function (): void {
    expect(array_values(array_filter(Locale::cases(), static fn (Locale $l): bool => ! Languages::offers($l->value))))->toBe([Locale::English])
        ->and(count(Locale::cases()))->toBe(24)->and(Languages::name('no'))->toBe('Norwegian (Bokmål)')->and(Languages::WEAK)->toBe(['ga', 'mt']);
    $w = translationWorld();
    F::languages($w, 'SK', ['no', 'mt', 'sr'])->assertSuccessful();
    $page = static fn (string $code): mixed => AI::call($w, 'GET', "scripts/{$w['script']->ulid}/languages/{$code}");
    expect($page('no')->json('data.language'))->toBe(['code' => 'no', 'offered' => true, 'weak' => false])->and($page('mt')->json('data.language'))->toBe(['code' => 'mt', 'offered' => true, 'weak' => true])
        ->and($page('sr')->json('data.language'))->toBe(['code' => 'sr', 'offered' => false, 'weak' => false])->and($page('sr')->json('data.closed'))->toBe('ai.language_not_offered');
    AI::call($w, 'POST', "scripts/{$w['script']->ulid}/languages/sr", SAID)->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.language_not_offered');
    foreach (['sk', 'en', 'xx'] as $code) {
        AI::call($w, 'POST', "scripts/{$w['script']->ulid}/languages/{$code}", SAID)->assertStatus(422)->assertJsonPath('errors.0.code', 'wave_script.language_not_in_market');
    }
    AI::call($w, 'POST', "scripts/{$w['script']->ulid}/languages/no", SAID)->assertStatus(202);   // control
});

it('a language taken off the market while the run waits ends the run with its own word', function (): void {
    $w = translationWorld();
    AI::call($w, 'POST', $w['sk'], SAID)->assertStatus(202);
    F::languages($w, 'SK', ['hu'])->assertSuccessful();
    expect(AI::work(X::run())->failure_code)->toBe('language_not_in_market')->and(AI::fake()->requests)->toBe([]);
});

it('a wrong answer is refused whole: a text missing, twice, unknown, empty, or one that was not asked for', function (array $texts): void {
    $w = translationWorld();
    F::text(F::hooksOf($w['script'])[0], 'audio', 'Hotové', 'sk');   // so 1 is not asked for
    $bad = (string) json_encode(['texts' => $texts]);
    AI::fake()->then($bad, $bad);
    expect(AI::ask($w, $w['sk'], SAID)->failure_code)->toBe('bad_answer')->and(AI::waiting())->toBe([]);
})->with([
    'missing' => [[['n' => 2, 'text' => 'a'], ['n' => 3, 'text' => 'b'], ['n' => 4, 'text' => 'c']]],
    'twice' => [[['n' => 2, 'text' => 'a'], ['n' => 2, 'text' => 'b'], ['n' => 4, 'text' => 'c'], ['n' => 5, 'text' => 'd']]],
    'unknown' => [[['n' => 2, 'text' => 'a'], ['n' => 3, 'text' => 'b'], ['n' => 4, 'text' => 'c'], ['n' => 9, 'text' => 'd']]],
    'not asked for' => [[['n' => 1, 'text' => 'a'], ['n' => 3, 'text' => 'b'], ['n' => 4, 'text' => 'c'], ['n' => 5, 'text' => 'd']]],
    'empty' => [[['n' => 2, 'text' => ' '], ['n' => 3, 'text' => 'b'], ['n' => 4, 'text' => 'c'], ['n' => 5, 'text' => 'd']]],
]);

it('the pretend provider has one answer per mark, for every kind, and its plain answer carries none', function (string $kind): void {
    $w = translationWorld();
    $fresh = F::slot($w)[0];
    [$url, $body] = match ($kind) {
        'usps' => ['usps', []], 'matrix' => ['matrix/'.$w['mk']['SK'], []], 'concepts' => [$w['concepts'], []],
        'scripts' => ["creators/{$fresh->ulid}/script", X::from($w)], default => [$w['sk'], SAID],
    };
    $marks = static fn (): array => array_keys(array_filter(array_intersect_key(
        (array) AI::call($w, 'GET', $url)->json('data.drafts.0'), array_flip(['too_long', 'has_code', 'number_missing', 'check_on_screen']),
    )));
    AI::ask($w, $url, $body);
    expect($marks())->toBe([]);
    $wanted = ['too_long' => ['too_long'], 'has_code' => ['has_code']] + ($kind === 'translation' ? ['number_missing' => ['number_missing', 'check_on_screen'], 'check_on_screen' => ['number_missing', 'check_on_screen']] : []);
    foreach ($wanted as $mark => $shown) {
        AI::fake()->then(FakeAiProvider::marked($mark));
        expect(AI::ask($w, $url, $body)->state->value)->toBe('done');
        expect($marks())->toContain($mark);
        expect(array_diff($marks(), $shown))->toBe([], $mark);
    }
})->with(['usps', 'matrix', 'concepts', 'scripts', 'translation']);

it('the sample translation is clearly none: the name of the language and the English', function (): void {
    $w = translationWorld();
    AI::ask($w, $w['sk'], SAID);
    expect(array_values(X::draft()->content ?? [])[0])->toBe('Slovak: I have 90 seconds before the lift comes.')->and(Asked::SPEAKERS)->toBe(['woman', 'man', 'not_said']);
});
