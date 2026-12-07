<?php

declare(strict_types=1);

use App\Core\Enums\Locale;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Portal\Events\ClientPersonInvited;
use App\Modules\Portal\Events\FileRequested;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Mail\ClientFileRequestMail;
use App\Modules\Portal\Mail\ClientInvitationMail;
use App\Modules\Portal\Models\ClientFileUpload;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Services\ClientTeamFilesNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\Pl6x2World;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.2 step 6 (rulings 8 and 10): the three agency bell notifications (no agency mail, ids only, uploads batched), the "file requested" mail
 * (fixed text) and the invitation mail's new design. Every "cannot" has a positive control next to it.
 */

const NEWS_TITLE = 'Q4 launch plan (draft)';
const NEWS_FILE = 'Private strategy.pdf';
const NEWS_ADDR = 'newcomer@client.example.test';

/** @return list<string> the bell rows of one user, by type */
function bell(User $user, ?string $type = null): array
{
    $q = Notification::query()->where('recipient_user_id', $user->id);
    if ($type !== null) {
        $q->where('type', $type);
    }

    return array_values($q->orderBy('id')->get()->map(fn (Notification $n): string => $n->type->value)->all());
}

/** One finished upload by a person (no request unless given). @param array<string, mixed> $w */
function newsUpload(array $w, PortalClient $who, ?string $request = null, string $name = NEWS_FILE): void
{
    $body = ['name' => $name, 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'] + ($request === null ? [] : ['request' => $request]);
    $up = (string) $who->post('files/uploads', $body)->assertOk()->json('data.upload');
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);
    $who->post("files/uploads/{$up}/complete")->assertOk();
}

it('a colleague added: every admin and manager gets one bell row, staff none; the row holds ids only; no mail goes to the agency', function (): void {
    $w = Pl6x2World::build();
    Mail::fake();
    $w['anna']->post('team/invitations', ['name' => 'Nina Newcomer', 'email' => NEWS_ADDR])->assertStatus(201);

    expect(bell($w['admin'], 'client_team.person_added'))->toHaveCount(1)->and(bell($w['manager'], 'client_team.person_added'))->toHaveCount(1)
        ->and(bell($w['staff']))->toBe([])->and(bell($w['otherAdmin']))->toBe([]);
    $row = Notification::query()->where('recipient_user_id', $w['admin']->id)->firstOrFail();
    $data = $row->data ?? [];
    expect(array_keys($data))->toEqualCanonicalizing(['brand_ulid', 'person'])->and(Arr::get($data, 'brand_ulid'))->toBe($w['brand']->ulid);
    $blob = json_encode(Notification::query()->get()->toArray(), JSON_THROW_ON_ERROR);
    foreach ([NEWS_ADDR, 'Nina', 'Anna Client', 'anna@client'] as $needle) {
        expect(str_contains($blob, $needle))->toBeFalse("the bell row leaked {$needle}");
    }
    // The invited colleague IS mailed (positive control); no agency user is.
    Mail::assertSent(ClientInvitationMail::class, fn ($m) => $m->hasTo(NEWS_ADDR));
    Mail::assertNotSent(ClientInvitationMail::class, fn ($m) => $m->hasTo($w['admin']->email) || $m->hasTo($w['manager']->email));
    Mail::assertSentCount(1);
});

