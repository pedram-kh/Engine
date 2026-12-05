<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Portal\Services\ClientPeopleService;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pick;
use Tests\Support\PortalFixtures as P;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-6X.1 ruling 8 — the autosave conflict, proved with TWO real PostgreSQL connections (skipped on SQLite by the case). Two client people of
 * the same brand save the same question at the same time with the same base revision: exactly one write lands, the other is refused with
 * `answer_changed` and is handed the other person's text and who wrote it; nothing is overwritten. One question's conflict does not block
 * another question's save by the same person afterwards.
 *
 *   HOLD   the first save is uncommitted; the second waits for the lock the first holds, then is told "answer_changed"
 *   RACE   both start behind one barrier and run at the same moment
 *   PROBE  while the app saves, a second connection's `FOR UPDATE NOWAIT` on the questionnaire row is refused
 */

/** @return array{agency: int, brand: int, admin: int, anna: ClientPerson, ben: ClientPerson, questionnaire: int} */
function lpQuestionnaireWorld(): array
{
    $w = P::world();
    P::armed();
    Feature::activate(ClientOnboardingEnabled::NAME);
    $ctx = app(TenancyContext::class);
    $ctx->setAgencyId($w['agency']->id);
    $people = app(ClientPeopleService::class);
    $anna = $people->add($w['agency'], $w['brand'], $w['admin'], 'Anna Client', 'anna@client.example.test');
    $ben = $people->add($w['agency'], $w['brand'], $w['admin'], 'Ben Client', 'ben@client.example.test');
    DB::table('client_people')->whereIn('id', [$anna->id, $ben->id])->update(['status' => ClientPerson::STATUS_ACTIVE, 'activated_at' => now()]);
    $q = app(QuestionnaireService::class)->send($w['agency'], $w['brand'], $w['admin'])['questionnaire'];

    return ['agency' => $w['agency']->id, 'brand' => $w['brand']->id, 'admin' => $w['admin']->id, 'anna' => $anna->refresh(), 'ben' => $ben->refresh(), 'questionnaire' => $q->id];
}

function lpAnswerJob(array $w, ClientPerson $who, string $text, int $revision = 0): array
{
    return ['op' => 'questionnaire_answer', 'agency_id' => $w['agency'], 'brand_id' => $w['brand'], 'user_id' => $w['admin'], 'person_id' => $who->id, 'key' => 'audience_primary', 'value' => ['text' => $text], 'revision' => $revision];
}

it('HOLD: a second person saving the same question waits for the first, then is refused with the first person\'s text and who wrote it; nothing is overwritten', function (): void {
    $w = lpQuestionnaireWorld();

    $run = L::holdAndRun(
        fn () => app(QuestionnaireService::class)->answer($w['anna'], 'audience_primary', ['text' => 'Anna wrote this'], 0),
        lpAnswerJob($w, $w['ben'], 'Ben wrote this'),
    );

    $out = $run['out'] ?? [];
    expect($run['waited'])->toBeTrue('the second save must wait for the lock the first holds')
        ->and($out['result'] ?? null)->toBe('answer_changed')
        ->and($out['theirs_value'] ?? null)->toBe(['text' => 'Anna wrote this'])
        ->and($out['theirs_by'] ?? null)->toBe($w['anna']->id);
    $row = (array) DB::table('brand_questionnaire_answers')->where('questionnaire_id', $w['questionnaire'])->where('question_key', 'audience_primary')->sole();
    expect(json_decode((string) $row['value'], true))->toBe(['text' => 'Anna wrote this'])->and((int) $row['revision'])->toBe(1)->and((int) $row['answered_by_client_person_id'])->toBe($w['anna']->id);
});

it('RACE: two people saving the same question at the same moment: one lands, one is refused with the other\'s text, one row, revision 1', function (): void {
    $w = lpQuestionnaireWorld();

    $out = L::race([lpAnswerJob($w, $w['anna'], 'Anna wrote this'), lpAnswerJob($w, $w['ben'], 'Ben wrote this')]);

    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['answer_changed', 'ok']);
    $rows = DB::table('brand_questionnaire_answers')->where('questionnaire_id', $w['questionnaire'])->where('question_key', 'audience_primary')->get();
    expect($rows)->toHaveCount(1);
    $row = (array) $rows->sole();
    expect((int) $row['revision'])->toBe(1);
    $loser = Pick::row($out, 'result', 'answer_changed');
    expect($loser['theirs_value'])->toBe(json_decode((string) $row['value'], true))->and($loser['theirs_by'])->toBe((int) $row['answered_by_client_person_id']);
});

it('RACE on a changed answer: both started from revision 1, one lands (revision 2), the other is refused with the winner\'s text', function (): void {
    $w = lpQuestionnaireWorld();
    app(QuestionnaireService::class)->answer($w['anna'], 'audience_primary', ['text' => 'First text'], 0);

    $out = L::race([lpAnswerJob($w, $w['anna'], 'Anna edit', 1), lpAnswerJob($w, $w['ben'], 'Ben edit', 1)]);

    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['answer_changed', 'ok']);
    $row = (array) DB::table('brand_questionnaire_answers')->where('questionnaire_id', $w['questionnaire'])->sole();
    expect((int) $row['revision'])->toBe(2);
    $loser = Pick::row($out, 'result', 'answer_changed');
    expect($loser['theirs_value'])->toBe(json_decode((string) $row['value'], true));
});

it('PROBE: while the app saves an answer, a second connection cannot lock the questionnaire row', function (): void {
    $w = lpQuestionnaireWorld();

    $seen = L::probeWhile('brand_questionnaires', $w['questionnaire'], fn () => app(QuestionnaireService::class)->answer($w['anna'], 'audience_primary', ['text' => 'Locked while saving'], 0));

    expect($seen)->not->toBeEmpty()->and(array_unique($seen))->toBe([true]);
});
