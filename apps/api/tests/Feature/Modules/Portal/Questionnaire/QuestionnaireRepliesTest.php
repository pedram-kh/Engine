<?php

declare(strict_types=1);

use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientReplyRead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\Pl6x2World;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk C1 (Pedram, 2026-12-21, Q8): the client's Home names the questions where the agency replied to the brand's comment and this
 * person has not opened the reply. Opening clears it for that person only.
 */

/** @param  array<string, mixed>  $w  @return array{from: string, questions: list<array{question: string, replied_at: string}>} */
function homeReplies(array $w, string $who = 'anna'): array
{
    app('auth')->forgetGuards();

    return $w[$who]->get('home')->assertOk()->json('data.replies');
}

/** @param  array<string, mixed>  $w */
function qrPost(array $w, string $who, string $question, string $body, ?string $parent = null): string
{
    $p = ['body' => $body, 'request_id' => (string) Str::uuid()] + ($parent === null ? [] : ['parent' => $parent]);
    app('auth')->forgetGuards();
    $r = $who === 'agency'
        ? StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, "questionnaire/questions/{$question}/comments"), $p)
        : $w[$who]->post("questionnaire/questions/{$question}/comments", $p);

    return (string) $r->assertSuccessful()->json('data.id');
}

/** @return array<string, mixed> */
function repliesWorld(): array
{
    $w = Pl6x2World::build();
    QuestionnaireWorld::send($w)->assertOk();

    return $w;
}

it('a reply of the agency shows for both people of the brand; opening it clears it for that person only; a newer reply shows again', function (): void {
    $w = repliesWorld();
    $thread = qrPost($w, 'anna', 'pain_point', 'What do you mean?');
    expect(homeReplies($w))->toBe(['from' => $w['agency']->name, 'questions' => []]);

    $reply = qrPost($w, 'agency', 'pain_point', 'CANARY_REPLY_TEXT', $thread);
    $mine = homeReplies($w);
    expect(array_column($mine['questions'], 'question'))->toBe(['pain_point'])->and(array_keys($mine['questions'][0]))->toBe(['question', 'replied_at']);
    expect((string) json_encode($mine))->not->toContain('CANARY_REPLY_TEXT')->and((string) json_encode($mine))->not->toContain($w['admin']->name);
    expect(homeReplies($w, 'ben')['questions'])->toHaveCount(1);

    app('auth')->forgetGuards();
    $w['anna']->post('questionnaire/questions/pain_point/replies-read', ['reply' => $reply])->assertOk()->assertJsonPath('data', ['read' => true]);
    expect(homeReplies($w)['questions'])->toBe([])->and(homeReplies($w, 'ben')['questions'])->toHaveCount(1);

    $newer = qrPost($w, 'agency', 'pain_point', 'One more thing.', $thread);
    expect(homeReplies($w)['questions'])->toHaveCount(1);
    // Saying again that the OLD one was read never marks the newer one.
    app('auth')->forgetGuards();
    $w['anna']->post('questionnaire/questions/pain_point/replies-read', ['reply' => $reply])->assertOk();
    expect(homeReplies($w)['questions'])->toHaveCount(1)->and(ClientReplyRead::query()->withoutGlobalScopes()->count())->toBe(1);
    // And a late word about the old one never brings the newer one back.
    foreach ([$newer, $reply] as $ulid) {
        app('auth')->forgetGuards();
        $w['anna']->post('questionnaire/questions/pain_point/replies-read', ['reply' => $ulid])->assertOk();
        expect(homeReplies($w)['questions'])->toBe([]);
    }
});

it('newest first; not counted: a reply of the client, a removed or blanked reply, an agency comment that is not a reply, an answer in the agency\'s own thread', function (): void {
    $w = repliesWorld();
    $a = qrPost($w, 'anna', 'pain_point', 'One');
    $b = qrPost($w, 'anna', 'goal_primary', 'Two');
    qrPost($w, 'ben', 'pain_point', 'A colleague\'s reply', $a);
    $own = qrPost($w, 'agency', 'goal_primary', 'The agency starts a thread of its own');
    qrPost($w, 'agency', 'goal_primary', 'And adds to it', $own);
    expect(homeReplies($w)['questions'])->toBe([]);

    qrPost($w, 'agency', 'pain_point', 'First answer', $a);
    $gone = qrPost($w, 'agency', 'goal_primary', 'Second answer', $b);
    expect(array_column(homeReplies($w)['questions'], 'question'))->toBe(['goal_primary', 'pain_point']);
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, "questionnaire/comments/{$gone}/delete"))->assertSuccessful();
    expect(array_column(homeReplies($w)['questions'], 'question'))->toBe(['pain_point']);

    $blanked = qrPost($w, 'agency', 'goal_primary', 'Third answer', $b);
    expect(homeReplies($w)['questions'])->toHaveCount(2);
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, "questionnaire/comments/{$blanked}/remove-text"))->assertOk();
    expect(array_column(homeReplies($w)['questions'], 'question'))->toBe(['pain_point']);
});

it('only a real reply of that question can be marked: another question\'s, one\'s own comment, a stranger\'s brand and a made-up id are the same 404', function (): void {
    $w = repliesWorld();
    $thread = qrPost($w, 'anna', 'pain_point', 'One');
    $reply = qrPost($w, 'agency', 'pain_point', 'Answer', $thread);
    app('auth')->forgetGuards();
    $w['anna']->post('questionnaire/questions/goal_primary/replies-read', ['reply' => $reply])->assertNotFound();
    $w['anna']->post('questionnaire/questions/pain_point/replies-read', ['reply' => $thread])->assertNotFound();
    $w['anna']->post('questionnaire/questions/no_such/replies-read', ['reply' => $reply])->assertNotFound();
    $w['anna']->post('questionnaire/questions/pain_point/replies-read', ['reply' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])->assertNotFound();
    $w['anna']->post('questionnaire/questions/pain_point/replies-read', [])->assertStatus(422);
    app('auth')->forgetGuards();
    $w['cora']->post('questionnaire/questions/pain_point/replies-read', ['reply' => $reply])->assertNotFound();
    expect(ClientReplyRead::query()->withoutGlobalScopes()->count())->toBe(0);
    app('auth')->forgetGuards();
    $w['anna']->post('questionnaire/questions/pain_point/replies-read', ['reply' => $reply])->assertOk();   // control
});

it('the marks go with the person: a deleted client person leaves none', function (): void {
    $w = repliesWorld();
    $thread = qrPost($w, 'anna', 'pain_point', 'One');
    $reply = qrPost($w, 'agency', 'pain_point', 'Answer', $thread);
    foreach (['anna', 'ben'] as $who) {
        app('auth')->forgetGuards();
        $w[$who]->post('questionnaire/questions/pain_point/replies-read', ['reply' => $reply])->assertOk();
    }
    expect(ClientReplyRead::query()->withoutGlobalScopes()->count())->toBe(2);
    $ids = ClientReplyRead::query()->withoutGlobalScopes()->pluck('client_person_id');
    ClientPerson::query()->withoutGlobalScopes()->whereKey($ids[0])->firstOrFail()->forceDelete();
    expect(ClientReplyRead::query()->withoutGlobalScopes()->pluck('client_person_id')->all())->toBe([$ids[1]]);
});
