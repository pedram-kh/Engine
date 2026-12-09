<?php

declare(strict_types=1);

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Mail\EditingChangesRequestedMail;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Strategy\Models\WaveScriptHook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\Support\Pl73Fixtures as R;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 steps c, d, e, f and g: a decision per ad that names the version seen; the job's state from its ads; asking for changes opens
 * the round (one at a time); the editor's revision page, the upload of a next version (sent-back ads only) and the resubmit with its
 * refusals; the round closes and the job is back in review; approved ads stay approved and locked; the job approved when every ad is;
 * the board card stays In edits (PL-8 moves it); the bells and the one mail; tech-debt 150 (a new hook after submit).
 */

function pl73CardStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

function pl73Bells(User $u, NotificationType $t): int
{
    return Notification::query()->where('recipient_user_id', $u->id)->where('type', $t->value)->count();
}

it('(c) approve names the version seen; the ad is approved and locked; the decision row holds who, what and which version', function (): void {
    $w = R::inReview();
    $r = R::approve($w, $w['ads'][0], $w['versions'][0])->assertOk();
    expect($r->json('data.ads.0.state'))->toBe('approved')->and($r->json('data.ads.0.decisions.0.decision'))->toBe('approved')
        ->and($r->json('data.ads.0.decisions.0.version'))->toBe($w['versions'][0])->and($r->json('data.ads.0.can.decide'))->toBeFalse()
        ->and($r->json('data.job.state'))->toBe('in_review');
    $d = EditingAdDecision::query()->withoutGlobalScopes()->sole();
    expect($d->decided_by_kind)->toBe('agency')->and($d->decided_by_user_id)->toBe($w['manager']->id)->and($d->decided_by_client_person_id)->toBeNull()
        ->and($d->ad_version_id)->toBe(A::version($w['versions'][0])->id)->and($d->round_id)->toBeNull();
    // locked: no second decision, no upload, no comment
    R::approve($w, $w['ads'][0], $w['versions'][0])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.already_decided');
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.already_decided');
    A::start($w, $w['ads'][0], 5000)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ad_locked');
});

it('(c) a decision on a version that is no longer the newest is refused with the newest named; on the newest it goes through', function (): void {
    $w = R::inReview();
    [$ad, $v1] = [$w['ads'][0], $w['versions'][0]];
    R::changes($w, $ad, $v1)->assertOk();
    $v2 = R::reupload($w, $ad);
    R::resubmit($w)->assertOk();
    R::approve($w, $ad, $v1)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.version_changed')->assertJsonPath('errors.0.meta.current_version', $v2);
    R::changes($w, $ad, $v1)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.version_changed');
    R::approve($w, $ad, $v2)->assertOk();
});

it('(c) the editor (even the job\'s) cannot decide; admin, manager and staff can (positive control each)', function (): void {
    $w = R::inReview();
    R::approve($w, $w['ads'][0], $w['versions'][0], $w['editor'])->assertNotFound();
    R::changes($w, $w['ads'][0], $w['versions'][0], 'x', $w['editor'])->assertNotFound();
    R::approve($w, $w['ads'][0], $w['versions'][0], $w['editor2'])->assertNotFound();
    expect(EditingAdDecision::query()->withoutGlobalScopes()->count())->toBe(0);
    R::approve($w, $w['ads'][0], $w['versions'][0], $w['admin'])->assertOk();
    R::approve($w, $w['ads'][1], $w['versions'][1], $w['staff'])->assertOk();
    R::changes($w, $w['ads'][2], $w['versions'][2], null, $w['manager'])->assertStatus(422);   // a note or a comment is needed
    R::comment($w, $w['versions'][2], 100, 'Fix the start')->assertCreated();
    R::changes($w, $w['ads'][2], $w['versions'][2], null, $w['manager'])->assertOk();
});

it('(c) asking for changes needs a note or a live comment on that version; the note is at most 2000 characters', function (): void {
    $w = R::inReview();
    R::changes($w, $w['ads'][0], $w['versions'][0], null)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.changes_need_comment');
    $removed = (string) R::comment($w, $w['versions'][0], 100)->json('data.id');
    F::as($w['manager'])->deleteJson(F::url($w, "/comments/{$removed}"))->assertOk();
    R::changes($w, $w['ads'][0], $w['versions'][0], null)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.changes_need_comment');
    R::changes($w, $w['ads'][0], $w['versions'][0], str_repeat('n', 2001))->assertStatus(422)->assertJsonPath('errors.0.meta.field', 'note');
    R::changes($w, $w['ads'][0], $w['versions'][0], str_repeat('n', 2000))->assertOk();
    expect(mb_strlen((string) EditingAdDecision::query()->withoutGlobalScopes()->sole()->note))->toBe(2000);
});

