<?php

declare(strict_types=1);

use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\FileRequested;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\BrandClientFile;
use App\Modules\Portal\Models\ClientFileUpload;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Services\FileRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Pennant\Feature;
use Tests\Support\Pl6x2World;
use Tests\Support\PortalClient;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.2 file requests (rulings 3, 10, 11 of 2026-12-06): the agency (admin, manager) asks for a file with a short title; the client sees open
 * requests; an upload can answer one; the agency withdraws; a request never reopens. Every "cannot" has a positive control next to it.
 */

const REQ_TITLE = 'Q4 launch plan (draft)';

/** @param array<string, mixed> $w */
function reqUrl(array $w, string $suffix = ''): string
{
    return QuestionnaireWorld::url($w, 'file-requests'.($suffix === '' ? '' : '/'.$suffix));
}

/** @param array<string, mixed> $w */
function ask(array $w, string $title = REQ_TITLE, string $as = 'admin')
{
    return StrategyFixtures::call($w[$as], 'POST', reqUrl($w), ['title' => $title]);
}

/** Starts an upload against a request and puts the one part; returns [upload ulid]. @param array<string, mixed> $w */
function startFor(array $w, PortalClient $who, ?string $request, string $name = 'plan.pdf'): string
{
    $body = ['name' => $name, 'bytes' => strlen(QuestionnaireWorld::PDF), 'mime' => 'application/pdf'] + ($request === null ? [] : ['request' => $request]);
    $up = (string) $who->post('files/uploads', $body)->assertOk()->json('data.upload');
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);

    return $up;
}

it('flag off: every agency request route is 404 and writes nothing; flag on, the same call works', function (): void {
    $w = Pl6x2World::build(flag: false);
    StrategyFixtures::call($w['admin'], 'GET', reqUrl($w))->assertStatus(404);
    ask($w)->assertStatus(404);
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, '01ARZ3NDEKTSV4RRFFQ69G5FAV/withdraw'))->assertStatus(404);
    expect(DB::table('file_requests')->count())->toBe(0);

    Feature::activate(ClientOnboardingEnabled::NAME);
    ask($w)->assertStatus(201);
});

it('roles: any role reads; admin and manager ask and withdraw; staff cannot; another agency cannot (positive: the right role can)', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w, 'By admin')->assertStatus(201)->json('data.id');
    ask($w, 'By manager', 'manager')->assertStatus(201);
    ask($w, 'By staff', 'staff')->assertStatus(403);
    StrategyFixtures::call($w['staff'], 'POST', reqUrl($w, "{$id}/withdraw"))->assertStatus(403);
    expect(StrategyFixtures::call($w['staff'], 'GET', reqUrl($w))->assertOk()->json('data'))->toHaveCount(2);
    expect(FileRequest::query()->withoutGlobalScopes()->where('title', 'By staff')->exists())->toBeFalse();
    foreach (['GET' => reqUrl($w), 'POST' => reqUrl($w)] as $method => $url) {
        expect(StrategyFixtures::call($w['otherAdmin'], $method, $url, ['title' => 'Intruder'])->status())->toBeIn([403, 404]);
    }
    expect(FileRequest::query()->withoutGlobalScopes()->where('title', 'Intruder')->exists())->toBeFalse();
    StrategyFixtures::call($w['manager'], 'POST', reqUrl($w, "{$id}/withdraw"))->assertOk();
});

it('create: a short title, trimmed; empty or over 120 refused; no one at the brand; an archived brand', function (): void {
    $w = Pl6x2World::build();
    expect(ask($w, "  Logo files \n ")->assertStatus(201)->json('data.title'))->toBe('Logo files');
    ask($w, '   ')->assertStatus(422);
    ask($w, str_repeat('t', 121))->assertStatus(422)->assertJsonPath('errors.0.code', 'request_invalid');
    ask($w, str_repeat('t', 120))->assertStatus(201);

    $empty = Brand::factory()->create(['agency_id' => $w['agency']->id, 'name' => 'Nobody Brand']);
    StrategyFixtures::call($w['admin'], 'POST', "/api/v1/agencies/{$w['agency']->ulid}/brands/{$empty->ulid}/file-requests", ['title' => 'x'])->assertStatus(422)->assertJsonPath('errors.0.code', 'no_client_person');

    $w['brand']->delete();
    ask($w)->assertStatus(422)->assertJsonPath('errors.0.code', 'brand_archived');
});

