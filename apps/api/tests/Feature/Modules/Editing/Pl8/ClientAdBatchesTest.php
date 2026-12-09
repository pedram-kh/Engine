<?php

declare(strict_types=1);

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 1 (plan §3.1, §3.6, §4.1): client batches, agency side. Send pins each ad's CURRENT version at send on its item; the
| refusals of the plan table; the downloads switch with its revision; withdraw before a Submit only; roles; audit rows of ids and counts.
*/

it('sends a batch: one item per approved ad, each naming the version current AT SEND; an audit row of ids and counts only', function (): void {
    $w = P::approved();
    $res = P::send($w, 'Spring ads', note: 'Hello from the agency.')->assertCreated();

    expect($res->json('data.state'))->toBe('sent');
    expect($res->json('data.send_count'))->toBe(1);
    expect($res->json('data.downloads_enabled'))->toBeTrue();
    $batch = P::batch((string) $res->json('data.id'));
    $items = P::items($batch->ulid);
    expect($items)->toHaveCount(count($w['ads']));
    foreach ($items as $i => $item) {
        $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($item->ad_id)->firstOrFail();
        expect($item->ad_version_id)->toBe($ad->current_version_id);
        expect($item->send_number)->toBe(1);
        expect($item->client_label)->not->toBe('');
    }
    expect($batch->brand_id)->toBe($w['brand']->id);
    expect($res->json('data.items.0.newer_version'))->toBeFalse();

    $row = AuditLog::query()->where('action', AuditAction::ClientAdBatchSent->value)->sole();
    expect(F::meta($row))->toBe(['batch_id' => $batch->id, 'wave_id' => $w['wave']->id, 'item_count' => count($w['ads']), 'job_count' => 1]);
    $audit = (string) json_encode($row->toArray());
    expect([str_contains($audit, 'Spring ads'), str_contains($audit, 'Hello from the agency')])->toBe([false, false]);
});

it('lists and reads a wave\'s batches for admin, manager and staff; an outsider wave or batch is the same 404', function (): void {
    $w = P::approved();
    $id = (string) P::send($w)->assertCreated()->json('data.id');
    foreach (['admin', 'manager', 'staff'] as $who) {
        F::as($w[$who])->getJson(F::url($w, "/waves/{$w['wave']->ulid}/client-batches"))->assertOk()->assertJsonPath('data.batches.0.id', $id);
        F::as($w[$who])->getJson(P::batchUrl($w, $id))->assertOk()->assertJsonPath('data.id', $id);
    }
    F::as($w['manager'])->getJson(P::batchUrl($w, '01ARZ3NDEKTSV4RRFFQ69G5FAV'))->assertNotFound();
    F::as($w['manager'])->getJson(F::url($w, '/waves/01ARZ3NDEKTSV4RRFFQ69G5FAV/client-batches'))->assertNotFound();
});

it('only admin and manager send, switch downloads and withdraw; staff get 404 and nothing is written', function (): void {
    $w = P::approved();
    P::send($w, as: $w['staff'])->assertNotFound();
    expect(ClientAdBatch::query()->withoutGlobalScopes()->count())->toBe(0);
    $id = (string) P::send($w, as: $w['admin'])->assertCreated()->json('data.id');   // positive control: admin
    F::as($w['staff'])->putJson(P::batchUrl($w, $id, '/downloads'), ['enabled' => false, 'revision' => 1])->assertNotFound();
    F::as($w['staff'])->postJson(P::batchUrl($w, $id, '/withdraw'))->assertNotFound();
    expect(P::batch($id)->downloads_enabled)->toBeTrue();
    expect(P::batch($id)->state)->toBe('sent');
});

