<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Http\Resources\NotificationResource;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Strategy\Mail\ClientActivityMail;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Services\ClientActivityDisplay;
use App\Modules\Strategy\Services\ClientActivityNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CreatorFixtures;
use Tests\Support\PortalJson;
use Tests\Support\PortalWorld;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S10 (ruling 14): the agency is told when the brand's people answer or comment. Ids only, batched e-mail, preferences respected,
 * after commit, nothing for the client. Break-reverts: pl-5-1-break-reverts.md.
 */

const PL51N_REASON = 'ZZ-REASON-MARKER-do-not-leak';

function pl51nWorld(): array
{
    Mail::fake();
    $w = PortalWorld::build();
    DB::table('wave_client_comments')->delete();
    Notification::query()->delete();
    DB::table('agency_activity_mail_marks')->delete();

    return $w;
}

function pl51nAnswer(array $w, string $status = 'changes_requested', ?string $reason = PL51N_REASON): void
{
    $wv = $w['wave']->ulid;
    $c = $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk()->json('data.0');
    $copy = (int) DB::table('wave_concept_versions')->join('wave_concepts as c', 'c.id', '=', 'wave_concept_versions.concept_id')->where('c.ulid', $c['id'])->max('wave_concept_versions.number');
    $w['anna']->post("waves/{$wv}/markets/{$w['sk']}/concepts/{$c['id']}/answer", ['status' => $status, 'copy' => $copy, 'request_id' => (string) Str::uuid()] + ($reason === null ? [] : ['reason' => $reason]))->assertOk();
}

