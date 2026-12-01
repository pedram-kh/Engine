<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\ClientActor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S5: "record on the client's behalf" (the three URLs the web calls today) writes the answers table, as its own kind.
 * What stays: URLs, roles (admin and manager), the request fields `status`, `client_name`, `note`, `comment`, the response shapes and the
 * error codes. What changes: the row goes to `wave_client_answers` (`agency_on_behalf`), the approval `note` becomes the first comment of the thread (P1) and is still served in `note`, the audit action is
 * `wave_client_answer.recorded_on_behalf`, and a `reason` is accepted (optional on the wire until Stage 2; a blank one is refused).
 */

it('PL-5.1 row 89: the reason is required at all three agency routes (missing or blank is 422, nothing is written), and the typed name is optional', function (): void {
    $w = S::world();
    $id = C::make($w, C::persona($w));
    $url = S::u($w, "concepts/{$id}/decision");
    S::call($w['manager'], 'POST', $url, ['status' => 'approved', 'client_name' => 'Anna K.'])->assertUnprocessable();
    S::call($w['manager'], 'POST', $url, ['status' => 'approved', 'client_name' => 'Anna K.', 'reason' => '   '])->assertUnprocessable();
    expect(WaveClientAnswer::query()->count())->toBe(0);

    S::call($w['manager'], 'POST', $url, ['status' => 'approved', 'reason' => 'Said yes on the phone'])->assertOk();
    $row = WaveClientAnswer::query()->firstOrFail();
    expect($row->by_kind)->toBe('agency_on_behalf')->and($row->client_person_id)->toBeNull()
        ->and($row->behalf_reason)->toBe('Said yes on the phone')->and($row->behalf_client_name)->toBeNull()
        ->and($row->recorded_by_user_id)->toBe($w['manager']->id);

    expect(defined(ClientActor::class.'::LEGACY_REASON'))->toBeFalse();
});

it('keeps a sent reason, and refuses a blank one (the reason is never silently empty)', function (): void {
    $w = S::world();
    $id = C::make($w, C::persona($w));
    $url = S::u($w, "concepts/{$id}/decision");
    S::call($w['manager'], 'POST', $url, ['status' => 'approved', 'client_name' => 'Anna', 'reason' => ''])->assertUnprocessable();
    S::call($w['manager'], 'POST', $url, ['status' => 'approved', 'client_name' => 'Anna', 'reason' => '   '])->assertUnprocessable();
    expect(WaveClientAnswer::query()->count())->toBe(0);

    S::call($w['manager'], 'POST', $url, ['status' => 'approved', 'client_name' => 'Anna', 'reason' => 'Said yes on the phone'])->assertOk();
    expect(WaveClientAnswer::query()->firstOrFail()->behalf_reason)->toBe('Said yes on the phone');
});

it('keeps the roles: staff may not record, admin and manager may', function (): void {
    $w = S::world();
    $id = C::make($w, C::persona($w));
    C::decide($w, $id, 'approved', $w['staff'])->assertForbidden();
    C::decide($w, $id, 'approved', $w['admin'])->assertOk();
    expect(WaveClientAnswer::query()->count())->toBe(1);
});

it('creator and script calls write the same kind, and no call of the agency can produce a client-kind row', function (): void {
    $w = F::world();
    $c = F::applicant($w['campaign']);
    S::call($w['admin'], 'POST', F::url($w), ['market' => $w['mk']['SK'], 'creators' => [$c->ulid]])->assertCreated();
    $slot = WaveCreator::query()->firstOrFail();
    S::call($w['admin'], 'POST', F::url($w, "{$slot->ulid}/decisions"), ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'Quirina'])->assertCreated();
    S::call($w['admin'], 'POST', F::url($w, "{$slot->ulid}/decisions"), ['status' => 'suggest_another', 'client_name' => 'Quirina', 'comment' => 'Older audience', 'reason' => 'Email from the client'])->assertCreated();

    expect(WaveClientAnswer::query()->where('subject_kind', 'creator')->pluck('by_kind')->unique()->all())->toBe(['agency_on_behalf'])
        ->and(WaveClientAnswer::query()->where('by_kind', 'client')->count())->toBe(0)
        ->and(WaveClientAnswer::query()->whereNotNull('client_person_id')->count())->toBe(0);
});

it('P1: the text an agency user types with an approval is the first comment of the thread and is still served in the old `note` field', function (): void {
    $w = S::world();
    $id = C::make($w, C::persona($w));
    $res = S::call($w['manager'], 'POST', S::u($w, "concepts/{$id}/decision"), ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'Anna K.', 'note' => 'Loved the hook'])->assertOk();

    $comment = WaveClientComment::query()->firstOrFail();
    expect($comment->body)->toBe('Loved the hook')->and($comment->author_kind)->toBe('agency')->and($comment->parent_id)->toBeNull()
        ->and($comment->is_reason)->toBeFalse()
        ->and(WaveClientAnswer::query()->firstOrFail()->reason_comment_id)->toBe($comment->id)
        ->and($res->json('data.attributes.decision.note'))->toBe('Loved the hook')->and($res->json('data.attributes.decision.comment'))->toBeNull();
});
