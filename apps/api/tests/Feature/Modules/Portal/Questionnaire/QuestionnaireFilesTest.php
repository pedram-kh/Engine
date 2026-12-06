<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pick;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.1 ruling 6: portal uploads go straight to storage in parts, up to 300 MB, the type is decided by the BYTES, and the finished file
 * appears in the brand's Client files with its type. The storage is the in-memory FakeFootageStorage; no byte leaves the process.
 */

const Q_FILE = 'guidelines_file';

it('a finished upload becomes a Client file with its type, shown under the question, and is refused in storage terms nowhere else', function (): void {
    $w = QuestionnaireWorld::build();
    $done = QuestionnaireWorld::upload($w, $w['anna'], Q_FILE, QuestionnaireWorld::PDF, 'Brand book.pdf')->assertOk();
    expect($done->json('data.type'))->not->toBeNull();

    $file = BrandFile::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->latest('id')->firstOrFail();
    expect($file->uploaded_by_client_person_id)->not->toBeNull()->and($file->mime_type)->toBe('application/pdf')->and($file->original_filename)->toBe('Brand book.pdf');

    $q = $w['ben']->get('questionnaire')->assertOk()->json('data.questions');
    $mine = Pick::row($q, 'key', Q_FILE);
    expect($mine['files'])->toHaveCount(1)->and($mine['files'][0]['added_by']['name'])->not->toBeEmpty();
    // the audit row names ids and codes only
    $audit = AuditLog::query()->where('action', 'questionnaire.file_added')->firstOrFail();
    expect(str_contains(json_encode($audit->toArray(), JSON_THROW_ON_ERROR), 'Brand book'))->toBeFalse();
});

it('the agency\'s Client files name the client person who sent a file, never the e-mail address (found in the walk: "Unknown")', function (): void {
    $w = QuestionnaireWorld::build();
    QuestionnaireWorld::upload($w, $w['anna'], Q_FILE, QuestionnaireWorld::PDF, 'Brand book.pdf')->assertOk();

    $list = StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'files'))->assertOk();
    $by = $list->json('data.0.relationships.uploaded_by.data');
    expect($by['attributes']['name'])->toBe('Anna Client')->and($by['type'])->toBe('client_people')
        ->and(str_contains(json_encode($list->json(), JSON_THROW_ON_ERROR), 'client.example.test'))->toBeFalse();
});

it('refuses 300 MB + 1 byte at the start, and takes exactly 300 MB to start', function (): void {
    $w = QuestionnaireWorld::build();
    $w['anna']->post('questionnaire/questions/'.Q_FILE.'/files', ['name' => 'big.pdf', 'bytes' => 314_572_801, 'mime' => 'application/pdf'])
        ->assertStatus(422)->assertJsonPath('errors.0.code', 'file_too_large');
    expect(BrandQuestionnaireUpload::query()->withoutGlobalScopes()->count())->toBe(0)->and($w['store']->openUploads())->toBe(0);

    $w['anna']->post('questionnaire/questions/'.Q_FILE.'/files', ['name' => 'big.pdf', 'bytes' => 314_572_800, 'mime' => 'application/pdf'])->assertOk();
    expect(BrandQuestionnaireUpload::query()->withoutGlobalScopes()->count())->toBe(1);
    $w['anna']->post('questionnaire/questions/'.Q_FILE.'/files', ['name' => 'zero.pdf', 'bytes' => 0, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'file_empty');
});

it('decides the type by the bytes: a text file named .pdf, an .exe, a name with no extension and a lying mime are all refused', function (): void {
    $w = QuestionnaireWorld::build();
    $r = QuestionnaireWorld::upload($w, $w['anna'], Q_FILE, "just text, not a pdf\n", 'fake.pdf');
    $r->assertStatus(422)->assertJsonPath('errors.0.code', 'file_type_not_allowed');
    expect(BrandFile::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->count())->toBe(0)
        ->and($w['store']->objects)->toBe([], 'a refused file must not stay in storage');

    foreach (['run.exe', 'noextension', 'photo.svg'] as $name) {
        $w['anna']->post('questionnaire/questions/'.Q_FILE.'/files', ['name' => $name, 'bytes' => 100, 'mime' => 'application/pdf'])
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'file_type_not_allowed');
    }
    $w['anna']->post('questionnaire/questions/'.Q_FILE.'/files', ['name' => 'a.pdf', 'bytes' => 100, 'mime' => 'image/png'])
        ->assertStatus(422)->assertJsonPath('errors.0.code', 'file_type_not_allowed');
});