it('(c)(d) asking for changes opens round 1; a second ask joins it (one round at a time); the job is changes_requested', function (): void {
    $w = R::inReview();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk()->assertJsonPath('data.job.state', 'changes_requested')->assertJsonPath('data.round.number', 1);
    R::changes($w, $w['ads'][1], $w['versions'][1])->assertOk()->assertJsonPath('data.round.number', 1);
    R::approve($w, $w['ads'][2], $w['versions'][2])->assertOk()->assertJsonPath('data.job.state', 'changes_requested');
    expect(EditingRound::query()->withoutGlobalScopes()->count())->toBe(1)->and(R::job($w)->round)->toBe(1)
        ->and(EditingAdDecision::query()->withoutGlobalScopes()->pluck('round_id')->unique()->count())->toBe(1);
    $round = EditingRound::query()->withoutGlobalScopes()->sole();
    expect($round->state)->toBe('open')->and($round->reason)->toBe('changes_requested')->and($round->opened_by_user_id)->toBe($w['manager']->id)
        ->and($round->opened_by_client_person_id)->toBeNull()->and($round->opened_by_kind)->toBe('agency');
});

it('(d) the revision page lists the sent-back ads with the note and the comments of the version sent back; n of m fixed counts uploads', function (): void {
    $w = R::inReview();
    R::comment($w, $w['versions'][0], 2000, 'Too long here');
    R::changes($w, $w['ads'][0], $w['versions'][0], 'Shorter please')->assertOk();
    R::approve($w, $w['ads'][1], $w['versions'][1])->assertOk();
    $page = R::revisions($w)->assertOk();
    expect(array_column($page->json('data.ads'), 'in_round'))->toBe([true, false, false])
        ->and($page->json('data.ads.0.note'))->toBe('Shorter please')->and($page->json('data.ads.0.decided_by.id'))->toBe($w['manager']->ulid)
        ->and($page->json('data.ads.0.sent_back_version.id'))->toBe($w['versions'][0])->and($page->json('data.ads.0.comments.0.body'))->toBe('Too long here')
        ->and($page->json('data.ads.0.comments.0.can.tick'))->toBeTrue()
        ->and($page->json('data.fixed'))->toBe(['fixed' => 0, 'of' => 1])->and($page->json('data.can'))->toBe(['upload' => true, 'resubmit' => false]);
    // the reviewer reads the same page, and may not tick
    expect(R::revisions($w, $w['manager'])->assertOk()->json('data.ads.0.comments.0.can.tick'))->toBeFalse();
    R::reupload($w, $w['ads'][0]);
    expect(R::revisions($w)->json('data.fixed'))->toBe(['fixed' => 1, 'of' => 1])->and(R::revisions($w)->json('data.can.resubmit'))->toBeTrue();
});

it('(d) uploads open again only for the sent-back ads: an approved ad and an ad still in review stay locked', function (): void {
    $w = R::inReview();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    R::approve($w, $w['ads'][1], $w['versions'][1])->assertOk();
    A::start($w, $w['ads'][1], 5000)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ad_locked');
    A::start($w, $w['ads'][2], 5000)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ad_locked');
    A::start($w, $w['ads'][0], 5000)->assertCreated();
});

