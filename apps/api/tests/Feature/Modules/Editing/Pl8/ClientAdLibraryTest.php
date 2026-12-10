<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2 (plan §3.6, RQ8, RQ12, RQ13): the download of an approved item (5 minutes, an attachment, a neutral name, the
| batch's switch) and the brand's ad library (the client-approved ads of sent batches; play always, download only where the batch's
| switch allows it). The agency's library: the team reads and plays; admins and managers download.
*/

/** @return array{w: array<string, mixed>, batch: string, items: list<ClientAdBatchItem>} */
function pl8Lib(bool $downloads = true, bool $submit = true): array
{
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w, 'Spring ads', null, $downloads)->assertCreated()->json('data.id');
    if ($submit) {
        $z = P::client($w);
        P::decideAll($z, $batch, [1]);
        P::submit($z, $batch)->assertOk();
    }

    return ['w' => $w, 'batch' => $batch, 'items' => P::current($batch)];
}

it('RQ12/RQ13: an approved item downloads: 5 minutes, an attachment with a neutral name, never cached, an ids-only audit row', function (): void {
    $s = pl8Lib();
    $r = P::client($s['w'])->post("ads/items/{$s['items'][0]->ulid}/download")->assertOk();
    expect($r->json('data.expires_in'))->toBe(300)
        ->and((string) $r->json('data.url'))->toContain('expires=5')->toContain('cd=attachment')
        ->and($r->headers->get('Cache-Control'))->toContain('no-store');
    $name = (string) $r->json('data.file_name');
    expect($name)->toMatch('/^[A-Za-z0-9-]+_[A-Za-z0-9-]+_[A-Za-z0-9-]+_V\d+\.(mp4|mov)$/');
    expect($name)->not->toContain('Spring');
    expect($name)->not->toContain($s['items'][0]->ulid);
    $audit = AuditLog::query()->where('action', 'client_ad.downloaded')->sole();
    expect($audit->actor_type)->toBe('client_person');
    expect(array_keys((array) $audit->metadata))->toEqualCanonicalizing(['batch_id', 'item_id']);
    expect((string) json_encode($audit->metadata))->not->toContain(FakeFootageStorage::CANARY);
});

it('an item not approved (asked to change, or before Submit) is download.not_approved', function (): void {
    $s = pl8Lib();
    P::client($s['w'])->post("ads/items/{$s['items'][1]->ulid}/download")->assertStatus(409)->assertJsonPath('errors.0.code', 'download.not_approved');
    $t = pl8Lib(true, false);
    $z = P::client($t['w']);
    $z->post("ads/items/{$t['items'][0]->ulid}/decision", ['decision' => 'approved', 'revision' => 0])->assertOk();
    $z->post("ads/items/{$t['items'][0]->ulid}/download")->assertStatus(409)->assertJsonPath('errors.0.code', 'download.not_approved');
    expect(AuditLog::query()->where('action', 'client_ad.downloaded')->count())->toBe(0);
});

it('with the batch\'s downloads off: download.off; the library lists the ad, plays it, and does not download it', function (): void {
    $s = pl8Lib(false);
    $z = P::client($s['w']);
    $z->post("ads/items/{$s['items'][0]->ulid}/download")->assertStatus(409)->assertJsonPath('errors.0.code', 'download.off');
    $lib = $z->get('ads/library')->assertOk();
    $row = P::row($lib->json('data.items'), 'id', $s['items'][0]->ulid);
    expect($row['downloadable'])->toBeFalse();
    $z->post("ads/library/{$s['items'][0]->ulid}/play")->assertOk();
    $z->post("ads/library/{$s['items'][0]->ulid}/download")->assertStatus(409)->assertJsonPath('errors.0.code', 'download.off');
});

it('RQ8: the library follows the batch\'s switch: turned on, the same ad downloads; turned off again, it does not', function (): void {
    $s = pl8Lib(false);
    $url = P::batchUrl($s['w'], $s['batch'], '/downloads');
    F::as($s['w']['manager'])->putJson($url, ['enabled' => true, 'revision' => P::batch($s['batch'])->revision])->assertOk();
    $z = P::client($s['w']);
    expect(P::rows($z->get('ads/library')->assertOk()->json('data.items'))->firstWhere('id', $s['items'][0]->ulid)['downloadable'] ?? null)->toBeTrue();
    $z->post("ads/library/{$s['items'][0]->ulid}/download")->assertOk();
    F::as($s['w']['manager'])->putJson($url, ['enabled' => false, 'revision' => P::batch($s['batch'])->revision])->assertOk();
    $z = P::client($s['w']);
    $z->post("ads/library/{$s['items'][0]->ulid}/download")->assertStatus(409)->assertJsonPath('errors.0.code', 'download.off');
});