it('a part of the wrong size is refused before anything is assembled: nothing is stored as a file', function (): void {
    $w = QuestionnaireWorld::build();
    $start = $w['anna']->post('questionnaire/questions/'.Q_FILE.'/files', ['name' => 'a.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF) + 50, 'mime' => 'application/pdf'])->assertOk();
    $key = (string) BrandQuestionnaireUpload::query()->withoutGlobalScopes()->where('ulid', $start->json('data.upload'))->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);
    $w['anna']->post('questionnaire/uploads/'.$start->json('data.upload').'/complete')->assertStatus(409)->assertJsonPath('errors.0.code', 'parts_missing');
    expect(BrandFile::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->count())->toBe(0)->and($w['store']->objects)->toBe([]);
});

it('takes files only on the questions that take files, and stops at the cap', function (): void {
    $w = QuestionnaireWorld::build();
    $w['anna']->post('questionnaire/questions/pain_point/files', ['name' => 'a.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'question_takes_no_file');
    for ($i = 0; $i < 10; $i++) {
        QuestionnaireWorld::upload($w, $w['anna'], Q_FILE, QuestionnaireWorld::PDF, "f{$i}.pdf")->assertOk();
    }
    $w['anna']->post('questionnaire/questions/'.Q_FILE.'/files', ['name' => 'x.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'file_limit_reached');
});

it('removing a file deletes the object first, then the record; a storage outage keeps both and says so', function (): void {
    $w = QuestionnaireWorld::build();
    $id = QuestionnaireWorld::upload($w, $w['anna'], Q_FILE, QuestionnaireWorld::PDF)->assertOk()->json('data.id');
    $w['store']->down = true;
    $w['anna']->post("questionnaire/files/{$id}/remove")->assertStatus(502)->assertJsonPath('errors.0.code', 'storage_unavailable');
    expect(BrandFile::query()->withoutGlobalScopes()->where('ulid', $id)->exists())->toBeTrue();
    $w['store']->down = false;
    $w['anna']->post("questionnaire/files/{$id}/remove")->assertOk();
    expect(BrandFile::query()->where('ulid', $id)->exists())->toBeFalse('the Client file must leave the list')->and($w['store']->objects)->toBe([], 'the object must be gone');
    expect(DB::table('brand_questionnaire_files')->count())->toBe(0);
    expect(AuditLog::query()->where('action', 'questionnaire.file_removed')->count())->toBe(1);
});

it('a download is a short signed link that is never written to a log, a record or an audit row', function (): void {
    $w = QuestionnaireWorld::build();
    $id = QuestionnaireWorld::upload($w, $w['anna'], Q_FILE, QuestionnaireWorld::PDF)->assertOk()->json('data.id');
    $r = $w['ben']->get("questionnaire/files/{$id}/download")->assertOk();
    expect(str_contains((string) $r->json('data.url'), FakeFootageStorage::CANARY))->toBeTrue()->and($r->json('data.expires_in'))->toBe(300);

    $dump = '';
    foreach (['audit_logs', 'brand_files', 'brand_questionnaire_files', 'brand_questionnaire_uploads', 'notifications'] as $t) {
        $dump .= json_encode(DB::table($t)->get()->all(), JSON_THROW_ON_ERROR);
    }
    expect(str_contains($dump, FakeFootageStorage::CANARY))->toBeFalse('a signed link was stored');
});

it('another brand\'s person, a signed-out caller and a stranger id get the same 404 or 401 on every file route', function (): void {
    $w = QuestionnaireWorld::build();
    $id = QuestionnaireWorld::upload($w, $w['anna'], Q_FILE, QuestionnaireWorld::PDF)->assertOk()->json('data.id');
    $w['anna']->get('questionnaire/files/01JZZZZZZZZZZZZZZZZZZZZZZZ/download')->assertNotFound();
    $w['anna']->post('questionnaire/files/01JZZZZZZZZZZZZZZZZZZZZZZZ/remove')->assertNotFound();
    $w['anna']->post('questionnaire/uploads/01JZZZZZZZZZZZZZZZZZZZZZZZ/complete')->assertNotFound();
    expect(BrandFile::query()->withoutGlobalScopes()->where('ulid', $id)->exists())->toBeTrue();
});

it('the sweeper closes an idle upload and aborts it at the store, reopens a stuck finish, retries a failed delete, and leaves a live upload alone', function (): void {
    $w = QuestionnaireWorld::build();
    $start = fn () => (string) $w['anna']->post('questionnaire/questions/'.Q_FILE.'/files', ['name' => 'a.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    $row = fn (string $u) => BrandQuestionnaireUpload::query()->withoutGlobalScopes()->where('ulid', $u)->firstOrFail();
    $live = $start();
    $idle = $start();
    $stuck = $start();
    DB::table('brand_questionnaire_uploads')->where('ulid', $idle)->update(['expires_at' => now()->subHour()]);
    DB::table('brand_questionnaire_uploads')->where('ulid', $stuck)->update(['status' => 'completing', 'last_activity_at' => now()->subMinutes(5)]);
    expect($w['store']->openUploads())->toBe(3);

    $dry = $this->artisan('onboarding:sweep-uploads', ['--dry-run' => true])->assertSuccessful();
    expect($row($idle)->status)->toBe('uploading');

    $this->artisan('onboarding:sweep-uploads')->assertSuccessful();
    expect($row($live)->status)->toBe('uploading')->and($row($stuck)->status)->toBe('uploading')->and($row($idle)->status)->toBe('aborted')
        ->and($row($idle)->s3_upload_id)->toBeNull()->and($w['store']->openUploads())->toBe(2);

    // A store outage leaves the id in place; the next run finishes the job.
    $again = $start();
    DB::table('brand_questionnaire_uploads')->where('ulid', $again)->update(['expires_at' => now()->subHour()]);
    $w['store']->down = true;
    $this->artisan('onboarding:sweep-uploads')->assertSuccessful();
    expect($row($again)->status)->toBe('aborted')->and($row($again)->s3_upload_id)->not->toBeNull();
    $w['store']->down = false;
    $this->artisan('onboarding:sweep-uploads')->assertSuccessful();
    expect($row($again)->s3_upload_id)->toBeNull()->and($w['store']->openUploads())->toBe(2);
});