it('the client sees the open requests of THEIR brand (ulid, title, date and nothing else); another brand sees none', function (): void {
    $w = Pl6x2World::build();
    ask($w, REQ_TITLE)->assertStatus(201);
    $done = ask($w, 'Fulfilled one')->json('data.id');
    $gone = ask($w, 'Withdrawn one')->json('data.id');
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$gone}/withdraw"))->assertOk();
    $up = startFor($w, $w['anna'], $done);
    $w['anna']->post("files/uploads/{$up}/complete")->assertOk();

    $mine = $w['ben']->get('files')->assertOk()->json('data.requests');
    expect(array_column($mine, 'title'))->toBe([REQ_TITLE])->and(array_keys($mine[0]))->toEqualCanonicalizing(['id', 'title', 'requested_at']);
    expect($w['cora']->get('files')->assertOk()->json('data.requests'))->toBe([]);
});

it('an upload answers a request: it is fulfilled once, linked to the file, gone from the client\'s list, and shown to the agency with the file and sender', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->assertStatus(201)->json('data.id');
    $up = startFor($w, $w['anna'], $id, 'Launch plan.pdf');
    $done = $w['anna']->post("files/uploads/{$up}/complete")->assertOk();
    expect($done->json('data.request_closed'))->toBeFalse()->and($done->json('data.fulfilled_request'))->toBe($id);

    $row = FileRequest::query()->withoutGlobalScopes()->where('ulid', $id)->firstOrFail();
    $link = BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $row->id)->firstOrFail();
    expect($row->status)->toBe('fulfilled')->and($row->fulfilled_at)->not->toBeNull()->and($w['ben']->get('files')->json('data.requests'))->toBe([]);

    $list = StrategyFixtures::call($w['staff'], 'GET', reqUrl($w))->assertOk()->json('data');
    expect($list[0]['status'])->toBe('fulfilled')->and($list[0]['files'])->toHaveCount(1)->and($list[0]['files'][0]['name'])->toBe('Launch plan.pdf')->and($list[0]['files'][0]['uploaded_by'])->toBe('Anna Client')->and($list[0]['files'][0]['deleted'])->toBeFalse();
    expect($link->brand_file_id)->not->toBeNull();
});

it('a request of another brand, an unknown one and a closed one cannot be answered (the fixed 404, and request_closed); the right one can', function (): void {
    $w = Pl6x2World::build();
    $mine = ask($w)->json('data.id');
    $closed = ask($w, 'Closed')->json('data.id');
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$closed}/withdraw"))->assertOk();
    $foreign = FileRequest::query()->withoutGlobalScopes()->create(['agency_id' => $w['otherBrand']->agency_id, 'brand_id' => $w['otherBrand']->id, 'title' => 'Other brand', 'status' => 'open']);

    $body = ['name' => 'a.pdf', 'bytes' => 100, 'mime' => 'application/pdf'];
    $fixed = $w['anna']->post('files/uploads', $body + ['request' => $foreign->ulid])->assertStatus(404)->getContent();
    expect($w['anna']->post('files/uploads', $body + ['request' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])->assertStatus(404)->getContent())->toBe($fixed);
    $w['anna']->post('files/uploads', $body + ['request' => $closed])->assertStatus(422)->assertJsonPath('errors.0.code', 'request_closed');
    expect(ClientFileUpload::query()->withoutGlobalScopes()->count())->toBe(0);
    $w['anna']->post('files/uploads', $body + ['request' => $mine])->assertOk();
});

it('withdraw: open to withdrawn once; a second withdraw and a fulfilled request are refused; the client no longer sees it', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->json('data.id');
    $r = StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$id}/withdraw"))->assertOk();
    expect($r->json('data.status'))->toBe('withdrawn')->and($w['ben']->get('files')->json('data.requests'))->toBe([]);
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$id}/withdraw"))->assertStatus(422)->assertJsonPath('errors.0.code', 'request_not_open');

    $done = ask($w, 'To fulfil')->json('data.id');
    $w['anna']->post('files/uploads/'.startFor($w, $w['anna'], $done).'/complete')->assertOk();
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$done}/withdraw"))->assertStatus(422)->assertJsonPath('errors.0.code', 'request_not_open');
    StrategyFixtures::call($w['otherAdmin'], 'POST', reqUrl($w, "{$done}/withdraw"))->assertStatus(404);   // another agency: the brand is not theirs
    expect(FileRequest::query()->withoutGlobalScopes()->where('ulid', $done)->value('status'))->toBe('fulfilled');
});

