<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\BrandClientFile;
use App\Modules\Portal\Models\ClientFileUpload;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Services\ClientFiles;
use App\Modules\Portal\Services\ClientPeopleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl6x2World;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.2 Files (rulings 1, 3, 13 of 2026-12-06): the Files page shows only files the brand's own client people sent; resumable upload straight to
 * the store (300 MB, the questionnaire's types and byte checks); download by a short link; remove by the uploader; the caps; the sweep. The store is
 * the in-memory FakeFootageStorage: no byte leaves the process. Every "cannot" has a positive control next to it.
 */

it('flag off: every Files route is the one fixed 404, nothing is written; flag on, the same calls work', function (): void {
    $w = Pl6x2World::build(flag: false);
    $fixed = $w['anna']->get('files')->assertStatus(404)->getContent();
    expect($w['anna']->post('files/uploads', ['name' => 'a.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertStatus(404)->getContent())->toBe($fixed)
        ->and($w['anna']->get('files/01ARZ3NDEKTSV4RRFFQ69G5FAV/download')->assertStatus(404)->getContent())->toBe($fixed)
        ->and($w['anna']->post('files/01ARZ3NDEKTSV4RRFFQ69G5FAV/remove')->assertStatus(404)->getContent())->toBe($fixed)
        ->and(ClientFileUpload::query()->withoutGlobalScopes()->count())->toBe(0)->and($w['store']->openUploads())->toBe(0);

    Feature::activate(ClientOnboardingEnabled::NAME);
    Pl6x2World::upload($w, $w['anna'])->assertOk();
});

it('a signed-out caller gets 401', function (): void {
    $w = Pl6x2World::build();
    $nobody = new PortalClient(PortalFixtures::current());
    $nobody->get('files')->assertStatus(401);
    $nobody->post('files/uploads', ['name' => 'a.pdf', 'bytes' => 1])->assertStatus(401);
    $w['anna']->get('files')->assertOk();
});

it('a finished upload becomes a Client file marked as sent by its people, listed with the sender\'s name, and the audit row has ids only', function (): void {
    $w = Pl6x2World::build();
    $done = Pl6x2World::upload($w, $w['anna'], name: 'Brand book.pdf')->assertOk();
    expect($done->json('data.file.name'))->toBe('Brand book.pdf')->and($done->json('data.file.uploaded_by'))->toBe('Anna Client')->and($done->json('data.file.can_remove'))->toBeTrue();

    $file = BrandFile::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->latest('id')->firstOrFail();
    $anna = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'anna@client.example.test')->firstOrFail();
    expect($file->uploaded_by_client_person_id)->toBe($anna->id)->and($file->mime_type)->toBe('application/pdf')->and($file->uploaded_by_user_id)->toBeNull()
        ->and(BrandClientFile::query()->withoutGlobalScopes()->where('brand_file_id', $file->id)->value('uploaded_by_client_person_id'))->toBe($anna->id)
        ->and($w['store']->objects)->toHaveCount(1);

    // the other person of the brand sees it, with who sent it
    $list = $w['ben']->get('files')->assertOk()->json('data.files');
    expect($list)->toHaveCount(1)->and($list[0]['uploaded_by'])->toBe('Anna Client')->and($list[0]['you'])->toBeFalse()->and($list[0]['can_remove'])->toBeFalse()->and($list[0]['former_contact'])->toBeFalse();
    expect(array_keys($list[0]))->toEqualCanonicalizing(['id', 'name', 'size_bytes', 'type', 'uploaded_by', 'former_contact', 'you', 'can_remove', 'note', 'added_at']);

    // the agency sees it in Client files with the sender's name, never the address
    $agency = StrategyFixtures::call($w['admin'], 'GET', QuestionnaireWorld::url($w, 'files'))->assertOk();
    expect($agency->json('data.0.relationships.uploaded_by.data.attributes.name'))->toBe('Anna Client')->and($agency->getContent())->not->toContain('client.example.test');

    $audit = AuditLog::query()->where('action', 'client_file.uploaded')->firstOrFail();
    $blob = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);
    expect($blob)->toContain($file->ulid)->and(str_contains($blob, 'Brand book'))->toBeFalse()->and(str_contains($blob, FakeFootageStorage::CANARY))->toBeFalse();
});

it('shows ONLY files the brand\'s people sent: an agency-uploaded file is never listed and its download is the fixed 404; a questionnaire file is listed', function (): void {
    $w = Pl6x2World::build();
    QuestionnaireWorld::send($w)->assertOk();
    Pl6x2World::upload($w, $w['anna'], name: 'Mine.pdf')->assertOk();
    QuestionnaireWorld::upload($w, $w['ben'], 'guidelines_file', QuestionnaireWorld::PDF, 'Guidelines.pdf')->assertOk();
    $agencyFile = BrandFile::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'original_filename' => 'AGENCY-ONLY-SECRET.pdf', 'uploaded_by_user_id' => $w['admin']->id]);

    $list = $w['ben']->get('files')->assertOk();
    $names = array_column($list->json('data.files'), 'name');
    expect($names)->toContain('Mine.pdf')->toContain('Guidelines.pdf')
        ->and(in_array('AGENCY-ONLY-SECRET.pdf', $names, true))->toBeFalse()
        ->and($list->getContent())->not->toContain('AGENCY-ONLY-SECRET');
    $fixed = $w['ben']->get('files/'.$agencyFile->ulid.'/download')->assertStatus(404)->getContent();
    $mine = array_values(array_filter(Pl6x2World::rows($list, 'data.files'), fn ($f) => $f['name'] === 'Mine.pdf'))[0];
    $w['ben']->get('files/'.$mine['id'].'/download')->assertOk();       // positive control
    expect($w['ben']->get('files/01ARZ3NDEKTSV4RRFFQ69G5FAV/download')->assertStatus(404)->getContent())->toBe($fixed);
});

