<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Portal\Questionnaire\Mail\QuestionnaireActivityMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.1 ruling 4: on submit, every admin and manager of the agency is told in-app and by e-mail, by their OWN preferences. The proof
 * of the e-mail guard (the file is in the guarded set of EmailPreferenceGuardArchitectureTest): one email=false row stops exactly that
 * person's mail, leaves the in-app row, and leaves everyone else's mail alone.
 */

it('tells every admin and manager, in-app and by e-mail, and never staff or another agency', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    QuestionnaireWorld::fillRequired($w, $w['anna']);
    $w['anna']->post('questionnaire/submit')->assertOk();

    $told = Notification::query()->where('type', NotificationType::QuestionnaireSubmitted->value)->pluck('recipient_user_id')->all();
    expect($told)->toContain($w['admin']->id)->and($told)->toContain($w['manager']->id)
        ->and($told)->not->toContain($w['staff']->id)->and($told)->not->toContain($w['otherAdmin']->id);
    Mail::assertQueued(QuestionnaireActivityMail::class, 2);
    Mail::assertQueued(QuestionnaireActivityMail::class, static fn (QuestionnaireActivityMail $m): bool => $m->kind === 'submitted');
});

it('an email=false row stops that person\'s mail, keeps their in-app row, and leaves the other person\'s mail', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    NotificationPreference::factory()->ofType(NotificationType::QuestionnaireSubmitted)->channel(NotificationChannel::Email)->disabled()
        ->createOne(['user_id' => $w['admin']->id]);
    QuestionnaireWorld::fillRequired($w, $w['anna']);
    $w['anna']->post('questionnaire/submit')->assertOk();

    Mail::assertQueued(QuestionnaireActivityMail::class, 1);
    Mail::assertQueued(QuestionnaireActivityMail::class, static fn (QuestionnaireActivityMail $m): bool => $m->hasTo($w['manager']->email));
    Mail::assertNotQueued(QuestionnaireActivityMail::class, static fn (QuestionnaireActivityMail $m): bool => $m->hasTo($w['admin']->email));
    expect(Notification::query()->where('recipient_user_id', $w['admin']->id)->where('type', NotificationType::QuestionnaireSubmitted->value)->count())->toBe(1);
});

it('carries no answer, no file name and no address in the notification, the mail or the audit rows', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    QuestionnaireWorld::fillRequired($w, $w['anna']);
    QuestionnaireWorld::upload($w, $w['anna'], 'guidelines_file', QuestionnaireWorld::PDF, 'SECRET-NAME.pdf')->assertOk();
    $w['anna']->post('questionnaire/submit')->assertOk();

    $rows = json_encode([
        Notification::query()->get()->map(static fn ($n): array => ['d' => $n->data, 't' => $n->type->value])->all(),
        AuditLog::query()->get()->map(static fn ($a): array => ['m' => $a->metadata ?? null, 'b' => $a->before ?? null, 'a' => $a->after ?? null])->all(),
    ], JSON_THROW_ON_ERROR);
    foreach (['SECRET-NAME', 'Plain answer', 'pat@client.example.test', '@client.example.test'] as $needle) {
        expect(str_contains($rows, $needle))->toBeFalse("{$needle} leaked into a notification or an audit row");
    }
    Mail::assertQueued(QuestionnaireActivityMail::class, static function (QuestionnaireActivityMail $m): bool {
        $body = $m->render();

        return ! str_contains($body, 'SECRET-NAME') && ! str_contains($body, 'Plain answer') && ! str_contains($body, 'pat@client.example.test');
    });
});

/*
 * PL-6X.1 Part 0.2: a client person's comment or reply tells the AGENCY (admins and managers, in-app and by e-mail by preference, batched
 * as PL-5). The client gets no automatic notice of an agency comment (the agency uses "Notify client"). The mail links to the answers
 * page (Part 0.4), never to /brands/{ulid}.
 */
function qnNotifyPost(array $w, string $who, string $text, ?string $parent = null)
{
    $p = ['body' => $text, 'request_id' => (string) Str::uuid()] + ($parent === null ? [] : ['parent' => $parent]);

    return $who === 'admin'
        ? StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'questionnaire/questions/pain_point/comments'), $p)
        : $w[$who]->post('questionnaire/questions/pain_point/comments', $p);
}

it('a client comment tells every admin and manager, in-app and by e-mail, never staff, another agency or the client', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    qnNotifyPost($w, 'anna', 'CommentSecret one')->assertOk();

    $type = NotificationType::QuestionnaireCommentPosted->value;
    $told = Notification::query()->where('type', $type)->pluck('recipient_user_id')->all();
    expect($told)->toContain($w['admin']->id)->and($told)->toContain($w['manager']->id)
        ->and($told)->not->toContain($w['staff']->id)->and($told)->not->toContain($w['otherAdmin']->id)->and(count($told))->toBe(2);
    Mail::assertQueued(QuestionnaireActivityMail::class, 2);
    Mail::assertQueued(QuestionnaireActivityMail::class, static fn (QuestionnaireActivityMail $m): bool => $m->kind === 'comment'
        && str_ends_with($m->actionUrl, '/brands/'.$w['brand']->ulid.'/questionnaire'));
});