it('an upload started BEFORE a withdraw completes AFTER it: the file is kept, unlinked, the request stays withdrawn', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->json('data.id');
    $up = startFor($w, $w['anna'], $id);
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$id}/withdraw"))->assertOk();
    $done = $w['anna']->post("files/uploads/{$up}/complete")->assertOk();
    expect($done->json('data.request_closed'))->toBeTrue()->and($done->json('data.fulfilled_request'))->toBeNull();
    $row = FileRequest::query()->withoutGlobalScopes()->where('ulid', $id)->firstOrFail();
    expect($row->status)->toBe('withdrawn')->and($row->fulfilled_at)->toBeNull()
        ->and(BrandClientFile::query()->withoutGlobalScopes()->count())->toBe(1)->and(BrandClientFile::query()->withoutGlobalScopes()->value('file_request_id'))->toBeNull()
        ->and($w['ben']->get('files')->json('data.files'))->toHaveCount(1);
});

it('A4: two uploads for the same OPEN request: both files are kept and linked, the request is fulfilled exactly once, one fulfilment news row', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->json('data.id');
    $a = startFor($w, $w['anna'], $id, 'a.pdf');
    $b = startFor($w, $w['ben'], $id, 'b.pdf');
    $first = $w['anna']->post("files/uploads/{$a}/complete")->assertOk();
    $second = $w['ben']->post("files/uploads/{$b}/complete")->assertOk();
    $row = FileRequest::query()->withoutGlobalScopes()->where('ulid', $id)->firstOrFail();
    expect($first->json('data.request_closed'))->toBeFalse()->and($second->json('data.request_closed'))->toBeFalse()
        ->and($first->json('data.fulfilled_request'))->toBe($id)->and($second->json('data.fulfilled_request'))->toBe($id)
        ->and(BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $row->id)->count())->toBe(2)
        ->and(BrandClientFile::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and($row->status)->toBe('fulfilled')
        ->and(DB::table('audit_logs')->where('action', 'file_request.fulfilled')->count())->toBe(1)
        ->and(DB::table('notifications')->where('type', 'file_request.fulfilled')->count())->toBe(1);
    // the agency's request row lists BOTH files, with who sent each
    $files = StrategyFixtures::call($w['admin'], 'GET', reqUrl($w))->assertOk()->json('data.0.files');
    expect(array_column($files, 'name'))->toBe(['a.pdf', 'b.pdf'])->and(array_column($files, 'uploaded_by'))->toBe(['Anna Client', 'Ben Client']);
});

it('A4: a fulfilled request still takes more files for 14 days: linked, no second fulfilment, told through the batched upload news only', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->json('data.id');
    $w['anna']->post('files/uploads/'.startFor($w, $w['anna'], $id, 'one.pdf').'/complete')->assertOk();
    expect(DB::table('notifications')->where('type', 'file_request.fulfilled')->count())->toBe(1)->and(DB::table('notifications')->where('type', 'client_file.uploaded')->count())->toBe(0);

    // the Files page shows it in the Fulfilled group (and no longer among the open ones)
    $page = $w['ben']->get('files')->assertOk();
    expect($page->json('data.requests'))->toBe([])->and(array_column(Pl6x2World::rows($page, 'data.fulfilled'), 'id'))->toBe([$id])->and($page->json('data.fulfilled.0.fulfilled_at'))->not->toBeNull();

    $more = $w['ben']->post('files/uploads/'.startFor($w, $w['ben'], $id, 'two.pdf').'/complete')->assertOk();
    $row = FileRequest::query()->withoutGlobalScopes()->where('ulid', $id)->firstOrFail();
    expect($more->json('data.request_closed'))->toBeFalse()->and($more->json('data.fulfilled_request'))->toBe($id)
        ->and(BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $row->id)->count())->toBe(2)
        ->and($row->status)->toBe('fulfilled')
        ->and(DB::table('audit_logs')->where('action', 'file_request.fulfilled')->count())->toBe(1)
        ->and(DB::table('notifications')->where('type', 'file_request.fulfilled')->count())->toBe(1)       // not told again as a fulfilment
        ->and(DB::table('notifications')->where('type', 'client_file.uploaded')->count())->toBeGreaterThan(0);   // told as an upload
});

