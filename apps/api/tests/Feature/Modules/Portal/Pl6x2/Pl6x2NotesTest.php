<?php

declare(strict_types=1);

use App\Modules\Brands\Models\BrandFile;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\ClientFileUpload;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\ClientPeopleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Laravel\Pennant\Feature;
use Tests\Support\Pl6x2World;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.2 walk ruling A3 (2026-12-07): an optional note for the agency with an upload (500 characters, trimmed, plain text), stored with the file,
 * shown to the brand's own people on Files and to the agency in Client files beside the uploader, kept when the uploader is erased, and NEVER in a
 * mail, a bell text, an audit row or a log. Every "cannot" has a positive control next to it.
 */

const NOTE = 'Please use the blue logo, not the red one.';
const NOTE_CANARY = 'NOTE-CANARY-7Q2X-do-not-leak';

it('a note is stored trimmed with the file and shown to the brand\'s own people (the sender and a colleague)', function (): void {
    $w = Pl6x2World::build();
    $done = Pl6x2World::upload($w, $w['anna'], name: 'logo.pdf', note: "  \n".NOTE."  \n")->assertOk();
    expect($done->json('data.file.note'))->toBe(NOTE)
        ->and(DB::table('brand_client_files')->value('note'))->toBe(NOTE);
    foreach (['anna', 'ben'] as $who) {
        $list = $w[$who]->get('files')->assertOk()->json('data.files');
        expect($list)->toHaveCount(1)->and($list[0]['note'])->toBe(NOTE);
    }
});

it('no note, an empty note and a note of only spaces are all stored as no note', function (): void {
    $w = Pl6x2World::build();
    Pl6x2World::upload($w, $w['anna'], name: 'a.pdf')->assertOk();
    Pl6x2World::upload($w, $w['anna'], name: 'b.pdf', note: '')->assertOk();
    Pl6x2World::upload($w, $w['anna'], name: 'c.pdf', note: "   \t \n ")->assertOk();
    expect(DB::table('brand_client_files')->whereNotNull('note')->count())->toBe(0)->and(DB::table('brand_client_files')->count())->toBe(3);
});

it('the agency sees the note in Client files beside the uploader; a file without a note carries no key', function (): void {
    $w = Pl6x2World::build();
    Pl6x2World::upload($w, $w['anna'], name: 'with.pdf', note: NOTE)->assertOk();
    Pl6x2World::upload($w, $w['anna'], name: 'without.pdf')->assertOk();
    $rows = Pl6x2World::rows(StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'files'))->assertOk(), 'data');
    $by = [];
    foreach ($rows as $r) {
        $by[$r['attributes']['original_filename']] = $r;
    }
    expect($by['with.pdf']['attributes']['client_note'])->toBe(NOTE)
        ->and($by['with.pdf']['relationships']['uploaded_by']['data']['attributes']['name'])->toBe('Anna Client')
        ->and($by['without.pdf']['attributes'])->not->toHaveKey('client_note');
    // one file, one read: the same note on the single-file route
    StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'files/'.$by['with.pdf']['id']))->assertOk()->assertJsonPath('data.attributes.client_note', NOTE);
});

it('flag off: the agency list carries no note key, even for a row that has one (the page is as it was)', function (): void {
    $w = Pl6x2World::build();
    Pl6x2World::upload($w, $w['anna'], note: NOTE)->assertOk();
    Feature::deactivate(ClientOnboardingEnabled::NAME);
    $res = StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'files'))->assertOk();
    expect(str_contains((string) $res->getContent(), 'client_note'))->toBeFalse()->and(str_contains((string) $res->getContent(), 'blue logo'))->toBeFalse();
    Feature::activate(ClientOnboardingEnabled::NAME);
    expect(str_contains((string) StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'files'))->getContent(), 'blue logo'))->toBeTrue();   // positive control
});

it('another brand and another agency never see the note, on the portal or in Client files', function (): void {
    $w = Pl6x2World::build();
    Pl6x2World::upload($w, $w['anna'], note: NOTE_CANARY)->assertOk();
    foreach (['cora', 'dev'] as $stranger) {
        $res = $w[$stranger]->get('files')->assertOk();
        expect($res->json('data.files'))->toBe([])->and(str_contains((string) $res->getContent(), NOTE_CANARY))->toBeFalse();
    }
    // the other agency's admin cannot read this brand's Client files at all
    $other = StrategyFixtures::call($w['otherAdmin'], 'GET', QuestionnaireWorld::url($w, 'files'));
    expect($other->status())->toBeIn([403, 404])->and(str_contains((string) $other->getContent(), NOTE_CANARY))->toBeFalse();
    // positive control: this brand's own colleague and this agency's admin do see it
    expect(str_contains((string) $w['ben']->get('files')->getContent(), NOTE_CANARY))->toBeTrue()
        ->and(str_contains((string) StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'files'))->getContent(), NOTE_CANARY))->toBeTrue();
});

