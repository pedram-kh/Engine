<?php

declare(strict_types=1);

use App\Modules\Strategy\Handoff\Mail\HandoffBriefMail;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 G11 (Stage 2, Part 0.2): the two free-text fields of the hand-off (the agency's "Notes for creators" and the creator's decline
 * reason) are in the brief record and the brief page, and NOWHERE ELSE: not in an audit row, not in a notification, not in a chat
 * message, not in any mail the hand-off sends (rendered, not just inspected).
 */

it('G11: the notes and the decline reason never reach an audit row, a notification, a message or a mail', function (): void {
    Mail::fake();
    $w = F::ready();
    $today = CarbonImmutable::today();
    $base = '/api/v1/agencies/'.$w['agency']->ulid.'/brands/'.$w['brand']->ulid.'/waves/'.$w['wave']->ulid.'/strategy/handoff';

    F::as($w['admin'])->patchJson($base, ['creator_notes' => 'NOTES_CANARY_QX7'])->assertOk();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/resend'))->assertOk();
    F::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'REASON_CANARY_ZK4'])->assertOk();

    // The marker is where it belongs: in the brief record and its version.
    expect(DB::table('handoff_briefs')->where('decline_reason', 'REASON_CANARY_ZK4')->count())->toBe(1)
        ->and(DB::table('handoff_brief_versions')->where('creator_notes', 'NOTES_CANARY_QX7')->count())->toBe(1);

    $mails = [];
    foreach (Mail::queued(HandoffBriefMail::class) as $mail) {
        $mails[] = $mail->render();
    }
    foreach ([HandoffBriefMail::RECEIVED, HandoffBriefMail::OVERDUE] as $kind) {
        $mails[] = (new HandoffBriefMail($kind, 'Nora', 'Summer Launch', $w['assignment']->ulid))->render();
    }
    expect($mails)->not->toBeEmpty();

    $everywhere = json_encode([
        DB::table('audit_logs')->get(), DB::table('notifications')->get(), DB::table('messages')->get(), DB::table('relationship_messages')->get(), $mails,
    ], JSON_THROW_ON_ERROR);

    expect($everywhere)->not->toContain('NOTES_CANARY_QX7')->and($everywhere)->not->toContain('REASON_CANARY_ZK4');
});
