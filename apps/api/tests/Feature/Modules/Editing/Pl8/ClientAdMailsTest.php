<?php

declare(strict_types=1);

use App\Modules\Editing\Mail\ClientAdFeedbackMail;
use App\Modules\Editing\Mail\EditingChangesRequestedMail;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Services\ClientAdNotifier;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Portal\Mail\ClientAdsReadyMail;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2 (plan §9): the mails. Fixed texts in 24 locales (23 machine-written), real rendering per locale; names only
| (the agency, the brand, the batch, made mail-safe) and numbers; never a note, a comment, a person's name of the other side, a file name
| or a signed link; never queued with an address; at most one feedback mail per 30 minutes per recipient and batch; no reminder mail.
*/

const PL8_MAIL_KEYS = ['ads_ready.subject', 'ads_ready.body', 'ads_ready.cta', 'ads_updated.subject', 'ads_updated.body', 'count', 'feedback.subject', 'feedback.body', 'feedback.cta', 'editor_line'];

/** The text a reader sees: tags gone, entities decoded, spaces folded. */
function pl8Text(string $html): string
{
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/** @return list<string> */
function pl8Locales(): array
{
    $l = array_map('basename', glob(lang_path('*'), GLOB_ONLYDIR) ?: []);
    expect($l)->toHaveCount(24);

    return $l;
}

it('every key exists in all 24 locales, with the same placeholders as English, and none is English outside English', function (): void {
    foreach (pl8Locales() as $l) {
        foreach (PL8_MAIL_KEYS as $k) {
            $s = __("client_ads.{$k}", [], $l);
            $en = __("client_ads.{$k}", [], 'en');
            expect($s)->not->toBe("client_ads.{$k}", "{$l} {$k} missing");
            preg_match_all('/:[a-z]+/', $en, $a);
            preg_match_all('/:[a-z]+/', $s, $b);
            expect(array_values(array_unique($b[0])))->toEqualCanonicalizing(array_values(array_unique($a[0])), "{$l} {$k} placeholders");
            if ($l !== 'en') {
                expect($s)->not->toBe($en, "{$l} {$k} is English");
            }
        }
    }
});

it('renders for real in every locale: the portal mail (ready and updated), the agency feedback mail, the editor line', function (): void {
    foreach (pl8Locales() as $l) {
        foreach ([false, true] as $again) {
            $m = new ClientAdsReadyMail('Bright Harbour', 'Spring ads', 3, 'https://portal.example.test/p/key/ads', $again, $l);
            $text = pl8Text($m->render());
            $body = __($again ? 'client_ads.ads_updated.body' : 'client_ads.ads_ready.body', ['agency' => 'Bright Harbour', 'batch' => 'Spring ads'], $l);
            expect($text)->toContain($body)->toContain(__('client_ads.ads_ready.cta', [], $l))->toContain(__('client_ads.count', ['count' => 3], $l));
            expect($text)->not->toContain('client_ads.');
            expect($m->envelope()->subject)->toBe(__($again ? 'client_ads.ads_updated.subject' : 'client_ads.ads_ready.subject', ['agency' => 'Bright Harbour'], $l));
        }
        $f = (new ClientAdFeedbackMail('Mia Manager', 'Acme', 'Spring ads', 2, 1, 'https://app.example.test/brands/b/waves/w'))->locale($l);
        $ft = pl8Text($f->render());
        expect($ft)->toContain(__('client_ads.feedback.body', ['brand' => 'Acme', 'batch' => 'Spring ads', 'approved' => 2, 'changes' => 1], $l))->toContain(__('client_ads.feedback.cta', [], $l));
        expect($ft)->not->toContain('client_ads.');
        $e = (new EditingChangesRequestedMail('Edi Tor', '01JOBULID0000000000000000', true))->locale($l);
        expect(pl8Text($e->render()))->toContain(__('client_ads.editor_line', [], $l));
    }
    // Control: without the client flag the editor mail has no client line.
    expect(pl8Text((new EditingChangesRequestedMail('Edi Tor', '01JOBULID0000000000000000'))->locale('en')->render()))->not->toContain(__('client_ads.editor_line', [], 'en'));
});

it('a send mails each invited or active person of the brand, sent now (never queued), with no signed link and no note; a removed person gets none', function (): void {
    Mail::fake();
    $w = P::approved();
    $removed = ClientPerson::query()->withoutGlobalScopes()->where('id', $w['ben']->id)->firstOrFail();
    $removed->forceFill(['status' => ClientPerson::STATUS_REMOVED])->save();
    config(['portal.url' => 'https://portal.example.test']);
    P::send($w, 'Spring ads', null, true, null, 'Private batch note')->assertCreated();
    Mail::assertSent(ClientAdsReadyMail::class, 1);
    Mail::assertSent(ClientAdsReadyMail::class, fn (ClientAdsReadyMail $m): bool => $m->hasTo(P::ZELDA) && ! $m->again);
    Mail::assertNotSent(ClientAdsReadyMail::class, fn (ClientAdsReadyMail $m): bool => $m->hasTo(P::BEN));
    Mail::assertNotQueued(ClientAdsReadyMail::class);   // the world's earlier PL-6 steps queue their own mails
    Mail::assertSent(ClientAdsReadyMail::class, function (ClientAdsReadyMail $m): bool {
        $html = $m->render();
        expect($html)->toContain('Spring ads');   // control: the batch name is there
        expect($html)->not->toContain(FakeFootageStorage::CANARY);
        expect($html)->not->toContain('Private batch note');
        expect($html)->not->toContain('Yorick');

        return true;
    });
});

it('with no portal address the send mails nobody and logs a code only; the send itself stands', function (): void {
    Mail::fake();
    $w = P::approved();
    config(['portal.url' => '']);
    $logged = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $e) use (&$logged): void {
        $logged[] = [$e->message, $e->context];
    });
    P::send($w)->assertCreated();
    Mail::assertNotSent(ClientAdsReadyMail::class);
    expect($logged)->toContain(['client_ads.mail_skipped', ['reason' => 'no_portal_address']]);
});

