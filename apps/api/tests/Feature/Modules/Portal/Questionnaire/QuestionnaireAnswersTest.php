<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Mail\ClientQuestionnaireMail;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\Pick;
use Tests\Support\QuestionnaireWorld;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-6X.1 S3: send, read, answer, the stale-write refusal. The two-connection proof is in QuestionnaireRaceTest. */

it('is the fixed 404 with the flag off and before the questionnaire is sent', function (): void {
    $w = QuestionnaireWorld::build(send: false);
    $w['anna']->get('questionnaire')->assertNotFound()->assertJsonPath('errors.0.code', 'not_found');
    QuestionnaireWorld::answer($w['anna'], 'goal_primary', ['choice' => ['sales']])->assertNotFound();
    expect(BrandQuestionnaireAnswer::query()->withoutGlobalScopes()->count())->toBe(0);

    QuestionnaireWorld::send($w)->assertOk();
    $w['anna']->get('questionnaire')->assertOk();
    Feature::deactivate(ClientOnboardingEnabled::NAME);
    $w['anna']->get('questionnaire')->assertNotFound();
});

it('sends ONE portal mail per listed person, an invitation only, and again when asked', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build(send: false);
    QuestionnaireWorld::send($w)->assertOk()->assertJsonPath('data.resent', false)->assertJsonPath('data.state', 'open');
    $sent = Mail::sent(ClientQuestionnaireMail::class);
    expect($sent->count())->toBeGreaterThanOrEqual(2);
    foreach ($sent as $mail) {
        $html = $mail->render();
        expect($html)->toContain($w['key'])->and($html)->not->toContain('goal_primary')->and($html)->not->toContain('code=');
    }
    QuestionnaireWorld::send($w)->assertOk()->assertJsonPath('data.resent', true);
    expect(BrandQuestionnaire::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('only admin and manager send it', function (): void {
    $w = QuestionnaireWorld::build(send: false);
    QuestionnaireWorld::send($w, 'staff')->assertForbidden();
    expect(BrandQuestionnaire::query()->withoutGlobalScopes()->count())->toBe(0);
    QuestionnaireWorld::send($w, 'manager')->assertOk();
});

it('shows 35 questions in the fixed sections with nothing answered', function (): void {
    $w = QuestionnaireWorld::build();
    $r = $w['anna']->get('questionnaire')->assertOk();
    expect($r->json('data.questions'))->toHaveCount(35)
        ->and($r->json('data.progress.answered'))->toBe(0)
        ->and($r->json('data.progress.total'))->toBe(35)
        ->and(array_column($r->json('data.progress.sections'), 'total'))->toBe([3, 4, 5, 5, 6, 4, 2, 6]);
});

it('records an answer, counts it, and lets the other person see who wrote it', function (): void {
    $w = QuestionnaireWorld::build();
    $r = QuestionnaireWorld::answer($w['anna'], 'goal_primary', ['choice' => ['sales']])->assertOk();
    expect($r->json('data.question.revision'))->toBe(1)
        ->and($r->json('data.question.answered_by.mine'))->toBeTrue()
        ->and($r->json('data.progress.answered'))->toBe(1);
    $seen = Pick::row($w['ben']->get('questionnaire')->assertOk()->json('data.questions'), 'key', 'goal_primary');
    expect($seen['value'])->toBe(['choice' => ['sales']])
        ->and($seen['answered_by']['mine'])->toBeFalse()
        ->and($seen['answered_by']['name'])->not->toBeNull();
});

it('refuses a stale write and returns the other person\'s text and who wrote it, per answer', function (): void {
    $w = QuestionnaireWorld::build();
    QuestionnaireWorld::answer($w['anna'], 'pain_point', ['text' => 'Anna wrote this'])->assertOk();
    // Ben still thinks there is no answer: revision 0.
    $r = QuestionnaireWorld::answer($w['ben'], 'pain_point', ['text' => 'Ben wrote this'], 0)->assertStatus(409)->assertJsonPath('errors.0.code', 'answer_changed');
    expect($r->json('errors.0.meta.theirs.value'))->toBe(['text' => 'Anna wrote this'])
        ->and($r->json('errors.0.meta.theirs.revision'))->toBe(1)
        ->and($r->json('errors.0.meta.theirs.answered_by.mine'))->toBeFalse()
        ->and($r->json('errors.0.meta.theirs.answered_by.name'))->not->toBeNull();
    expect(BrandQuestionnaireAnswer::query()->withoutGlobalScopes()->where('question_key', 'pain_point')->value('value'))->toBe(['text' => 'Anna wrote this']);

    // A different answer is not blocked by the first: the conflict is per answer, not per section.
    QuestionnaireWorld::answer($w['ben'], 'emotional_driver', ['text' => 'Ben, other question'], 0)->assertOk();
    // "Use theirs" then "Keep mine": Ben retries with the revision he was given.
    QuestionnaireWorld::answer($w['ben'], 'pain_point', ['text' => 'Ben wrote this'], 1)->assertOk()->assertJsonPath('data.question.revision', 2);
});

it('treats the same value as a no-op, and an empty value as clearing the answer', function (): void {
    $w = QuestionnaireWorld::build();
    QuestionnaireWorld::answer($w['anna'], 'pain_point', ['text' => 'Same'])->assertOk();
    QuestionnaireWorld::answer($w['ben'], 'pain_point', ['text' => 'Same'], 0)->assertOk()->assertJsonPath('data.question.revision', 1);
    QuestionnaireWorld::answer($w['anna'], 'pain_point', null, 1)->assertOk()->assertJsonPath('data.question.answered', false)->assertJsonPath('data.progress.answered', 0);
});

it('refuses values a question does not take, with a plain code', function (): void {
    $w = QuestionnaireWorld::build();
    QuestionnaireWorld::answer($w['anna'], 'goal_primary', ['choice' => ['not_a_goal']])->assertStatus(422)->assertJsonPath('errors.0.code', 'answer_not_a_choice');
    QuestionnaireWorld::answer($w['anna'], 'pain_point', ['text' => str_repeat('x', 5000)])->assertStatus(422)->assertJsonPath('errors.0.code', 'answer_too_long');
    QuestionnaireWorld::answer($w['anna'], 'imagery_links', ['url' => 'http://insecure.example.test/x'])->assertStatus(422);
    QuestionnaireWorld::answer($w['anna'], 'guidelines_file', ['text' => 'x'])->assertStatus(422);
    QuestionnaireWorld::answer($w['anna'], 'no_such_question', ['text' => 'x'])->assertNotFound();
    expect(BrandQuestionnaireAnswer::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('submits only when the required questions are answered, once, and tells the agency', function (): void {
    $w = QuestionnaireWorld::build();
    $w['anna']->post('questionnaire/submit')->assertStatus(422)->assertJsonPath('errors.0.code', 'required_missing');
    expect(BrandQuestionnaire::query()->withoutGlobalScopes()->value('submitted_at'))->toBeNull();

    QuestionnaireWorld::fillRequired($w, $w['anna']);
    $r = $w['anna']->get('questionnaire')->assertOk();
    expect($r->json('data.progress.complete'))->toBeTrue()->and($r->json('data.progress.answered'))->toBeLessThan(36);

    $w['anna']->post('questionnaire/submit')->assertOk()->assertJsonPath('data.state', 'submitted');
    expect(AuditLog::query()->where('action', 'questionnaire.submitted')->count())->toBe(1)
        ->and(Notification::query()->where('type', 'questionnaire.submitted')->count())->toBeGreaterThan(0);
    $w['ben']->post('questionnaire/submit')->assertOk();
    expect(AuditLog::query()->where('action', 'questionnaire.submitted')->count())->toBe(1);
});

it('batches the changes after submit: one audit row and one notification per recipient in the window', function (): void {
    $w = QuestionnaireWorld::build();
    QuestionnaireWorld::fillRequired($w, $w['anna']);
    $w['anna']->post('questionnaire/submit')->assertOk();
    $told = Notification::query()->where('type', 'questionnaire.submitted')->count();

    QuestionnaireWorld::answer($w['ben'], 'pain_point', ['text' => 'A change'], 1)->assertOk();
    QuestionnaireWorld::answer($w['ben'], 'pain_point', ['text' => 'A second change'], 2)->assertOk();
    // the submit set the mark a moment ago: a change inside the window is not told again
    expect(Notification::query()->where('type', 'questionnaire.changed_after_submit')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'questionnaire.changed_after_submit')->count())->toBe(1)
        ->and($told)->toBeGreaterThan(0);
    expect(BrandQuestionnaire::query()->withoutGlobalScopes()->value('changed_after_submit_at'))->not->toBeNull();

    $this->travel(31)->minutes();
    QuestionnaireWorld::answer($w['ben'], 'pain_point', ['text' => 'Much later'], 3)->assertOk();
    expect(Notification::query()->where('type', 'questionnaire.changed_after_submit')->count())->toBeGreaterThan(0)
        ->and(AuditLog::query()->where('action', 'questionnaire.changed_after_submit')->count())->toBe(2);
});
