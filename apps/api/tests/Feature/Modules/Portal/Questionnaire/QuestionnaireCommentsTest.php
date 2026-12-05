<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Models\WaveClientComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.1 ruling 7: question comments live in a SIBLING table (the PL-5 table is not altered) and behave like the wave comments: reply,
 * resolve, edit, delete, the admin's "Remove text", and a deleted person becomes "a former client contact".
 */

function qcPost(array $w, string $who, string $question, string $body, ?string $parent = null)
{
    $p = ['body' => $body, 'request_id' => (string) Str::uuid()] + ($parent === null ? [] : ['parent' => $parent]);

    return $who === 'agency'
        ? StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, "questionnaire/questions/{$question}/comments"), $p)
        : $w[$who]->post("questionnaire/questions/{$question}/comments", $p);
}

it('a client person posts, the other person and the agency read it, and the question counts it as open', function (): void {
    $w = QuestionnaireWorld::build();
    $waveComments = WaveClientComment::query()->withoutGlobalScopes()->count();
    $id = qcPost($w, 'anna', 'pain_point', 'What do you mean here?')->assertOk()->json('data.id');

    $ben = $w['ben']->get('questionnaire/comments')->assertOk()->json('data');
    expect($ben)->toHaveCount(1)->and($ben[0]['body'])->toBe('What do you mean here?')->and($ben[0]['author']['mine'])->toBeFalse();
    $agency = StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'questionnaire/comments'))->assertOk()->json('data');
    expect($agency[0]['id'])->toBe($id);
    $q = collect($w['ben']->get('questionnaire')->json('data.questions'))->firstWhere('key', 'pain_point');
    expect($q['open_threads'])->toBe(1);
    // the wave-comment table is untouched
    expect(WaveClientComment::query()->withoutGlobalScopes()->count())->toBe($waveComments);
    expect(DB::table('brand_questionnaire_comments')->count())->toBe(1);
});

it('replies, edits, resolves, reopens and deletes, each only by the right person', function (): void {
    $w = QuestionnaireWorld::build();
    $id = qcPost($w, 'anna', 'pain_point', 'First')->assertOk()->json('data.id');
    $w['ben']->post("questionnaire/comments/{$id}/edit", ['body' => 'Not mine'])->assertNotFound();
    $w['anna']->post("questionnaire/comments/{$id}/edit", ['body' => 'First, edited'])->assertOk()->assertJsonPath('data.body', 'First, edited');
    $reply = qcPost($w, 'agency', 'pain_point', 'Answer from the agency', $id)->assertCreated()->json('data.id');
    expect($reply)->not->toBe($id);
    // once it has a reply the author can no longer edit it (as on the wave)
    $w['anna']->post("questionnaire/comments/{$id}/edit", ['body' => 'Too late'])->assertNotFound();
    // only the thread's author (or the agency) resolves and reopens, as on the wave
    $w['ben']->post("questionnaire/comments/{$id}/resolve")->assertNotFound();
    $w['anna']->post("questionnaire/comments/{$id}/resolve")->assertOk()->assertJsonPath('data.resolved_at', fn ($v) => $v !== null);
    $w['ben']->post("questionnaire/comments/{$id}/reopen")->assertNotFound();
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, "questionnaire/comments/{$id}/reopen"))->assertOk()->assertJsonPath('data.resolved_at', null);
    $w['ben']->post("questionnaire/comments/{$id}/delete")->assertNotFound();
    $w['anna']->post("questionnaire/comments/{$id}/delete")->assertOk();
    $shown = $w['ben']->get('questionnaire/comments')->json('data');
    expect(collect($shown)->firstWhere('id', $id)['state'])->toBe('deleted')->and(collect($shown)->firstWhere('id', $id)['body'])->toBeNull();
});

it('"Remove text" is the admin\'s (and manager\'s) only: the text goes, the row and the thread stay', function (): void {
    $w = QuestionnaireWorld::build();
    $id = qcPost($w, 'anna', 'pain_point', 'Something that should go')->assertOk()->json('data.id');
    StrategyFixtures::call($w['staff'], 'POST', QuestionnaireWorld::url($w, "questionnaire/comments/{$id}/remove-text"))->assertForbidden();
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, "questionnaire/comments/{$id}/remove-text"))->assertOk()->assertJsonPath('data.state', 'text_removed');
    $row = collect($w['ben']->get('questionnaire/comments')->json('data'))->firstWhere('id', $id);
    expect($row['body'])->toBeNull()->and($row['state'])->toBe('text_removed');
    expect(str_contains((string) DB::table('brand_questionnaire_comments')->where('ulid', $id)->value('body'), 'should go'))->toBeFalse('the text must be gone from the row');
});

it('audit rows for comments hold ids and codes, never the text', function (): void {
    $w = QuestionnaireWorld::build();
    $id = qcPost($w, 'anna', 'pain_point', 'A very private sentence')->assertOk()->json('data.id');
    $w['anna']->post("questionnaire/comments/{$id}/edit", ['body' => 'Another private sentence'])->assertOk();
    $rows = json_encode(AuditLog::query()->where('action', 'like', 'questionnaire_comment.%')->get()->toArray(), JSON_THROW_ON_ERROR);
    expect(AuditLog::query()->where('action', 'like', 'questionnaire_comment.%')->count())->toBe(2)
        ->and(str_contains($rows, 'private sentence'))->toBeFalse();
});

it('a deleted client person shows as "a former client contact" and a removed one loses the portal at once', function (): void {
    $w = QuestionnaireWorld::build();
    $id = qcPost($w, 'anna', 'pain_point', 'Mine')->assertOk()->json('data.id');
    $ulid = (string) DB::table('client_people')->where('email_normalized', 'anna@client.example.test')->value('ulid');
    StrategyFixtures::call($w['admin'], 'DELETE', QuestionnaireWorld::url($w, "client-access/people/{$ulid}/access"))->assertSuccessful();
    $row = collect($w['ben']->get('questionnaire/comments')->json('data'))->firstWhere('id', $id);
    expect($row['author']['former'])->toBeTrue()->and($row['author']['name'])->toBeNull();
    $w['anna']->get('questionnaire')->assertStatus(401);
    $w['anna']->post('questionnaire/questions/pain_point/answer', ['value' => ['text' => 'x'], 'revision' => 0])->assertStatus(401);
});