it('names typed by people are made mail-safe: no Markdown, no link, at most 80 characters', function (): void {
    $safe = ClientAdNotifier::mailSafe('[Click](https://evil.example.test) *Spring* <b>ads</b>');
    foreach (['[', '(', '<', '*', ':', '/'] as $ch) {
        expect(str_contains($safe, $ch))->toBeFalse($ch);
    }
    expect($safe)->toContain('Spring');   // control: the words stay
    expect(mb_strlen(ClientAdNotifier::mailSafe(str_repeat('a', 200))))->toBe(80);
    expect(ClientAdNotifier::mailSafe('***'))->toBe('—');
    expect(ClientAdNotifier::mailSafe("Brand & Co. 'Spring' - 2027"))->toBe("Brand & Co. 'Spring' - 2027");   // control
});

it('the feedback mail: once per 30 minutes per recipient and batch; the bell rings each time; after 30 minutes, mailed again', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $z = P::client($w);
    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();
    $id = ClientAdSubmission::query()->withoutGlobalScopes()->sole()->id;
    $to = static fn (): int => Mail::sent(ClientAdFeedbackMail::class, fn (ClientAdFeedbackMail $m): bool => $m->hasTo($w['manager']->email))->count();
    $bells = static fn (): int => Notification::query()->where('type', 'client_ad_batch.submitted')->where('recipient_user_id', $w['manager']->id)->count();
    expect([$to(), $bells()])->toBe([1, 1]);
    $this->travel(29)->minutes();
    app(ClientAdNotifier::class)->submitted($id);
    expect([$to(), $bells()])->toBe([1, 2]);
    $this->travel(2)->minutes();
    app(ClientAdNotifier::class)->submitted($id);
    expect([$to(), $bells()])->toBe([2, 3]);
    Mail::assertNotQueued(ClientAdFeedbackMail::class);
});

it('e-mail off for client_ad_batch.submitted stops that person\'s mail; the bell stays; a colleague is still mailed', function (): void {
    Mail::fake();
    $w = P::approved();
    NotificationPreference::factory()->ofType(NotificationType::ClientAdBatchSubmitted)->channel(NotificationChannel::Email)->disabled()->createOne(['user_id' => $w['manager']->id]);
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $z = P::client($w);
    P::decideAll($z, $batch);
    P::submit($z, $batch)->assertOk();
    Mail::assertNotSent(ClientAdFeedbackMail::class, fn (ClientAdFeedbackMail $m): bool => $m->hasTo($w['manager']->email));
    expect(Notification::query()->where('type', 'client_ad_batch.submitted')->where('recipient_user_id', $w['manager']->id)->count())->toBe(1);
    Mail::assertSent(ClientAdFeedbackMail::class, fn (ClientAdFeedbackMail $m): bool => $m->hasTo($w['admin']->email));   // control
});

it('no reminder mail exists: nothing is scheduled for client ad review', function (): void {
    // The schedule is written in bootstrap/app.php (withSchedule); a test app does not boot it, so the source is read.
    $schedule = (string) file_get_contents(base_path('bootstrap/app.php'));
    expect($schedule)->toContain('withSchedule');   // control: this is the schedule
    expect($schedule)->not->toContain('client-ad');
    expect($schedule)->not->toContain('ClientAd');
    expect(Str::of(implode("\n", array_map('file_get_contents', glob(app_path('Modules/Editing/Console/*.php')) ?: [])))->contains('ClientAd'))->toBeFalse();
});