it('A4: after 14 days a fulfilled request takes no more files and leaves the Fulfilled group (request_closed); at 13 days it still does', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->json('data.id');
    $w['anna']->post('files/uploads/'.startFor($w, $w['anna'], $id).'/complete')->assertOk();
    DB::table('file_requests')->where('ulid', $id)->update(['fulfilled_at' => now()->subDays(13)]);
    expect(Pl6x2World::rows($w['ben']->get('files'), 'data.fulfilled'))->toHaveCount(1);
    $w['ben']->post('files/uploads', ['name' => 'late.pdf', 'bytes' => 100, 'mime' => 'application/pdf', 'request' => $id])->assertOk();   // positive control

    DB::table('file_requests')->where('ulid', $id)->update(['fulfilled_at' => now()->subDays(15)]);
    expect(Pl6x2World::rows($w['ben']->get('files'), 'data.fulfilled'))->toBe([]);
    $w['ben']->post('files/uploads', ['name' => 'later.pdf', 'bytes' => 100, 'mime' => 'application/pdf', 'request' => $id])->assertStatus(422)->assertJsonPath('errors.0.code', 'request_closed');
});

it('A4: a withdrawn request takes nothing: no upload starts for it, and one that was started before is kept unlinked', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->json('data.id');
    $started = startFor($w, $w['anna'], $id, 'early.pdf');
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$id}/withdraw"))->assertOk();
    $w['ben']->post('files/uploads', ['name' => 'x.pdf', 'bytes' => 100, 'mime' => 'application/pdf', 'request' => $id])->assertStatus(422)->assertJsonPath('errors.0.code', 'request_closed');
    $done = $w['anna']->post("files/uploads/{$started}/complete")->assertOk();
    expect($done->json('data.request_closed'))->toBeTrue()->and(BrandClientFile::query()->withoutGlobalScopes()->value('file_request_id'))->toBeNull()
        ->and(FileRequest::query()->withoutGlobalScopes()->where('ulid', $id)->value('status'))->toBe('withdrawn')
        ->and(Pl6x2World::rows($w['ben']->get('files'), 'data.fulfilled'))->toBe([]);
});

it('A4: several files for one request, chosen together: every one is linked; the three-open-uploads cap holds for request uploads too', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->json('data.id');
    $ups = [startFor($w, $w['anna'], $id, 'a.pdf'), startFor($w, $w['anna'], $id, 'b.pdf'), startFor($w, $w['anna'], $id, 'c.pdf')];
    $w['anna']->post('files/uploads', ['name' => 'd.pdf', 'bytes' => 100, 'mime' => 'application/pdf', 'request' => $id])->assertStatus(422)->assertJsonPath('errors.0.code', 'too_many_open_uploads');
    foreach ($ups as $up) {
        $w['anna']->post("files/uploads/{$up}/complete")->assertOk();
    }
    $row = FileRequest::query()->withoutGlobalScopes()->where('ulid', $id)->firstOrFail();
    expect(BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $row->id)->count())->toBe(3)->and($row->status)->toBe('fulfilled');
    $w['anna']->post('files/uploads', ['name' => 'd.pdf', 'bytes' => 100, 'mime' => 'application/pdf', 'request' => $id])->assertOk();   // the cap is open uploads, so room again
});

it('ruling 11: deleting the file that answered a request does NOT reopen it', function (): void {
    $w = Pl6x2World::build();
    $id = ask($w)->json('data.id');
    $done = $w['anna']->post('files/uploads/'.startFor($w, $w['anna'], $id).'/complete')->assertOk();
    $fileId = $done->json('data.file.id');
    StrategyFixtures::call($w['admin'], 'DELETE', QuestionnaireWorld::url($w, 'files/'.$fileId))->assertStatus(204);

    expect($w['ben']->get('files')->json('data.requests'))->toBe([])->and($w['ben']->get('files')->json('data.files'))->toBe([]);
    $row = StrategyFixtures::call($w['admin'], 'GET', reqUrl($w))->json('data.0');
    expect($row['status'])->toBe('fulfilled')->and($row['files'][0]['deleted'])->toBeTrue();
    expect(FileRequest::query()->withoutGlobalScopes()->where('ulid', $id)->value('status'))->toBe('fulfilled');
});