it('the library holds client-approved ads only (not the one asked to change), and nothing of another brand', function (): void {
    $s = pl8Lib();
    $z = P::client($s['w']);
    $ids = P::rows($z->get('ads/library')->assertOk()->json('data.items'))->pluck('id')->all();
    expect($ids)->toContain($s['items'][0]->ulid);
    expect($ids)->not->toContain($s['items'][1]->ulid);
    $raw = (string) $z->get('ads/library')->getContent();
    expect($raw)->not->toContain('Yorick');   // the editor's name never reaches the brand
    $x = P::strangers($s['w']);
    $o = P::client($s['w'], 'otto@second.example.test', $x['keyB']);
    expect($o->get('ads/library')->assertOk()->json('data.items'))->toBe([]);
    $o->post("ads/library/{$s['items'][0]->ulid}/play")->assertNotFound();
    $o->post("ads/library/{$s['items'][0]->ulid}/download")->assertNotFound();
});

it('the agency library: the team reads and plays; a manager downloads; staff and the editor get 404 on download', function (): void {
    $s = pl8Lib();
    $w = $s['w'];
    $lib = F::as($w['staff'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->assertOk();
    expect(P::rows($lib->json('data.items'))->pluck('id')->all())->toContain($s['items'][0]->ulid);
    F::as($w['staff'])->postJson(F::url($w, "/ad-library/{$s['items'][0]->ulid}/play"))->assertOk();
    F::as($w['staff'])->postJson(F::url($w, "/ad-library/{$s['items'][0]->ulid}/download"))->assertNotFound();
    F::as($w['editor'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->assertNotFound();
    F::as($w['editor'])->postJson(F::url($w, "/ad-library/{$s['items'][0]->ulid}/download"))->assertNotFound();
    $d = F::as($w['manager'])->postJson(F::url($w, "/ad-library/{$s['items'][0]->ulid}/download"))->assertOk();
    expect($d->json('data.expires_in'))->toBe(300)->and($d->headers->get('Cache-Control'))->toContain('no-store');
    expect(AuditLog::query()->where('action', 'client_ad.downloaded')->sole()->actor_id)->toBe($w['manager']->id);
});

it('R.5.9: a batch with a Submit in an EARLIER sending cannot be withdrawn after a send again; the approved ad stays in the library', function (): void {
    $s = pl8Lib();
    $w = $s['w'];
    $sub = (string) ClientAdSubmission::query()->withoutGlobalScopes()->sole()->ulid;
    P::sendToEditor($w, $sub)->assertOk();
    R::reupload($w, (string) EditingAd::query()->withoutGlobalScopes()->whereKey($s['items'][1]->ad_id)->value('ulid'));
    R::resubmit($w)->assertOk();
    R::approveAll($w);
    P::sendAgain($w, $s['batch'])->assertOk();
    // The current sending (2) has no Submit; sending 1 has one.
    expect(P::batch($s['batch'])->send_count)->toBe(2)
        ->and(ClientAdSubmission::query()->withoutGlobalScopes()->where('send_number', 2)->exists())->toBeFalse();
    $z = P::client($w);
    expect(P::rows($z->get('ads/library')->assertOk()->json('data.items'))->pluck('id')->all())->toContain($s['items'][0]->ulid);   // before
    F::as($w['manager'])->postJson(P::batchUrl($w, $s['batch'], '/withdraw'))->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.submitted');
    expect(P::batch($s['batch'])->state)->toBe('sent')
        ->and(AuditLog::query()->where('action', 'client_ad_batch.withdrawn')->count())->toBe(0);
    $z = P::client($w);
    expect(P::rows($z->get('ads/library')->assertOk()->json('data.items'))->pluck('id')->all())->toContain($s['items'][0]->ulid);   // after
    $z->post("ads/library/{$s['items'][0]->ulid}/play")->assertOk();
    $agency = F::as($w['staff'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->assertOk();
    expect(P::rows($agency->json('data.items'))->pluck('id')->all())->toContain($s['items'][0]->ulid);
});

it('R.5.9: withdraw before any Submit works (positive control); right after a Submit it is refused (batch.submitted)', function (): void {
    $s = pl8Lib(true, false);
    F::as($s['w']['manager'])->postJson(P::batchUrl($s['w'], $s['batch'], '/withdraw'))->assertOk()->assertJsonPath('data.state', 'withdrawn');

    $t = pl8Lib();
    F::as($t['w']['manager'])->postJson(P::batchUrl($t['w'], $t['batch'], '/withdraw'))->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.submitted');
    expect(P::batch($t['batch'])->state)->toBe('sent');
    expect(P::rows(P::client($t['w'])->get('ads/library')->assertOk()->json('data.items'))->pluck('id')->all())->toContain($t['items'][0]->ulid);
});