it('500 characters are taken (counted as characters, not bytes); 501 are refused and the upload can still be finished', function (): void {
    $w = Pl6x2World::build();
    Pl6x2World::upload($w, $w['anna'], name: 'ok.pdf', note: str_repeat('é', 500))->assertOk();
    expect(mb_strlen((string) DB::table('brand_client_files')->value('note')))->toBe(500);

    $start = $w['anna']->post('files/uploads', ['name' => 'long.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $start)->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);
    $w['anna']->post("files/uploads/{$start}/complete", ['client_note' => str_repeat('a', 501)])->assertStatus(422);
    expect(DB::table('brand_client_files')->count())->toBe(1)->and(BrandFile::query()->withoutGlobalScopes()->count())->toBe(1);
    $w['anna']->post("files/uploads/{$start}/complete", ['client_note' => str_repeat('a', 500)])->assertOk();     // positive control: 500 passes
    expect(DB::table('brand_client_files')->count())->toBe(2);
    // not text at all
    $w['anna']->post('files/uploads', ['name' => 'x.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'])->assertOk();
});

it('a note that is not text is refused', function (): void {
    $w = Pl6x2World::build();
    Pl6x2World::upload($w, $w['anna'], name: 'arr.pdf', note: ['a' => 'b'])->assertStatus(422);
    expect(DB::table('brand_client_files')->count())->toBe(0);
});

it('plain text only: markup is kept as characters (never run), control characters are removed, a line break stays', function (): void {
    $w = Pl6x2World::build();
    $done = Pl6x2World::upload($w, $w['anna'], note: "<b>bold</b> <script>x</script>\x00\x07 line one\r\nline two")->assertOk();
    expect($done->json('data.file.note'))->toBe("<b>bold</b> <script>x</script>  line one\nline two");
});

it('the note is NEVER in an audit row, a bell notification, a mail or a log (a planted note must be found nowhere)', function (): void {
    $fake = Mail::fake();
    $sent = static fn (): array => (function () {
        /** @var MailFake $this */
        return $this->mailables;
    })->call($fake);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.json_encode($e->context);
    });
    $w = Pl6x2World::build();
    $request = StrategyFixtures::call($w['admin'], 'POST', QuestionnaireWorld::url($w, 'file-requests'), ['title' => 'Logo files'])->assertStatus(201)->json('data.id');
    $mailsBefore = count($sent());   // the sign-in codes and the "file requested" mail are legitimate; the uploads must add none
    Pl6x2World::upload($w, $w['anna'], name: 'for-request.pdf', request: $request, note: NOTE_CANARY)->assertOk();
    Pl6x2World::upload($w, $w['anna'], name: 'other.pdf', note: NOTE_CANARY)->assertOk();

    expect(DB::table('brand_client_files')->where('note', NOTE_CANARY)->count())->toBe(2);   // positive control: it IS stored, so the absence below means something
    expect(DB::table('audit_logs')->count())->toBeGreaterThan(0)->and(DB::table('notifications')->count())->toBeGreaterThan(0);
    foreach (['audit_logs', 'notifications', 'file_requests', 'client_file_uploads', 'brand_files', 'client_people', 'brand_client_activity_marks'] as $table) {
        expect(str_contains(json_encode(DB::table($table)->get(), JSON_THROW_ON_ERROR), NOTE_CANARY))->toBeFalse("{$table} holds the note");
    }
    expect(str_contains(implode("\n", $logged), NOTE_CANARY))->toBeFalse();
    expect(count($sent()))->toBe($mailsBefore)->and($mailsBefore)->toBeGreaterThan(0);
    foreach ($sent() as $mail) {
        expect(str_contains($mail->render(), NOTE_CANARY))->toBeFalse();
    }
});

it('erasure: deleting the uploader keeps the note with the file, like the file name', function (): void {
    $w = Pl6x2World::build();
    Pl6x2World::upload($w, $w['anna'], name: 'Kept.pdf', note: NOTE)->assertOk();
    $anna = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'anna@client.example.test')->firstOrFail();
    app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $anna);
    StrategyFixtures::call($w['admin'], 'DELETE', QuestionnaireWorld::url($w, 'client-access/people/'.$anna->ulid))->assertStatus(204);

    $list = $w['ben']->get('files')->assertOk()->json('data.files');
    expect($list)->toHaveCount(1)->and($list[0]['name'])->toBe('Kept.pdf')->and($list[0]['note'])->toBe(NOTE)->and($list[0]['former_contact'])->toBeTrue();
});