it('caps: 10 open requests per brand and 10 new a day, each a named configuration value; a withdrawn request frees an open slot but still counts for the day', function (): void {
    expect(config('portal.requests.max_open'))->toBe(10)->and(config('portal.requests.max_per_day'))->toBe(10);
    $w = Pl6x2World::build();
    config(['portal.requests.max_open' => 2, 'portal.requests.max_per_day' => 3]);
    $a = ask($w, 'one')->assertStatus(201)->json('data.id');
    ask($w, 'two')->assertStatus(201);
    ask($w, 'three')->assertStatus(422)->assertJsonPath('errors.0.code', 'too_many_open_requests');
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$a}/withdraw"))->assertOk();
    ask($w, 'three')->assertStatus(201);                                                            // a slot freed
    $c = FileRequest::query()->withoutGlobalScopes()->where('title', 'three')->value('ulid');
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$c}/withdraw"))->assertOk();
    ask($w, 'four')->assertStatus(429)->assertJsonPath('errors.0.code', 'too_many_requests_today'); // the day's third was spent
    DB::table('file_requests')->update(['created_at' => now()->subDays(2)]);
    ask($w, 'four')->assertStatus(201);                                                             // a new day
});

it('the title is in no audit row, notification or event payload; the audit rows exist and carry ids (positive control)', function (): void {
    $w = Pl6x2World::build();
    Event::fake([FileRequested::class]);
    $id = ask($w, REQ_TITLE)->assertStatus(201)->json('data.id');
    Event::assertDispatched(FileRequested::class, 1);
    Event::assertDispatched(FileRequested::class, fn (FileRequested $e): bool => ! str_contains(json_encode($e, JSON_THROW_ON_ERROR), 'Q4'));
    $up = startFor($w, $w['anna'], $id);
    $w['anna']->post("files/uploads/{$up}/complete")->assertOk();
    $audit = json_encode(DB::table('audit_logs')->whereIn('action', ['file_request.created', 'file_request.fulfilled', 'client_file.uploaded'])->get(), JSON_THROW_ON_ERROR);
    expect($audit)->toContain($id)->and(str_contains($audit, 'Q4 launch'))->toBeFalse()
        ->and(DB::table('audit_logs')->whereIn('action', ['file_request.created', 'file_request.fulfilled'])->count())->toBe(2)
        ->and(str_contains(json_encode(DB::table('notifications')->get(), JSON_THROW_ON_ERROR), 'Q4 launch'))->toBeFalse();
});

it('a brand of ANOTHER agency under my agency URL is 404 for reading, asking and withdrawing; my own brand works (positive)', function (): void {
    $w = Pl6x2World::build();
    $foreign = FileRequest::query()->withoutGlobalScopes()->create(['agency_id' => $w['otherAgencyBrand']->agency_id, 'brand_id' => $w['otherAgencyBrand']->id, 'title' => 'Foreign', 'status' => 'open']);
    $base = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['otherAgencyBrand']->ulid}/file-requests";
    StrategyFixtures::call($w['admin'], 'GET', $base)->assertStatus(404);
    StrategyFixtures::call($w['admin'], 'POST', $base, ['title' => 'Sneaky'])->assertStatus(404);
    StrategyFixtures::call($w['admin'], 'POST', "{$base}/{$foreign->ulid}/withdraw")->assertStatus(404);
    expect(FileRequest::query()->withoutGlobalScopes()->where('title', 'Sneaky')->exists())->toBeFalse()->and(FileRequest::query()->withoutGlobalScopes()->whereKey($foreign->id)->value('status'))->toBe('open');

    // A foreign request ulid on my own brand is the fixed 404 too, and the foreign request stays open.
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$foreign->ulid}/withdraw"))->assertStatus(404);
    expect(FileRequest::query()->withoutGlobalScopes()->whereKey($foreign->id)->value('status'))->toBe('open');
    $mine = ask($w)->json('data.id');
    StrategyFixtures::call($w['admin'], 'POST', reqUrl($w, "{$mine}/withdraw"))->assertOk();
});

it('the service strips control characters and trims a title (the request middleware is not the only layer)', function (): void {
    $w = Pl6x2World::build();
    $r = app(FileRequestService::class)->create($w['agency'], $w['brand'], $w['admin'], "  Logo\x07\n files \t");
    expect($r->title)->toBe('Logo files');
});