it('another brand\'s person sees none of it and cannot download, remove or resume (the fixed 404); the right person can', function (): void {
    $w = Pl6x2World::build();
    $done = Pl6x2World::upload($w, $w['anna'])->assertOk();
    $id = $done->json('data.file.id');
    expect($w['cora']->get('files')->assertOk()->json('data.files'))->toBe([]);
    $fixed = $w['cora']->get("files/{$id}/download")->assertStatus(404)->getContent();
    expect($w['dev']->get("files/{$id}/download")->assertStatus(404)->getContent())->toBe($fixed);
    $w['cora']->post("files/{$id}/remove")->assertStatus(404);
    $w['ben']->get("files/{$id}/download")->assertOk();

    $start = $w['anna']->post('files/uploads', ['name' => 'two.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    $w['cora']->post("files/uploads/{$start}/parts", ['parts' => [1]])->assertStatus(404);
    $w['ben']->post("files/uploads/{$start}/parts", ['parts' => [1]])->assertStatus(404);     // a colleague cannot drive someone else's upload
    $w['cora']->get("files/uploads/{$start}")->assertStatus(404);
    $w['anna']->post("files/uploads/{$start}/parts", ['parts' => [1]])->assertOk();
});

it('the download is a short link: returned, forced to download, never logged, audited or stored', function (): void {
    $w = Pl6x2World::build();
    $id = Pl6x2World::upload($w, $w['anna'])->assertOk()->json('data.file.id');
    $res = $w['ben']->get("files/{$id}/download")->assertOk();
    expect($res->json('data.url'))->toContain(FakeFootageStorage::CANARY)->toContain('expires=5')->and($res->json('data.url'))->toContain('cd=');
    foreach (['audit_logs', 'notifications', 'brand_files', 'client_file_uploads', 'brand_client_files'] as $t) {
        expect(str_contains(json_encode(DB::table($t)->get(), JSON_THROW_ON_ERROR), FakeFootageStorage::CANARY))->toBeFalse("{$t} holds a signed link");
    }
});

it('refuses 300 MB + 1 byte at the start and takes exactly 300 MB; refuses empty files, wrong types and lying names or types', function (): void {
    $w = Pl6x2World::build();
    $w['anna']->post('files/uploads', ['name' => 'big.pdf', 'bytes' => 314_572_801, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'file_too_large');
    expect(ClientFileUpload::query()->withoutGlobalScopes()->count())->toBe(0)->and($w['store']->openUploads())->toBe(0);
    $w['anna']->post('files/uploads', ['name' => 'big.pdf', 'bytes' => 314_572_800, 'mime' => 'application/pdf'])->assertOk();
    expect(ClientFileUpload::query()->withoutGlobalScopes()->count())->toBe(1);
    $w['anna']->post('files/uploads', ['name' => 'zero.pdf', 'bytes' => 0, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'file_empty');
    foreach (['run.exe', 'noextension', 'photo.svg'] as $name) {
        $w['anna']->post('files/uploads', ['name' => $name, 'bytes' => 100, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'file_type_not_allowed');
    }
    $w['anna']->post('files/uploads', ['name' => 'a.pdf', 'bytes' => 100, 'mime' => 'image/png'])->assertStatus(422)->assertJsonPath('errors.0.code', 'file_type_not_allowed');
});

it('decides the type by the BYTES: text named .pdf is refused and its object deleted; nothing is kept', function (): void {
    $w = Pl6x2World::build();
    $before = BrandFile::query()->withoutGlobalScopes()->count();
    Pl6x2World::upload($w, $w['anna'], "just text, not a pdf\n", 'fake.pdf')->assertStatus(422)->assertJsonPath('errors.0.code', 'file_type_not_allowed');
    expect(BrandFile::query()->withoutGlobalScopes()->count())->toBe($before)->and($w['store']->objects)->toBe([], 'a refused file must not stay in storage')
        ->and(DB::table('brand_client_files')->count())->toBe(0);
    Pl6x2World::upload($w, $w['anna'])->assertOk();    // positive control: a real PDF goes through
});

it('caps: files per brand, bytes per brand and open uploads per person; each a named configuration value; a refusal writes nothing', function (): void {
    expect(config('portal.files.max_per_brand'))->toBe(200)->and(config('portal.files.max_bytes_per_brand'))->toBe(20 * 1024 ** 3)->and(config('portal.files.max_open_uploads'))->toBe(3);

    $w = Pl6x2World::build();
    config(['portal.files.max_per_brand' => 2]);
    Pl6x2World::upload($w, $w['anna'], name: 'one.pdf')->assertOk();
    $w['ben']->post('files/uploads', ['name' => 'two.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertOk();    // an open upload counts
    $w['anna']->post('files/uploads', ['name' => 'three.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'file_limit_reached');
    expect(ClientFileUpload::query()->withoutGlobalScopes()->count())->toBe(2);
    $w['cora']->post('files/uploads', ['name' => 'c.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertOk();   // another brand is not held back

    config(['portal.files.max_per_brand' => 200, 'portal.files.max_bytes_per_brand' => 1000]);
    $w['anna']->post('files/uploads', ['name' => 'big.pdf', 'bytes' => 2000, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'file_limit_reached');
    config(['portal.files.max_bytes_per_brand' => 1_000_000]);
    $ok = $w['anna']->post('files/uploads', ['name' => 'fits.pdf', 'bytes' => 2000, 'mime' => 'application/pdf'])->assertOk()->json('data.upload');

    config(['portal.files.max_open_uploads' => 1]);
    $w['anna']->post('files/uploads', ['name' => 'more.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'too_many_open_uploads');
    $w['anna']->post("files/uploads/{$ok}/abort")->assertOk();
    $w['anna']->post('files/uploads', ['name' => 'more.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertOk();
});

it('the sender removes a file sent from the Files page: object and file go; a colleague, a questionnaire file and another brand cannot', function (): void {
    $w = Pl6x2World::build();
    QuestionnaireWorld::send($w)->assertOk();
    $mine = Pl6x2World::upload($w, $w['anna'], name: 'Mine.pdf')->assertOk()->json('data.file.id');
    $viaQuestionnaire = QuestionnaireWorld::upload($w, $w['anna'], 'guidelines_file', QuestionnaireWorld::PDF, 'Q.pdf')->assertOk()->json('data.id');

    $w['ben']->post("files/{$mine}/remove")->assertStatus(404);
    $w['cora']->post("files/{$mine}/remove")->assertStatus(404);
    $w['anna']->post("files/{$viaQuestionnaire}/remove")->assertStatus(404);        // the questionnaire has its own remove
    expect($w['anna']->get('files')->json('data.files'))->toHaveCount(2);
    $objects = count($w['store']->objects);

    $w['anna']->post("files/{$mine}/remove")->assertOk();
    expect(array_column($w['ben']->get('files')->json('data.files'), 'name'))->toBe(['Q.pdf'])->and(count($w['store']->objects))->toBe($objects - 1)
        ->and(BrandFile::withTrashed()->withoutGlobalScopes()->where('ulid', $mine)->firstOrFail()->trashed())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'client_file.removed')->count())->toBe(1);
});

it('the agency deleting a client file takes it off the client\'s list', function (): void {
    $w = Pl6x2World::build();
    $id = Pl6x2World::upload($w, $w['anna'])->assertOk()->json('data.file.id');
    expect($w['ben']->get('files')->json('data.files'))->toHaveCount(1);
    StrategyFixtures::call($w['admin'], 'DELETE', QuestionnaireWorld::url($w, 'files/'.$id))->assertStatus(204);
    expect($w['ben']->get('files')->json('data.files'))->toBe([]);
});

it('a person removed while the file is being finished keeps nothing: the object and the row are discarded', function (): void {
    $w = Pl6x2World::build();
    $anna = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'anna@client.example.test')->firstOrFail();
    $up = $w['anna']->post('files/uploads', ['name' => 'late.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);

    app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $anna);
    expect(fn () => app(ClientFiles::class)->complete($anna->refresh(), $up))->toThrow(QuestionnaireRefused::class);
    expect(BrandFile::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->count())->toBe(0)->and(DB::table('brand_client_files')->count())->toBe(0);
    // positive control: the same flow by a live person works
    Pl6x2World::upload($w, $w['ben'])->assertOk();
});

it('a person removed BETWEEN the assembled file and the new Client file keeps nothing (the second look under the lock)', function (): void {
    $w = Pl6x2World::build();
    $anna = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'anna@client.example.test')->firstOrFail();
    $up = $w['anna']->post('files/uploads', ['name' => 'between.pdf', 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);
    $removed = false;
    $w['store']->onSize = function () use (&$removed, $w, $anna): void {
        if (! $removed) {
            $removed = true;
            app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $anna);
        }
    };

    expect(fn () => app(ClientFiles::class)->complete($anna->refresh(), $up))->toThrow(QuestionnaireRefused::class);
    expect($removed)->toBeTrue()->and(BrandFile::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->count())->toBe(0)
        ->and(DB::table('brand_client_files')->count())->toBe(0)->and($w['store']->objects)->toBe([])->and(ClientFileUpload::query()->withoutGlobalScopes()->value('status'))->toBe('aborted');
});

it('erasure: deleting the uploader keeps the file and its name and reads "a former client contact"', function (): void {
    $w = Pl6x2World::build();
    Pl6x2World::upload($w, $w['anna'], name: 'Kept name.pdf')->assertOk();
    $anna = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', 'anna@client.example.test')->firstOrFail();
    app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $anna);
    StrategyFixtures::call($w['admin'], 'DELETE', QuestionnaireWorld::url($w, 'client-access/people/'.$anna->ulid))->assertStatus(204);

    $list = $w['ben']->get('files')->assertOk()->json('data.files');
    expect($list)->toHaveCount(1)->and($list[0]['name'])->toBe('Kept name.pdf')->and($list[0]['uploaded_by'])->toBeNull()->and($list[0]['former_contact'])->toBeTrue()->and($list[0]['can_remove'])->toBeFalse();
    expect(DB::table('brand_client_files')->count())->toBe(1)->and(DB::table('brand_client_files')->value('uploaded_by_client_person_id'))->toBeNull()
        ->and(BrandFile::query()->withoutGlobalScopes()->firstOrFail()->uploaded_by_client_person_id)->toBeNull();
    $w['ben']->get('files/'.$list[0]['id'].'/download')->assertOk();     // the file is still there to download
});

it('the sweep closes an idle Files-page upload and deletes its object; an upload that is still fresh is left alone', function (): void {
    $w = Pl6x2World::build();
    $idle = $w['anna']->post('files/uploads', ['name' => 'idle.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    $fresh = $w['ben']->post('files/uploads', ['name' => 'fresh.pdf', 'bytes' => 100, 'mime' => 'application/pdf'])->assertOk()->json('data.upload');
    DB::table('client_file_uploads')->where('ulid', $idle)->update(['expires_at' => now()->subHour()]);
    expect($w['store']->openUploads())->toBe(2);

    $this->artisan('onboarding:sweep-uploads', ['--dry-run' => true])->assertSuccessful();
    expect(DB::table('client_file_uploads')->where('ulid', $idle)->value('status'))->toBe('uploading');   // a dry run changes nothing
    $this->artisan('onboarding:sweep-uploads')->assertSuccessful();
    $this->artisan('onboarding:sweep-uploads')->assertSuccessful();
    expect(DB::table('client_file_uploads')->where('ulid', $idle)->value('status'))->toBe('aborted')->and(DB::table('client_file_uploads')->where('ulid', $idle)->value('s3_upload_id'))->toBeNull()
        ->and(DB::table('client_file_uploads')->where('ulid', $fresh)->value('status'))->toBe('uploading')->and($w['store']->openUploads())->toBe(1);
});

it('every Files refusal is a plain code: no name, no link in any message', function (): void {
    $w = Pl6x2World::build();
    $r = $w['anna']->post('files/uploads', ['name' => 'Secret client plan.exe', 'bytes' => 10, 'mime' => 'application/pdf'])->assertStatus(422);
    expect(str_contains($r->getContent(), 'Secret client plan'))->toBeFalse();
    expect(Arr::get($r->json(), 'errors.0.code'))->toBe('file_type_not_allowed');
});
