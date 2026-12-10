<?php

declare(strict_types=1);

use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Session B, R.5.21 (reviewer, 2026-12-10): every total shown to a person counts the WHOLE batch; Submit needs a decision on every
| ad of the CURRENT sending only (RQ7). After "Send again" with B and C approved in sending 1, the client's counts read 3 ads, 2
| approved, 1 not reviewed; Submit opens only once A's new version is decided.
*/

it('R.5.21: after Send again the client counts the whole batch (B and C approved before); Submit waits on the current sending', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::items($batch);
    $z = P::client($w);
    P::decideAll($z, $batch, [0]);   // A: changes asked; B and C: approved
    P::submit($z, $batch)->assertOk();
    P::sendToEditor($w, (string) ClientAdSubmission::query()->withoutGlobalScopes()->sole()->ulid)->assertOk();
    $adA = (string) EditingAd::query()->withoutGlobalScopes()->whereKey($items[0]->ad_id)->value('ulid');
    $v = R::reupload($w, $adA);
    R::resubmit($w)->assertOk();
    R::approve($w, $adA, $v)->assertOk();
    P::sendAgain($w, $batch)->assertOk();

    $ov = $z->get("ads/batches/{$batch}")->assertOk();
    expect($ov->json('data.counts'))->toBe(['items' => 3, 'approved' => 2, 'changes_requested' => 0, 'not_reviewed' => 1, 'earlier' => 2])
        ->and($ov->json('data.can_submit'))->toBeFalse();

    // Deciding the one ad of the current sending opens Submit (positive control); the counts follow.
    $newA = P::current($batch)[0];
    $z->post("ads/items/{$newA->ulid}/decision", ['decision' => 'approved', 'revision' => 0])->assertOk();
    $ov = $z->get("ads/batches/{$batch}")->assertOk();
    expect($ov->json('data.counts.approved'))->toBe(3)->and($ov->json('data.counts.not_reviewed'))->toBe(0)
        ->and($ov->json('data.can_submit'))->toBeTrue();

    // The agency's batch carries the decisions the same way (B and C approved, A's new version not decided yet before the draft is sent).
    $agency = F::as($w['manager'])->getJson(P::batchUrl($w, $batch))->assertOk();
    expect(collect((array) $agency->json('data.items'))->where('retired', false)->count())->toBe(3);
});