function pl51nComment(array $w, string $body = 'ZZ-COMMENT-MARKER-do-not-leak'): void
{
    $wv = $w['wave']->ulid;
    $c = $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk()->json('data.0');
    $w['anna']->post("waves/{$wv}/comments", ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id'], 'body' => $body, 'request_id' => (string) Str::uuid()])->assertCreated();
}

it('a client answer notifies the wave creator: ids and codes only, never the reason', function (): void {
    $w = pl51nWorld();
    pl51nAnswer($w);

    $rows = Notification::query()->where('type', NotificationType::WaveClientAnswerRecorded->value)->get();
    expect($rows)->not->toBeEmpty()
        ->and($rows->pluck('recipient_user_id')->map(fn ($i) => (int) $i)->all())->toContain((int) $w['wave']->created_by_user_id);
    foreach ($rows as $row) {
        $data = $row->data ?? [];
        expect(array_keys($data))->toEqualCanonicalizing(['wave_ulid', 'brand_ulid', 'market', 'subject', 'item', 'status', 'person'])
            ->and($data['wave_ulid'] ?? null)->toBe($w['wave']->ulid)
            ->and($data['brand_ulid'] ?? null)->toBe($w['brand']->ulid)
            ->and($data['status'] ?? null)->toBe('changes_requested')
            ->and(json_encode($row->toArray()))->not->toContain(PL51N_REASON);
    }
    Mail::assertQueued(ClientActivityMail::class);
    Mail::assertQueued(ClientActivityMail::class, fn (ClientActivityMail $m): bool => ! str_contains((string) json_encode([$m->recipientName, $m->brandName, $m->waveName, $m->actionUrl]), PL51N_REASON));
});

it('an answer an agency user records on the client\'s behalf tells the agency nothing', function (): void {
    $w = pl51nWorld();
    $answer = (new WaveClientAnswer)->forceFill(['by_kind' => WaveClientAnswer::BY_AGENCY, 'subject_kind' => 'concept', 'status' => 'approved', 'wave_id' => $w['wave']->id]);
    app(ClientActivityNotifier::class)->answered($answer, $w['wave']);

    expect(Notification::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('a client comment notifies; a reply joins the same thread; no comment text anywhere', function (): void {
    $w = pl51nWorld();
    pl51nComment($w);

    $rows = Notification::query()->where('type', NotificationType::WaveClientCommentPosted->value)->get();
    expect($rows)->not->toBeEmpty();
    foreach ($rows as $row) {
        expect(array_keys($row->data ?? []))->toEqualCanonicalizing(['wave_ulid', 'brand_ulid', 'market', 'anchor', 'subject', 'item', 'comment_ulid', 'is_reply', 'person', 'block_kind', 'block_ref', 'picture_kind'])
            ->and(json_encode($row->toArray()))->not->toContain('ZZ-COMMENT-MARKER');
    }
    Mail::assertQueued(ClientActivityMail::class);
});

it('with nobody tied to the item, every admin and manager of the agency is told', function (): void {
    $w = pl51nWorld();
    // The creator left the agency (another agency's user stands in for "no active member"); nobody sent the item.
    DB::table('waves')->where('id', $w['wave']->id)->update(['created_by_user_id' => $w['otherAdmin']->id]);
    DB::table('wave_client_concepts')->update(['put_forward_by_user_id' => null]);
    DB::table('wave_client_comments')->delete();
    pl51nAnswer($w);

    $who = Notification::query()->where('type', NotificationType::WaveClientAnswerRecorded->value)->pluck('recipient_user_id')->map(fn ($i) => (int) $i)->all();
    expect($who)->toContain($w['admin']->id, $w['manager']->id)
        ->and($who)->not->toContain($w['staff']->id)
        ->and($who)->not->toContain($w['otherAdmin']->id);
});

it('e-mail is batched: one per recipient and wave in 30 minutes, then again after the window', function (): void {
    $w = pl51nWorld();
    pl51nAnswer($w);
    $first = count(Mail::queued(ClientActivityMail::class));
    pl51nComment($w);
    pl51nAnswer($w, 'approved', null);
    expect(count(Mail::queued(ClientActivityMail::class)))->toBe($first)
        ->and(Notification::query()->count())->toBeGreaterThan($first);

    DB::table('agency_activity_mail_marks')->update(['last_emailed_at' => now()->subMinutes(31)]);
    pl51nComment($w);
    expect(count(Mail::queued(ClientActivityMail::class)))->toBe($first * 2);
});

it('a recipient who switched e-mail off still gets the in-app row, and no mail', function (): void {
    $w = pl51nWorld();
    $creator = (int) $w['wave']->created_by_user_id;
    foreach ([NotificationType::WaveClientAnswerRecorded, NotificationType::WaveClientCommentPosted] as $type) {
        NotificationPreference::factory()->state(['user_id' => $creator, 'type' => $type->value, 'channel' => NotificationChannel::Email->value])->disabled()->create();
    }
    pl51nAnswer($w);

    expect(Notification::query()->where('recipient_user_id', $creator)->where('type', NotificationType::WaveClientAnswerRecorded->value)->count())->toBe(1);
    $to = [];
    foreach (Mail::queued(ClientActivityMail::class) as $queued) {
        foreach ($queued->to as $recipient) {
            $to[] = $recipient['address'];
        }
    }
    expect($to)->not->toContain(DB::table('users')->where('id', $creator)->value('email'));
});

it('the card-not-moved warning is in-app only, audited with literal ids, and the client is never mailed', function (): void {
    $w = pl51nWorld();
    $answer = (new WaveClientAnswer)->forceFill(['by_kind' => WaveClientAnswer::BY_CLIENT, 'subject_kind' => 'creator', 'market_id' => $w['skId']]);
    app(ClientActivityNotifier::class)->cardNotMoved($answer, $w['wave'], 'beyond_selected');

    expect(Notification::query()->where('type', NotificationType::WaveClientCardNotMoved->value)->count())->toBeGreaterThan(0);
    Mail::assertNothingQueued();
    $audit = AuditLog::query()->where('action', 'wave_client_answer.card_not_moved')->firstOrFail();
    $meta = $audit->metadata ?? [];
    expect(array_keys($meta))->toEqualCanonicalizing(['wave', 'market', 'subject', 'item', 'cause'])
        ->and($meta['cause'] ?? null)->toBe('beyond_selected');
    $clientEmails = DB::table('client_people')->pluck('email')->all();
    Mail::assertNotQueued(ClientActivityMail::class, fn ($m): bool => $m->hasTo($clientEmails[0] ?? 'none@none.invalid'));
});

it('a notifier failure never fails the client\'s answer', function (): void {
    $w = pl51nWorld();
    app()->bind(ClientActivityNotifier::class, fn () => throw new RuntimeException('boom'));
    pl51nAnswer($w);

    expect(WaveClientAnswer::query()->where('status', 'changes_requested')->exists())->toBeTrue();
});

it('PL-5.1 0.4: through the real portal route, a withdrawn creator approval on a card past Selected writes the answer, leaves the card, and warns the agency in-app only', function (): void {
    $w = pl51nWorld();
    $wv = $w['wave']->ulid;
    /** @var array<string, mixed> $creator */
    $creator = collect((array) $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/creators")->assertOk()->json('data'))->first(fn (array $c): bool => ! empty($c['id']));
    $url = "waves/{$wv}/markets/{$w['sk']}/creators/{$creator['id']}/answer";
    $tick = DB::table('wave_client_creators')->where('ulid', $creator['id'])->first();
    expect($tick)->not->toBeNull();
    $creatorId = (int) data_get($tick, 'creator_id');
    /** @var Campaign $campaign */
    $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($w['wave']->campaign_id);
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $creatorId)->first()
        ?? CreatorFixtures::assign($campaign, Creator::query()->findOrFail($creatorId), AssignmentStatus::Accepted);
    $card = CreatorFixtures::card($assignment);

    $w['anna']->post($url, ['status' => 'approved', 'request_id' => (string) Str::uuid()])->assertOk();
    $filming = (int) DB::table('board_columns')->where('board_id', $card->board_id)->where('stage_key', 'filming')->value('id');
    DB::table('board_cards')->where('id', $card->id)->update(['column_id' => $filming]);
    Notification::query()->delete();
    Mail::fake();

    $r = $w['anna']->post($url, ['status' => 'withdrawn', 'request_id' => (string) Str::uuid()])->assertOk();

    expect((int) DB::table('board_cards')->where('id', $card->id)->value('column_id'))->toBe($filming)
        ->and(Notification::query()->where('type', NotificationType::WaveClientCardNotMoved->value)->count())->toBeGreaterThan(0)
        ->and(PortalJson::body($r))->not->toContain('beyond_selected');
    Mail::assertNothingQueued();
});

it('C7: the line is built when it is read, from ids: who, what, which item, where; never the words a client wrote', function (): void {
    $w = pl51nWorld();
    pl51nAnswer($w, 'changes_requested');
    pl51nComment($w);
    $answer = Notification::query()->where('type', NotificationType::WaveClientAnswerRecorded->value)->firstOrFail();
    $comment = Notification::query()->where('type', NotificationType::WaveClientCommentPosted->value)->firstOrFail();
    $answerData = $answer->data ?? [];
    $commentData = $comment->data ?? [];
    $title = (string) DB::table('wave_concepts')->where('ulid', $answerData['item'] ?? '')->value('title');

    $d = ClientActivityDisplay::for($answer->type->value, $answerData);
    expect($d['who'])->toBe('Anna Client')->and($d['kind'])->toBe('concept')->and($d['title'])->toBe($title)->and($d['status'])->toBe('changes_requested')
        ->and($d['wave'])->toBe($w['wave']->name)->and($d['market'])->not->toBeNull();
    $c = ClientActivityDisplay::for($comment->type->value, $commentData);
    expect($c['who'])->toBe('Anna Client')->and($c['title'])->toBe($title)->and($c['is_reply'])->toBeFalse();
    expect(json_encode([$d, $c]))->not->toContain(PL51N_REASON)->and(json_encode([$d, $c]))->not->toContain('ZZ-COMMENT-MARKER');
    // The resource carries it, so the feed shows names, not ids.
    $res = (new NotificationResource($answer))->toArray(request());
    expect($res['attributes']['display']['title'])->toBe($title);
});

it('B2: a comment on a line says the number the editor shows (the first line is 2), and on a hook the 1-based position', function (): void {
    $w = pl51nWorld();
    $script = WaveScript::factory()->create();
    $line = WaveScriptLine::factory()->create(['script_id' => $script->id, 'position' => 0]);
    $hook = WaveScriptHook::factory()->create(['script_id' => $script->id, 'position' => 2]);
    $base = ['wave_ulid' => $w['wave']->ulid, 'item' => $script->ulid, 'subject' => 'script', 'person' => null, 'is_reply' => false];

    $l = ClientActivityDisplay::for(NotificationType::WaveClientCommentPosted->value, $base + ['block_kind' => 'line', 'block_ref' => $line->ulid]);
    $h = ClientActivityDisplay::for(NotificationType::WaveClientCommentPosted->value, $base + ['block_kind' => 'hook', 'block_ref' => $hook->ulid]);

    expect($l['part'])->toBe(['kind' => 'line', 'number' => 2])
        ->and($h['part'])->toBe(['kind' => 'hook', 'number' => 2]);
});