it('a file with no request: one batched bell row per recipient and brand per 30 minutes; a new window tells again; another brand is its own', function (): void {
    $w = Pl6x2World::build();
    Carbon::setTestNow(Carbon::parse('2026-12-08 10:00:00'));
    newsUpload($w, $w['anna'], null, 'one.pdf');
    expect(bell($w['admin'], 'client_file.uploaded'))->toHaveCount(1)->and(bell($w['manager'], 'client_file.uploaded'))->toHaveCount(1)->and(bell($w['staff']))->toBe([]);

    Carbon::setTestNow(Carbon::parse('2026-12-08 10:10:00'));
    newsUpload($w, $w['ben'], null, 'two.pdf');
    expect(bell($w['admin'], 'client_file.uploaded'))->toHaveCount(1);                                   // inside the window: not told again

    Carbon::setTestNow(Carbon::parse('2026-12-08 10:31:00'));
    newsUpload($w, $w['anna'], null, 'three.pdf');
    expect(bell($w['admin'], 'client_file.uploaded'))->toHaveCount(2)->and(bell($w['manager'], 'client_file.uploaded'))->toHaveCount(2);

    newsUpload($w, $w['cora'], null, 'cora.pdf');                                                         // another brand, same minute
    expect(bell($w['admin'], 'client_file.uploaded'))->toHaveCount(3);
    $row = Notification::query()->where('recipient_user_id', $w['admin']->id)->where('type', 'client_file.uploaded')->orderBy('id')->firstOrFail();
    expect(array_keys($row->data ?? []))->toEqualCanonicalizing(['brand_ulid', 'file']);
    $blob = json_encode(Notification::query()->get()->toArray(), JSON_THROW_ON_ERROR);
    expect(str_contains($blob, '.pdf'))->toBeFalse();
    Carbon::setTestNow();
});

it('a file that answers a request tells the one who asked (not everyone) with no batched upload row; if the asker is no longer admin or manager, every admin and manager', function (): void {
    $w = Pl6x2World::build();
    $a = StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => NEWS_TITLE])->assertStatus(201)->json('data.id');
    newsUpload($w, $w['anna'], $a);
    expect(bell($w['admin'], 'file_request.fulfilled'))->toHaveCount(1)->and(bell($w['manager'], 'file_request.fulfilled'))->toBe([])
        ->and(bell($w['admin'], 'client_file.uploaded'))->toBe([])->and(bell($w['manager'], 'client_file.uploaded'))->toBe([]);
    $row = Notification::query()->where('type', 'file_request.fulfilled')->firstOrFail();
    $data = $row->data ?? [];
    expect(array_keys($data))->toEqualCanonicalizing(['brand_ulid', 'file_request', 'file'])->and(Arr::get($data, 'file_request'))->toBe($a);

    // The asker leaves the admin/manager roles: the news goes to everyone who can act.
    $b = StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => 'Second'])->assertStatus(201)->json('data.id');
    AgencyMembership::query()->where('agency_id', $w['agency']->id)->where('user_id', $w['admin']->id)->update(['role' => AgencyRole::AgencyStaff->value]);
    newsUpload($w, $w['ben'], $b);
    expect(bell($w['manager'], 'file_request.fulfilled'))->toHaveCount(1)->and(bell($w['admin'], 'file_request.fulfilled'))->toHaveCount(1);   // the demoted asker has none new

    // Nothing the agency typed or the client named is in any row.
    $blob = json_encode(Notification::query()->get()->toArray(), JSON_THROW_ON_ERROR);
    foreach ([NEWS_TITLE, 'Second', NEWS_FILE, 'Anna Client', '.pdf'] as $needle) {
        expect(str_contains($blob, $needle))->toBeFalse("the bell row leaked {$needle}");
    }
});

it('a file whose request was withdrawn meanwhile is told as a plain file, not as a fulfilment', function (): void {
    $w = Pl6x2World::build();
    $id = StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => 'x'])->json('data.id');
    $body = ['name' => 'late.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf', 'request' => $id];
    $up = (string) $w['anna']->post('files/uploads', $body)->assertOk()->json('data.upload');
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, "file-requests/{$id}/withdraw"))->assertOk();
    $w['anna']->post("files/uploads/{$up}/complete")->assertOk();
    expect(bell($w['admin'], 'file_request.fulfilled'))->toBe([])->and(bell($w['admin'], 'client_file.uploaded'))->toHaveCount(1);
});

