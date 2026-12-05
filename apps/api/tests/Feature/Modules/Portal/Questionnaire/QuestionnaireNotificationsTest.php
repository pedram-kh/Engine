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
use Tests\Support\QuestionnaireWorld;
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
    Mail::assertQueued(QuestionnaireActivityMail::class, static fn (QuestionnaireActivityMail $m): bool => ! $m->changedAfterSubmit);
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
