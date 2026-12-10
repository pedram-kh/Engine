<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Mail\ClientAdFeedbackMail;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2 (plan §3.5 step 1, §4.2, RQ7): the brand's SUBMIT of the current sending. One Submit per sending, retry-safe by the
| request id. Every item needs a draft; each draft becomes a client decision on the SENT version; the drafts go; the client's draft
| comments get the submission; the agency hears (bell, mail); a creator whose ads are all client-approved moves to Approved.
*/

/** @return array{w: array<string, mixed>, batch: string} */
function pl8Sub(): array
{
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');

    return ['w' => $w, 'batch' => $batch];
}

/** @param  array<string, mixed>  $w */
function pl8SubStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

it('submits: one client decision per item on the sent version, the drafts gone, counts, an ids-only audit row, the card to Approved', function (): void {
    $s = pl8Sub();
    expect(pl8SubStage($s['w']))->toBe('client_review');
    $z = P::client($s['w']);
    P::decideAll($z, $s['batch']);
    $r = P::submit($z, $s['batch'])->assertOk();
    $items = P::current($s['batch']);
    expect($r->json('data.created'))->toBeTrue()
        ->and($r->json('data.submission.send_number'))->toBe(1)
        ->and($r->json('data.submission.counts'))->toBe(['approved' => count($items), 'changes_requested' => 0, 'comments' => 0]);

    $sub = ClientAdSubmission::query()->withoutGlobalScopes()->sole();
    $decisions = EditingAdDecision::query()->withoutGlobalScopes()->where('client_submission_id', $sub->id)->get();
    expect($decisions)->toHaveCount(count($items));
    foreach ($items as $i) {
        $d = $decisions->firstWhere('ad_id', $i->ad_id);
        expect($d)->toBeInstanceOf(EditingAdDecision::class);
        assert($d instanceof EditingAdDecision);
        expect($d->ad_version_id)->toBe($i->ad_version_id)->and($d->decided_by_kind)->toBe(EditingAdDecision::BY_CLIENT)
            ->and($d->decided_by_client_person_id)->toBe($s['w']['zelda']->id)->and($d->round_id)->toBeNull()->and($d->decision)->toBe('approved');
        // A client decision changes no ad state (the agency's own approval stands).
        expect(EditingAd::query()->withoutGlobalScopes()->whereKey($i->ad_id)->value('state'))->toBe(EditingAd::APPROVED);
    }
    expect(DB::table('client_ad_drafts')->count())->toBe(0);

    $audit = AuditLog::query()->where('action', 'client_ad_batch.submitted')->sole();
    expect($audit->actor_type)->toBe('client_person');
    expect(array_keys((array) $audit->metadata))->toEqualCanonicalizing(['batch_id', 'submission_id', 'send_number', 'approved_count', 'changes_count', 'comment_count']);
    expect(pl8SubStage($s['w']))->toBe('approved');
});

it('RQ7: refuses with a missing draft (submit.incomplete, with the number missing) and writes nothing; positive control after', function (): void {
    $s = pl8Sub();
    $z = P::client($s['w']);
    $items = P::current($s['batch']);
    expect(count($items))->toBeGreaterThan(1);
    $z->post("ads/items/{$items[0]->ulid}/decision", ['decision' => 'approved', 'revision' => 0])->assertOk();
    P::submit($z, $s['batch'])->assertStatus(422)->assertJsonPath('errors.0.code', 'submit.incomplete')->assertJsonPath('errors.0.meta.missing', count($items) - 1);
    expect(ClientAdSubmission::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(EditingAdDecision::query()->withoutGlobalScopes()->whereNotNull('client_submission_id')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'client_ad_batch.submitted')->count())->toBe(0);
    P::decideAll($z, $s['batch']);
    P::submit($z, $s['batch'])->assertOk();
});

it('is retry-safe: the same request id answers the first result (created false), one row', function (): void {
    $s = pl8Sub();
    $z = P::client($s['w']);
    P::decideAll($z, $s['batch']);
    $rid = (string) Str::uuid();
    $first = P::submit($z, $s['batch'], null, $rid)->assertOk();
    $again = P::submit($z, $s['batch'], null, $rid)->assertOk();
    expect($again->json('data.created'))->toBeFalse()->and($again->json('data.submission.id'))->toBe($first->json('data.submission.id'))
        ->and(ClientAdSubmission::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'client_ad_batch.submitted')->count())->toBe(1);
});