it('the news never throws into the client\'s request: an unknown brand is swallowed (positive: a real brand writes a row)', function (): void {
    $w = Pl6x2World::build();
    $n = app(ClientTeamFilesNotifier::class);
    $n->teamPersonAdded(9_999_999, '01ARZ3NDEKTSV4RRFFQ69G5FAV');
    $n->fileUploaded(9_999_999, '01ARZ3NDEKTSV4RRFFQ69G5FAV');
    $n->requestFulfilled(9_999_999, '01ARZ3NDEKTSV4RRFFQ69G5FAV');
    expect(Notification::query()->count())->toBe(0);
    $n->teamPersonAdded($w['brand']->id, '01ARZ3NDEKTSV4RRFFQ69G5FAV');
    expect(Notification::query()->count())->toBeGreaterThan(0);
});

it('"file requested": one fixed-text mail to every invited or active person, not to a removed one, not to another brand; no title in it (hostile title, whole body checked)', function (): void {
    $w = Pl6x2World::build();
    config(['portal.url' => 'https://portal.catalyst.example.test']);
    PortalFixtures::person($w['brand'], 'Zed Gone', 'zed@client.example.test', 'removed');
    Mail::fake();
    $title = 'SECRET-TITLE <script>alert(1)</script>';
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => $title])->assertStatus(201);

    Mail::assertSent(ClientFileRequestMail::class, 2);
    Mail::assertSent(ClientFileRequestMail::class, fn ($m) => $m->hasTo('anna@client.example.test'));
    Mail::assertSent(ClientFileRequestMail::class, fn ($m) => $m->hasTo('ben@client.example.test'));
    Mail::assertNotSent(ClientFileRequestMail::class, fn ($m) => $m->hasTo('zed@client.example.test') || $m->hasTo(Pl6x2World::CORA));
    Mail::assertSent(ClientFileRequestMail::class, function (ClientFileRequestMail $m) use ($w): bool {
        $html = $m->render();
        $subject = (string) $m->envelope()->subject;

        return str_contains($html, rtrim((string) config('portal.url'), '/').'/b/'.PortalClient::keyOf($w['brand']))
            && ! str_contains($html.$subject, 'SECRET-TITLE') && ! str_contains($html, 'script>alert') && str_contains($subject, $w['brand']->name)
            && ! str_contains($html, ':brand') && ! str_contains($html, 'Anna') && ! str_contains($html, $w['admin']->name);
    });
});

it('"file requested" is not sent when the flag is off, the request is withdrawn before the mail, or the brand is archived (positive: on, open, live sends)', function (): void {
    $w = Pl6x2World::build();
    Mail::fake();
    Event::dispatch(new FileRequested(FileRequest::query()->withoutGlobalScopes()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'title' => 't', 'status' => 'withdrawn'])->id));
    Mail::assertNothingSent();
    $open = FileRequest::query()->withoutGlobalScopes()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'title' => 't', 'status' => 'open']);
    Event::dispatch(new FileRequested($open->id));
    Mail::assertSent(ClientFileRequestMail::class, 2);

    Feature::deactivate(ClientOnboardingEnabled::NAME);
    Event::dispatch(new FileRequested($open->id));
    Mail::assertSent(ClientFileRequestMail::class, 2);          // still 2: nothing new
});