it('0.4: the RENDERED mail of every kind carries the link to the answers page, and not the bare brand page', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    qnNotifyPost($w, 'anna', 'CommentSecret link')->assertOk();
    QuestionnaireWorld::fillRequired($w, $w['anna']);
    $w['anna']->post('questionnaire/submit')->assertOk();
    $answers = rtrim((string) config('app.frontend_main_url', 'http://127.0.0.1:5173'), '/').'/brands/'.$w['brand']->ulid.'/questionnaire';
    $kinds = [];
    Mail::assertQueued(QuestionnaireActivityMail::class, static function (QuestionnaireActivityMail $m) use ($answers, &$kinds): bool {
        $kinds[$m->kind] = true;
        $body = $m->render();
        // The answers link is in the body; the same link with the last segment cut off (the brand page) is never the link itself.
        $bare = substr($answers, 0, -strlen('/questionnaire'));

        return str_contains($body, $answers) && ! str_contains($body, 'href="'.$bare.'"');
    });
    expect(array_keys($kinds))->toContain('comment')->and(array_keys($kinds))->toContain('submitted');
    // Positive control: a mail whose link is the bare brand page does NOT pass the same check.
    $wrong = new QuestionnaireActivityMail('A', 'B', 'comment', substr($answers, 0, -strlen('/questionnaire')));
    expect(str_contains($wrong->render(), $answers))->toBeFalse();
});

it('a reply by the other client person tells the agency too, once per batch, and a new batch after the window', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    $root = qnNotifyPost($w, 'anna', 'Root')->assertOk()->json('data.id');
    qnNotifyPost($w, 'ben', 'Reply', $root)->assertOk();
    $type = NotificationType::QuestionnaireCommentPosted->value;
    expect(Notification::query()->where('type', $type)->count())->toBe(2);
    Mail::assertQueued(QuestionnaireActivityMail::class, 2);

    Carbon\Carbon::setTestNow(Carbon\Carbon::now()->addMinutes(31));
    qnNotifyPost($w, 'ben', 'Later', $root)->assertOk();
    expect(Notification::query()->where('type', $type)->count())->toBe(4);
    Mail::assertQueued(QuestionnaireActivityMail::class, 4);
    Carbon\Carbon::setTestNow();
});

it('an agency comment notifies nobody automatically: the client gets nothing, and neither does the agency', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    $before = Notification::query()->count();
    qnNotifyPost($w, 'admin', 'From the agency')->assertSuccessful();

    expect(Notification::query()->count())->toBe($before);
    Mail::assertNotQueued(QuestionnaireActivityMail::class);
});

it('a retried comment (same request id) does not tell the agency twice, and the e-mail preference is honoured', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    NotificationPreference::factory()->ofType(NotificationType::QuestionnaireCommentPosted)->channel(NotificationChannel::Email)->disabled()
        ->createOne(['user_id' => $w['admin']->id]);
    $p = ['body' => 'Once', 'request_id' => (string) Str::uuid()];
    $w['anna']->post('questionnaire/questions/pain_point/comments', $p)->assertOk();
    $w['anna']->post('questionnaire/questions/pain_point/comments', $p)->assertOk();

    expect(Notification::query()->where('type', NotificationType::QuestionnaireCommentPosted->value)->count())->toBe(2);
    Mail::assertQueued(QuestionnaireActivityMail::class, 1);
    Mail::assertNotQueued(QuestionnaireActivityMail::class, static fn (QuestionnaireActivityMail $m): bool => $m->hasTo($w['admin']->email));
});

it('carries no comment text, no name and no address in the comment notification or its mail', function (): void {
    Mail::fake();
    $w = QuestionnaireWorld::build();
    qnNotifyPost($w, 'anna', 'CommentSecret two')->assertOk();

    $rows = json_encode(Notification::query()->where('type', NotificationType::QuestionnaireCommentPosted->value)->get()->map(static fn ($n): array => $n->data ?? [])->all(), JSON_THROW_ON_ERROR);
    expect(str_contains($rows, 'CommentSecret'))->toBeFalse()->and(str_contains($rows, '@client.example.test'))->toBeFalse()->and($rows)->toContain('pain_point');
    Mail::assertQueued(QuestionnaireActivityMail::class, static fn (QuestionnaireActivityMail $m): bool => ! str_contains($m->render(), 'CommentSecret') && ! str_contains($m->render(), '@client.example.test'));
});