it('one Submit per sending: a colleague\'s second Submit is submit.already', function (): void {
    $s = pl8Sub();
    $z = P::client($s['w']);
    P::decideAll($z, $s['batch']);
    P::submit($z, $s['batch'])->assertOk();
    P::submit(P::client($s['w'], P::BEN), $s['batch'])->assertStatus(409)->assertJsonPath('errors.0.code', 'submit.already');
    expect(ClientAdSubmission::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('a send number that is not the current one is submit.stale (with the current one); the right one passes', function (): void {
    $s = pl8Sub();
    $z = P::client($s['w']);
    P::decideAll($z, $s['batch']);
    P::submit($z, $s['batch'], 2)->assertStatus(409)->assertJsonPath('errors.0.code', 'submit.stale')->assertJsonPath('errors.0.meta.send_number', 1);
    P::submit($z, $s['batch'], 1)->assertOk();
});

it('a "changes" draft whose only comment was deleted is refused at Submit (decision.needs_note_or_comment); a note fixes it', function (): void {
    $s = pl8Sub();
    $z = P::client($s['w']);
    $items = P::current($s['batch']);
    P::decideAll($z, $s['batch']);
    $c = $z->post("ads/items/{$items[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 300, 'body' => 'Too dark.'])->assertCreated();
    $z->post("ads/items/{$items[0]->ulid}/decision", ['decision' => 'changes_requested', 'revision' => 1])->assertOk();
    $z->post("client-comments/{$c->json('data.id')}/delete")->assertOk();
    P::submit($z, $s['batch'])->assertStatus(422)->assertJsonPath('errors.0.code', 'decision.needs_note_or_comment')->assertJsonPath('errors.0.meta.item', $items[0]->ulid);
    $z->post("ads/items/{$items[0]->ulid}/decision", ['decision' => 'changes_requested', 'note' => 'Brighter.', 'revision' => 2])->assertOk();
    $r = P::submit($z, $s['batch'])->assertOk();
    expect($r->json('data.submission.counts.changes_requested'))->toBe(1);
    // With one ad asking for changes the card stays in Client review.
    expect(pl8SubStage($s['w']))->toBe('client_review');
});

it('the brand\'s draft comments get the submission (and are counted); after Submit comments and decisions are closed', function (): void {
    $s = pl8Sub();
    $items = P::current($s['batch']);
    // One signed-in portal person per test process at a time: Ben first, then Zelda.
    P::client($s['w'], P::BEN)->post("ads/items/{$items[1]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 400, 'body' => 'Logo late.'])->assertCreated();
    $z = P::client($s['w']);
    $z->post("ads/items/{$items[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 300, 'body' => 'Nice opener.'])->assertCreated();
    P::decideAll($z, $s['batch']);
    $r = P::submit($z, $s['batch'])->assertOk();
    $sub = ClientAdSubmission::query()->withoutGlobalScopes()->sole();
    expect($r->json('data.submission.counts.comments'))->toBe(2)
        ->and(DB::table('editing_comments')->where('author_kind', EditingComment::BY_CLIENT)->where('client_submission_id', $sub->id)->count())->toBe(2);
    $z->post("ads/items/{$items[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 500, 'body' => 'Late.'])->assertStatus(409);
    $z->post("ads/items/{$items[0]->ulid}/decision", ['decision' => 'approved', 'revision' => 0])->assertStatus(409);
});

it('the agency hears: a bell to the team (no editor) with ids only, and the feedback mail with fixed texts', function (): void {
    $s = pl8Sub();
    $z = P::client($s['w']);
    P::decideAll($z, $s['batch'], [0]);
    P::submit($z, $s['batch'])->assertOk();
    $bells = Notification::query()->where('type', 'client_ad_batch.submitted')->get();
    $to = $bells->pluck('recipient_user_id')->all();
    expect($to)->toContain($s['w']['manager']->id);   // control
    expect($to)->not->toContain($s['w']['editor']->id);
    foreach ($bells as $b) {
        expect(array_keys((array) $b->data))->toEqualCanonicalizing(['batch', 'wave_ulid', 'brand_ulid', 'approved', 'changes']);
        expect((string) json_encode($b->data))->not->toContain('Shorter intro');
        expect((string) json_encode($b->data))->not->toContain('Zelda');
    }
    Mail::assertSent(ClientAdFeedbackMail::class, fn (ClientAdFeedbackMail $m): bool => $m->hasTo($s['w']['manager']->email) && $m->changes === 1);
    Mail::assertNotSent(ClientAdFeedbackMail::class, fn (ClientAdFeedbackMail $m): bool => $m->hasTo($s['w']['editor']->email));
});