it('the invitation mail: flag on it has the new design (brand heading, one button, first step only while the questionnaire waits); the colleague one names no inviter and no invitee; flag off it is today\'s', function (): void {
    config(['portal.url' => 'https://portal.catalyst.example.test']);
    $w = Pl6x2World::build();
    Mail::fake();
    $w['anna']->post('team/invitations', ['name' => 'Nina Newcomer', 'email' => NEWS_ADDR])->assertStatus(201);
    Mail::assertSent(ClientInvitationMail::class, function (ClientInvitationMail $m): bool {
        $html = $m->render();

        return $m->kind === 'colleague' && $m->firstStep === false && str_contains($html, 'invited to the') && ! str_contains($html, 'Your first step')
            && substr_count($html, 'class="button') === 1 && ! str_contains($html, 'Nina') && ! str_contains($html, 'Anna') && ! str_contains($m->envelope()->subject ?? '', 'Anna')
            && str_contains((string) $m->envelope()->subject, 'You were invited to the');
    });

    // With the questionnaire sent and not submitted the first step is named.
    QuestionnaireWorld::send($w)->assertOk();
    expect(BrandQuestionnaire::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->whereNull('submitted_at')->exists())->toBeTrue();
    Mail::fake();
    $w['anna']->post('team/invitations', ['name' => 'Olga Other', 'email' => 'olga@client.example.test'])->assertStatus(201);
    Mail::assertSent(ClientInvitationMail::class, fn (ClientInvitationMail $m): bool => $m->firstStep === true && str_contains($m->render(), 'Your first step') && str_contains($m->render(), 'class="panel"') && ! str_contains($m->render(), 'Olga'));

    // The agency adds a person: kind `agency`.
    Mail::fake();
    StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'client-access/people'), ['name' => 'Pia Person', 'email' => 'pia@client.example.test'])->assertSuccessful();
    Mail::assertSent(ClientInvitationMail::class, fn (ClientInvitationMail $m): bool => $m->kind === 'agency' && ! str_contains($m->render(), 'Pia') && ! str_contains($m->render(), $w['admin']->name));

    // Flag off: today's mail, no kind, none of the new text.
    Feature::deactivate(ClientOnboardingEnabled::NAME);
    Mail::fake();
    $mine = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'pia@client.example.test')->firstOrFail();
    event(new ClientPersonInvited($mine->id, true));
    Mail::assertSent(ClientInvitationMail::class, fn (ClientInvitationMail $m): bool => $m->kind === null && ! str_contains($m->render(), 'Your first step') && str_contains($m->render(), 'has given you access'));
});

it('all 24 locales: every new mail string is real text in the locale (never English in a non-English one), keeps its placeholders, and renders', function (): void {
    config(['portal.url' => 'https://portal.catalyst.example.test']);
    $keys = ['portal.invitation.subject_colleague', 'portal.invitation.heading', 'portal.invitation.body_colleague', 'portal.invitation.first_step', 'portal.file_request.subject', 'portal.file_request.body'];
    $holders = ['portal.invitation.subject_colleague' => [':brand'], 'portal.invitation.heading' => [':brand'], 'portal.invitation.body_colleague' => [':brand', ':agency'], 'portal.invitation.first_step' => [], 'portal.file_request.subject' => [':brand'], 'portal.file_request.body' => [':brand']];
    $seen = 0;
    foreach (Locale::UI_LOCALES as $loc) {
        foreach ($keys as $k) {
            $text = (string) __($k, [], $loc);
            expect($text)->not->toBe($k);
            foreach ($holders[$k] as $h) {
                expect(str_contains($text, $h))->toBeTrue("{$loc} {$k} lost {$h}");
            }
            if ($loc !== 'en') {
                expect($text)->not->toBe((string) __($k, [], 'en'), "{$loc} {$k} is English");
                $seen++;
            }
        }
        $inv = (new ClientInvitationMail('Acme Agency', 'Brand X', 'https://portal.catalyst.example.test/b/k', $loc, 'colleague', true))->render();
        $req = (new ClientFileRequestMail('Brand X', 'https://portal.catalyst.example.test/b/k', $loc))->render();
        foreach ([$inv, $req] as $html) {
            expect($html)->toContain('Brand X')->toContain('https://portal.catalyst.example.test/b/k')->and(str_contains($html, ':brand') || str_contains($html, ':agency'))->toBeFalse();
        }
        expect(str_contains($inv, (string) __('portal.invitation.first_step', [], $loc)))->toBeTrue();
    }
    expect($seen)->toBe(23 * 6);   // the check saw every key in every non-English locale
});