it('refuses a job that is not agency-approved (batch.job_not_approved)', function (): void {
    $w = P::approved();
    EditingJob::query()->withoutGlobalScopes()->whereKey($w['job']->id)->update(['state' => EditingJob::CHANGES_REQUESTED]);
    P::send($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.job_not_approved');
    EditingJob::query()->withoutGlobalScopes()->whereKey($w['job']->id)->update(['state' => EditingJob::APPROVED]);
    EditingAd::query()->withoutGlobalScopes()->where('ulid', $w['ads'][0])->update(['state' => EditingAd::IN_REVIEW]);
    P::send($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.job_not_approved');
    EditingAd::query()->withoutGlobalScopes()->where('ulid', $w['ads'][0])->update(['state' => EditingAd::APPROVED]);
    P::send($w)->assertCreated();   // positive control
});

it('refuses a job whose ads are already with the client in another batch (batch.job_in_live_batch); after withdraw it can go again', function (): void {
    $w = P::approved();
    $first = (string) P::send($w, 'First')->assertCreated()->json('data.id');
    P::send($w, 'Second')->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.job_in_live_batch');
    F::as($w['manager'])->postJson(P::batchUrl($w, $first, '/withdraw'))->assertOk();
    P::send($w, 'Second')->assertCreated();
});

it('refuses a name another live batch of the wave has, whatever the case (batch.name_taken); a withdrawn batch frees its name', function (): void {
    $w = P::approved();
    $first = (string) P::send($w, 'Spring ads')->assertCreated()->json('data.id');
    F::as($w['manager'])->postJson(P::batchUrl($w, $first, '/withdraw'))->assertOk();
    $second = (string) P::send($w, 'SPRING ADS')->assertCreated()->json('data.id');   // the first is withdrawn: free
    F::as($w['manager'])->postJson(P::batchUrl($w, $second, '/withdraw'))->assertOk();
    P::send($w, 'spring ads')->assertCreated();
    expect(ClientAdBatch::query()->withoutGlobalScopes()->where('state', 'sent')->count())->toBe(1);

    // A live batch of this name blocks the name (a second job is not needed: the name check runs before the job check would matter).
    ClientAdBatchItem::query()->withoutGlobalScopes()->update(['superseded_at' => now()]);   // free the job only
    P::send($w, 'Spring Ads')->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.name_taken');
});

it('refuses an empty batch (batch.empty), a job of another wave (404) and a brand with nobody who can sign in (batch.no_people)', function (): void {
    $w = P::approved();
    P::send($w, jobs: [])->assertStatus(422)->assertJsonPath('errors.0.code', 'batch.empty');
    P::send($w, jobs: ['01ARZ3NDEKTSV4RRFFQ69G5FAV'])->assertNotFound();
    ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->update(['status' => ClientPerson::STATUS_REMOVED, 'removed_at' => now()]);
    P::send($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.no_people');
    expect(ClientAdBatch::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('switches downloads with the revision; a stale revision is refused (stale); the audit row holds the id and the flag', function (): void {
    $w = P::approved();
    $id = (string) P::send($w)->assertCreated()->json('data.id');
    F::as($w['manager'])->putJson(P::batchUrl($w, $id, '/downloads'), ['enabled' => false, 'revision' => 1])->assertOk()
        ->assertJsonPath('data.downloads_enabled', false)->assertJsonPath('data.revision', 2);
    F::as($w['manager'])->putJson(P::batchUrl($w, $id, '/downloads'), ['enabled' => true, 'revision' => 1])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.stale');   // PL-7's agency stale code (plan said `stale`; reported)
    expect(P::batch($id)->downloads_enabled)->toBeFalse();
    $row = AuditLog::query()->where('action', AuditAction::ClientAdBatchDownloadsChanged->value)->sole();
    expect(F::meta($row))->toBe(['batch_id' => P::batch($id)->id, 'enabled' => false]);
});

it('withdraws a batch with no submission; refuses a second withdraw (batch.withdrawn) and a withdraw after a Submit (batch.submitted)', function (): void {
    $w = P::approved();
    $id = (string) P::send($w, 'One')->assertCreated()->json('data.id');
    F::as($w['manager'])->postJson(P::batchUrl($w, $id, '/withdraw'))->assertOk()->assertJsonPath('data.state', 'withdrawn');
    F::as($w['manager'])->postJson(P::batchUrl($w, $id, '/withdraw'))->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.withdrawn');
    expect(AuditLog::query()->where('action', AuditAction::ClientAdBatchWithdrawn->value)->count())->toBe(1);

    $two = (string) P::send($w, 'Two')->assertCreated()->json('data.id');
    P::testOnlySubmission($two, $w['zelda']);
    F::as($w['manager'])->postJson(P::batchUrl($w, $two, '/withdraw'))->assertStatus(409)->assertJsonPath('errors.0.code', 'batch.submitted');
    expect(P::batch($two)->state)->toBe('sent');
});

it('a newer internal version of an ad does not change the item; the agency read says a newer version exists', function (): void {
    $w = P::approved();
    $id = (string) P::send($w)->assertCreated()->json('data.id');
    $item = P::items($id)[0];
    $sent = $item->ad_version_id;
    P::testOnlyNewVersion($item);
    expect(ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($item->id)->value('ad_version_id'))->toBe($sent);
    $read = F::as($w['manager'])->getJson(P::batchUrl($w, $id))->assertOk();
    expect($read->json('data.items.0.newer_version'))->toBeTrue();
    expect($read->json('data.items.1.newer_version'))->toBeFalse();   // the other ad: control
});