it('(d) resubmit: refused until every sent-back ad has a new version; then the round closes and the job is back in review', function (): void {
    $w = R::inReview();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    R::changes($w, $w['ads'][1], $w['versions'][1])->assertOk();
    R::resubmit($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ads_not_fixed')->assertJsonPath('errors.0.meta.not_fixed', [0, 1]);   // positions, from 0 (as PL-7.2's `missing`)
    R::reupload($w, $w['ads'][0]);
    R::resubmit($w)->assertStatus(409)->assertJsonPath('errors.0.meta.not_fixed', [1]);
    // refusals by role: the reviewers, another editor
    foreach (['manager', 'admin', 'staff', 'editor2'] as $who) {
        R::resubmit($w, $w[$who])->assertNotFound();
    }
    // an upload still open blocks it
    R::reupload($w, $w['ads'][1]);
    $open = (string) A::start($w, $w['ads'][1], 5000)->json('data.upload');
    R::resubmit($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.upload_in_progress');
    F::as($w['editor'])->deleteJson(F::url($w, "/ad-uploads/{$open}"))->assertOk();
    $r = R::resubmit($w)->assertOk();
    expect($r->json('data.job.state'))->toBe('in_review')->and($r->json('data.round.state'))->toBe('resubmitted');
    expect(array_column(R::review($w)->json('data.ads'), 'state'))->toBe(['in_review', 'in_review', 'in_review'])
        ->and(EditingRound::query()->withoutGlobalScopes()->sole()->resubmitted_by_user_id)->toBe($w['editor']->id);
    // twice: there is no open round
    R::resubmit($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.already_submitted');
    // the next ask opens round 2
    R::changes($w, $w['ads'][0], R::review($w)->json('data.ads.0.current_version'))->assertOk()->assertJsonPath('data.round.number', 2);
    expect(EditingRound::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('(c)(e) every ad approved: the job is approved and ready for the client; the wave too; nothing is sent to the client', function (): void {
    $w = R::inReview();
    expect(R::review($w)->json('data.ready_for_client'))->toBeFalse()
        ->and(A::deliverables($w, $w['admin'])->json('data.ready_for_client'))->toBeFalse();
    R::approve($w, $w['ads'][0], $w['versions'][0])->assertOk()->assertJsonPath('data.job.state', 'in_review');
    R::approveAll($w);
    $review = R::review($w)->assertOk();
    $d = A::deliverables($w, $w['admin'])->assertOk();
    expect($review->json('data.job.state'))->toBe('approved')->and($review->json('data.ready_for_client'))->toBeTrue()
        ->and($d->json('data.ready_for_client'))->toBeTrue()->and($d->json('data.counts.jobs_approved'))->toBe(1)->and($d->json('data.counts.approved'))->toBe(3)
        ->and($d->json('data.creators.0.jobs.0.state'))->toBe('approved')
        ->and(AuditLog::query()->where('action', AuditAction::EditingJobApproved->value)->count())->toBe(1);
    // nothing reached a client person
    expect(DB::table('editing_ad_decisions')->whereNotNull('decided_by_client_person_id')->count())->toBe(0);
});

it('(e) the deliverables count jobs in changes and give each job its round', function (): void {
    $w = R::inReview();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    $d = A::deliverables($w, $w['manager'])->assertOk();
    expect($d->json('data.counts.jobs_changes_requested'))->toBe(1)->and($d->json('data.counts.jobs_in_review'))->toBe(0)
        ->and($d->json('data.counts.changes_requested'))->toBe(1)->and($d->json('data.creators.0.jobs.0.round'))->toBe(1)
        ->and(F::as($w['manager'])->getJson(F::url($w, '/jobs'))->json('data.0.round'))->toBe(1);
});

it('(f) the board card stays In edits for every 7.3 state and back (PL-8 moves it to Client review)', function (): void {
    $w = R::inReview();
    expect(pl73CardStage($w))->toBe('in_edits');
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    expect(pl73CardStage($w))->toBe('in_edits');
    R::reupload($w, $w['ads'][0]);
    R::resubmit($w)->assertOk();
    expect(pl73CardStage($w))->toBe('in_edits');
    R::approveAll($w);
    expect(R::job($w)->state)->toBe('approved')->and(pl73CardStage($w))->toBe('in_edits');
});

it('(g) changes requested: the editor gets one mail per round and a bell each time; resubmit and approval are bells only', function (): void {
    $w = R::inReview();
    Mail::fake();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    R::changes($w, $w['ads'][1], $w['versions'][1])->assertOk();
    Mail::assertQueued(EditingChangesRequestedMail::class, static fn (EditingChangesRequestedMail $m): bool => $m->hasTo($w['editor']->email) && $m->jobUlid === $w['job']->ulid);
    Mail::assertQueuedCount(1);
    expect(pl73Bells($w['editor'], NotificationType::EditingAdChangesRequested))->toBe(2)
        ->and(pl73Bells($w['manager'], NotificationType::EditingAdChangesRequested))->toBe(0);
    R::reupload($w, $w['ads'][0]);
    R::reupload($w, $w['ads'][1]);
    R::resubmit($w)->assertOk();
    expect(pl73Bells($w['admin'], NotificationType::EditingJobResubmitted))->toBe(1)->and(pl73Bells($w['editor'], NotificationType::EditingJobResubmitted))->toBe(0);
    R::approveAll($w, $w['admin']);
    expect(pl73Bells($w['editor'], NotificationType::EditingJobApproved))->toBe(1)->and(pl73Bells($w['manager'], NotificationType::EditingJobApproved))->toBe(1)
        ->and(pl73Bells($w['admin'], NotificationType::EditingJobApproved))->toBe(0);   // the one who approved
    Mail::assertQueuedCount(1);
});

it('(g) the mail honours the editor\'s e-mail preference; the bell still rings', function (): void {
    $w = R::inReview();
    Mail::fake();
    NotificationPreference::factory()->ofType(NotificationType::EditingAdChangesRequested)->channel(NotificationChannel::Email)->disabled()->createOne(['user_id' => $w['editor']->id]);
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    Mail::assertNothingQueued();
    expect(pl73Bells($w['editor'], NotificationType::EditingAdChangesRequested))->toBe(1);
});

it('(g) the mail in every one of the 24 locales has its own subject, text and button; none English outside English', function (): void {
    $locales = array_map('basename', glob(lang_path('*'), GLOB_ONLYDIR) ?: []);
    expect($locales)->toHaveCount(24);
    $en = [__('editing.changes_requested.subject', [], 'en'), __('editing.changes_requested.body', [], 'en'), __('editing.changes_requested.cta', [], 'en')];
    foreach ($locales as $l) {
        foreach (['subject', 'body', 'cta'] as $i => $k) {
            $s = __("editing.changes_requested.{$k}", [], $l);
            expect($s)->not->toBe("editing.changes_requested.{$k}", $l);
            if ($l !== 'en') {
                expect($s)->not->toBe($en[$i], "{$l} {$k} is English");
            }
        }
    }
    $html = (new EditingChangesRequestedMail('Edi Tor', '01JOBULID0000000000000000'))->locale('de')->render();
    expect($html)->toContain('Korrekturen öffnen')->toContain('/editor/jobs/01JOBULID0000000000000000/revisions')->toContain('Edi Tor');
});

it('(c)(h) the audit rows of decisions, rounds and resubmit hold ids, words and lengths; never the note', function (): void {
    $w = R::inReview();
    R::changes($w, $w['ads'][0], $w['versions'][0], 'Private note words')->assertOk();
    R::reupload($w, $w['ads'][0]);
    R::resubmit($w)->assertOk();
    $rows = AuditLog::query()->whereIn('action', [AuditAction::EditingAdChangesRequested->value, AuditAction::EditingRoundOpened->value, AuditAction::EditingJobResubmitted->value])->get();
    expect($rows)->toHaveCount(3)->and(json_encode($rows->toArray()))->not->toContain('Private');
    $meta = F::meta(AuditLog::query()->where('action', AuditAction::EditingAdChangesRequested->value)->sole());
    expect($meta['has_note'])->toBeTrue()->and($meta['note_length'])->toBe(18)->and($meta['job_state'])->toBe('changes_requested');
    expect(F::meta(AuditLog::query()->where('action', AuditAction::EditingRoundOpened->value)->sole())['round_reason'])->toBe('changes_requested');
});

it('(tech-debt 150) a new hook sent after submit: its empty ad opens a script round; the job goes back to the editor; resubmit needs it', function (): void {
    $w = R::inReview();
    R::approve($w, $w['ads'][0], $w['versions'][0])->assertOk();
    WaveScriptHook::factory()->create(['script_id' => $w['script']->id, 'position' => 9]);
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
    $job = R::job($w);
    expect($job->state)->toBe('changes_requested')->and($job->round)->toBe(1)
        ->and(EditingRound::query()->withoutGlobalScopes()->sole()->reason)->toBe('script_changed');
    $page = R::revisions($w)->assertOk();
    $new = null;
    foreach (is_array($page->json('data.ads')) ? $page->json('data.ads') : [] as $a) {
        $new = is_array($a) && ($a['state'] ?? null) === 'empty' ? $a : $new;
    }
    expect($new)->toBeArray()->and($new['in_round'] ?? null)->toBeTrue()->and($page->json('data.fixed.of'))->toBeGreaterThanOrEqual(1);
    R::resubmit($w)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.ads_not_fixed');
    R::reupload($w, is_array($new) && is_string($new['id'] ?? null) ? $new['id'] : throw new RuntimeException('no new ad'));
    R::resubmit($w)->assertOk()->assertJsonPath('data.job.state', 'in_review');
    // the approved ad whose words changed goes back to the agency's eye (plan §1.4), never to the editor
    expect(R::ad($w['ads'][0])->state)->toBe('in_review')->and(R::ad($w['ads'][0])->changed_since_upload)->toBeTrue();
});

it('(tech-debt 150) control: the same Send update on a job still in editing opens no round', function (): void {
    $w = A::claimed();
    A::ads($w);
    WaveScriptHook::factory()->create(['script_id' => $w['script']->id, 'position' => 9]);
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better hook');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
    expect(R::job($w)->state)->toBe('editing')->and(EditingRound::query()->withoutGlobalScopes()->count())->toBe(0);
});
