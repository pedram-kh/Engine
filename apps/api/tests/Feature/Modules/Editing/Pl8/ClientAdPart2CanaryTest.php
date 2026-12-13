<?php

declare(strict_types=1);

use App\Modules\Editing\Mail\ClientAdFeedbackMail;
use App\Modules\Editing\Mail\EditingChangesRequestedMail;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Portal\Mail\ClientAdsReadyMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8 Stage 1 Part 2, plan §3.3 (comment canary) and §3.4 (names canary), over EVERY new answer, mail and bell of Part 2, through the
| product from send to send again. Markers planted once each:
|   INTERNAL  an internal comment of the agency (never to the brand);
|   EDNOTE    the agency's note to the editor at Send to editor (never to the brand);
|   CLIENT    the brand's submitted comment (to the agency and, forwarded, to the editor labelled "Client");
|   CNOTE     the brand's decision note (to the agency; never to the editor: the editor gets no client decisions);
|   REPLY     the agency's reply in the client conversation (to the brand; never to the editor);
|   DRAFT     a brand draft comment never submitted (only to the brand);
|   HELD      the agency's internal comment written while the brand's changes wait (walk ruling R.6.2), and HELDREPLY its reply: to the
|             editor only after Send to editor; never to the brand;
|   ASK       the editor's question to the agency under the brand's comment (walk ruling R.X.10 of 2026-12-13): to the agency and the
|             editor; never to the brand. The editor also ticks that comment as done (R.X.9): no portal answer says so;
|   ANSWER    the agency's internal answer to it (R.X.19): to the editor and the agency; never to the brand, in no mail, bell or audit row.
| Names: the editor is Yorick Vane (never to the brand); the brand person is Zelda Quill (never to the editor; never in a bell or audit
| row). Each searched value has its own negation; each has a positive control where some side is meant to see it.
*/

/** The editor's surname as a whole word: a random first name of the factories can be Vanessa (seen red by chance on 2026-12-13). */
const PL8C_SURNAME = '/\bVane\b/';

const PL8C_INTERNAL = 'PL8C-INTERNAL-MARK';
const PL8C_EDNOTE = 'PL8C-EDNOTE-MARK';
const PL8C_CLIENT = 'PL8C-CLIENT-MARK';
const PL8C_CNOTE = 'PL8C-CNOTE-MARK';
const PL8C_REPLY = 'PL8C-REPLY-MARK';
const PL8C_DRAFT = 'PL8C-DRAFT-MARK';
const PL8C_HELD = 'PL8C-HELD-MARK';
const PL8C_HELDREPLY = 'PL8C-HELDRE-MARK';
const PL8C_ASK = 'PL8C-ASK-MARK';
const PL8C_ANSWER = 'PL8C-ANSWER-MARK';

/** @param  list<TestResponse<Response>>  $responses */
function pl8cText(array $responses): string
{
    return implode("\n", array_map(static fn (TestResponse $r): string => (string) $r->getContent(), $responses));
}

/** @param  class-string<Mailable>  $class */
function pl8cMails(string $class): string
{
    return implode("\n", Mail::sent($class)->map(static fn (Mailable $m): string => $m->render())->all());
}

/**
 * The whole Part 2 story with every marker planted; returns every answer, mail and bell text by side.
 *
 * @return array<string, string>
 */
function pl8cStory(): array
{
    Mail::fake();
    $w = P::approved();
    config(['portal.url' => 'https://portal.example.test']);
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $items = P::current($batch);
    $adUlid = (string) EditingAd::query()->withoutGlobalScopes()->whereKey($items[0]->ad_id)->value('ulid');
    P::testOnlyComment($items[0], ['audience' => 'internal', 'batch_item_id' => null, 'author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'body' => PL8C_INTERNAL]);

    $z = P::client($w);
    $comment = (string) $z->post("ads/items/{$items[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 700, 'body' => PL8C_CLIENT])->assertCreated()->json('data.id');
    P::decideAll($z, $batch, [0], PL8C_CNOTE);
    $portal = [P::submit($z, $batch)->assertOk()];
    $sub = (string) $portal[0]->json('data.submission.id');

    // R.6.2 (the walk's F2): the agency writes to the editor while the brand's changes wait; held until Send to editor.
    $sentVersion = (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey($items[0]->ad_version_id)->value('ulid');
    $held = R::comment($w, $sentVersion, 800, PL8C_HELD)->assertCreated();
    $heldReply = F::as($w['manager'])->postJson(F::url($w, "/comments/{$held->json('data.id')}/replies"), ['request_id' => (string) Str::uuid(), 'body' => PL8C_HELDREPLY])->assertCreated();
    $editorBefore = [R::comments($w, $sentVersion, $w['editor'])->assertOk(), R::review($w, $w['editor'])->assertOk(), R::revisions($w)->assertOk()];
    $portal[] = $z->get("ads/items/{$items[0]->ulid}/comments")->assertOk();
    $portal[] = $z->get("ads/items/{$items[0]->ulid}")->assertOk();

    $agency = [
        $held, $heldReply,
        F::as($w['manager'])->getJson(P::batchUrl($w, $batch, '/preview'))->assertOk(),
        F::as($w['manager'])->getJson(P::batchUrl($w, $batch, '/feedback'))->assertOk(),
        F::as($w['manager'])->postJson(F::url($w, "/client-comments/{$comment}/replies"), ['request_id' => (string) Str::uuid(), 'body' => PL8C_REPLY])->assertCreated(),
        P::sendToEditor($w, $sub, [$items[0]->ulid => PL8C_EDNOTE])->assertOk(),
    ];
    $editor = [R::revisions($w)->assertOk(), R::review($w, $w['editor'])->assertOk()];
    // R.X.9, R.X.10: the editor asks the agency under the brand's comment, and ticks it. The brand reads the batch while the round is open.
    $editor[] = F::as($w['editor'])->postJson(F::url($w, "/comments/{$comment}/replies"), ['request_id' => (string) Str::uuid(), 'body' => PL8C_ASK])->assertCreated();
    $editor[] = F::as($w['editor'])->postJson(F::url($w, "/comments/{$comment}/done"))->assertOk()->assertJsonPath('data.done', true);
    $editor[] = R::revisions($w)->assertOk();
    // R.X.19: the agency answers the editor there, and the editor reads it under their question. The same routes, the agency's side.
    $agency[] = F::as($w['manager'])->postJson(F::url($w, "/comments/{$comment}/replies"), ['request_id' => (string) Str::uuid(), 'body' => PL8C_ANSWER])->assertCreated();
    $agency[] = F::as($w['manager'])->getJson(P::batchUrl($w, $batch, "/items/{$items[0]->ulid}/client-comments"))->assertOk();
    $answered = R::revisions($w)->assertOk();
    $editor[] = $answered;
    $z = P::client($w);
    $portal[] = $z->get("ads/items/{$items[0]->ulid}/comments")->assertOk();
    $portal[] = $z->get("ads/items/{$items[0]->ulid}")->assertOk();
    $portal[] = $z->get("ads/batches/{$batch}")->assertOk();

    R::reupload($w, $adUlid);
    $editor[] = R::resubmit($w)->assertOk();
    R::approveAll($w);
    $agency[] = P::sendAgain($w, $batch)->assertOk();
    $now = P::current($batch);
    // Ben writes a draft on the new item and never submits it.
    $ben = P::client($w, P::BEN);
    $ben->post("ads/items/{$now[0]->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 900, 'body' => PL8C_DRAFT])->assertCreated();

    $z = P::client($w);
    $portal[] = $z->get('waves')->assertOk();
    $portal[] = $z->get("ads/batches/{$batch}")->assertOk();
    foreach (array_merge($items, $now) as $i) {
        $portal[] = $z->get("ads/items/{$i->ulid}");
        $portal[] = $z->get("ads/items/{$i->ulid}/comments");
    }
    $portal[] = $z->post("ads/items/{$items[1]->ulid}/download")->assertOk();
    $portal[] = $z->get('ads/library')->assertOk();
    $portal[] = $z->post("ads/library/{$items[1]->ulid}/play")->assertOk();
    $portal[] = $z->post("ads/library/{$items[1]->ulid}/download")->assertOk();

    $agency[] = F::as($w['manager'])->getJson(P::batchUrl($w, $batch, '/feedback'))->assertOk();
    foreach (array_merge($items, $now) as $i) {
        $agency[] = F::as($w['manager'])->getJson(P::batchUrl($w, $batch, "/items/{$i->ulid}/client-comments"));
    }
    $agency[] = F::as($w['manager'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/ad-library"))->assertOk();
    $agency[] = F::as($w['manager'])->postJson(F::url($w, "/ad-library/{$items[1]->ulid}/play"))->assertOk();
    $agency[] = F::as($w['manager'])->postJson(F::url($w, "/ad-library/{$items[1]->ulid}/download"))->assertOk();
    $editor[] = R::revisions($w)->assertOk();

    $editorId = $w['editor']->id;
    // PostgreSQL stores an item's created_at as timestamp(0), which ROUNDS to the second, while bells keep microseconds:
    // a bell rung in the same second could read as earlier than the item. One second back makes the window wider, never narrower.
    $since = $items[0]->created_at->copy()->subSecond();

    return [
        'portal' => pl8cText($portal),
        'agency' => pl8cText($agency),
        'editor' => pl8cText($editor),
        'editor_before' => pl8cText($editorBefore),
        'editor_answered' => pl8cText([$answered]),
        'portal_mail' => pl8cMails(ClientAdsReadyMail::class),
        'agency_mail' => pl8cMails(ClientAdFeedbackMail::class),
        'editor_mail' => pl8cMails(EditingChangesRequestedMail::class),
        'agency_bells' => (string) json_encode(DB::table('notifications')->where('recipient_user_id', '<>', $editorId)->where('created_at', '>=', $since)->get(['type', 'data'])->all()),
        'editor_bells' => (string) json_encode(DB::table('notifications')->where('recipient_user_id', $editorId)->where('created_at', '>=', $since)->get(['type', 'data'])->all()),
        'audit' => (string) json_encode(DB::table('audit_logs')->where(static fn ($q) => $q->where('action', 'like', 'client_ad%')->orWhere('action', 'like', 'editing.comment%'))->get(['action', 'metadata', 'before', 'after'])->all()),
        'batch' => 'Spring ads',
        'batch_id' => $batch,
        'manager' => $w['manager']->name,
    ];
}

it('the brand side: every Part 2 portal answer and portal mail holds no internal word, no editor note and no editor name (controls: its own comment, the reply, its draft)', function (): void {
    $t = pl8cStory();
    $p = $t['portal'];
    expect(preg_match(PL8C_SURNAME, '"name":"Yorick Vane"'))->toBe(1);   // control: the pattern finds the name
    expect(str_contains($p, PL8C_CLIENT))->toBeTrue();   // control: the brand reads its own comment
    expect(str_contains($p, PL8C_REPLY))->toBeTrue();    // control: and the agency's reply
    expect(str_contains($p, PL8C_DRAFT))->toBeTrue();    // control: and a colleague's draft
    expect(str_contains($p, PL8C_INTERNAL))->toBeFalse();
    expect(str_contains($p, PL8C_EDNOTE))->toBeFalse();
    expect(str_contains($p, PL8C_HELD))->toBeFalse();
    expect(str_contains($p, PL8C_HELDREPLY))->toBeFalse();
    expect(str_contains($p, PL8C_ASK))->toBeFalse();
    expect(str_contains($p, PL8C_ANSWER))->toBeFalse();
    expect(str_contains($p, 'answer_editor'))->toBeFalse();
    expect(str_contains($p, '"done"'))->toBeFalse();
    expect(str_contains($p, 'internal_replies'))->toBeFalse();
    expect(str_contains($p, 'last_sent'))->toBeFalse();
    expect(str_contains($p, 'Yorick'))->toBeFalse();
    expect(preg_match(PL8C_SURNAME, $p))->toBe(0);

    $m = $t['portal_mail'];
    expect(str_contains($m, $t['batch']))->toBeTrue();   // control: two mails (send and send again) were rendered
    expect(substr_count($m, '</html>'))->toBeGreaterThanOrEqual(2);
    expect(str_contains($m, PL8C_INTERNAL))->toBeFalse();
    expect(str_contains($m, PL8C_EDNOTE))->toBeFalse();
    expect(str_contains($m, PL8C_HELD))->toBeFalse();
    expect(str_contains($m, PL8C_HELDREPLY))->toBeFalse();
    expect(str_contains($m, PL8C_ASK))->toBeFalse();
    expect(str_contains($m, PL8C_ANSWER))->toBeFalse();
    expect(str_contains($m, PL8C_CLIENT))->toBeFalse();
    expect(str_contains($m, 'Yorick'))->toBeFalse();
    expect(preg_match(PL8C_SURNAME, $m))->toBe(0);
});

it('the editor side: every answer, mail and bell holds no brand person\'s name, no decision note, no reply, no draft (control: the forwarded comment, labelled "Client")', function (): void {
    $t = pl8cStory();
    $e = $t['editor'];
    expect(str_contains($e, PL8C_CLIENT))->toBeTrue();   // control: the forwarded comment reaches the editor
    expect(str_contains($e, PL8C_EDNOTE))->toBeTrue();   // control: and the agency's note
    expect(str_contains($e, '"label":"Client"'))->toBeTrue();
    expect(str_contains($e, PL8C_HELD))->toBeTrue();     // control: after Send to editor the held comment is theirs
    expect(str_contains($e, PL8C_HELDREPLY))->toBeTrue();
    expect(str_contains($e, PL8C_ASK))->toBeTrue();      // control: the editor reads their own question back
    expect(str_contains($e, '"done":true'))->toBeTrue(); // control: and their tick
    // R.X.19: the page that holds the agency's answer names no person of the brand, and no batch.
    $x = $t['editor_answered'];
    expect(str_contains($x, PL8C_ANSWER))->toBeTrue();   // control: the answer is there
    expect(str_contains($x, $t['manager']))->toBeTrue(); // control: with the name of who answered
    expect(str_contains($x, 'Zelda'))->toBeFalse();
    expect(str_contains($x, 'Quill'))->toBeFalse();
    expect(str_contains($x, $t['batch_id']))->toBeFalse();
    expect(str_contains($t['editor_before'], PL8C_INTERNAL))->toBeTrue();   // control: before it, they read the ordinary one
    expect(str_contains($t['editor_before'], PL8C_HELD))->toBeFalse();
    expect(str_contains($t['editor_before'], PL8C_HELDREPLY))->toBeFalse();
    expect(str_contains($t['editor_before'], PL8C_CLIENT))->toBeFalse();
    expect(str_contains($e, 'Zelda'))->toBeFalse();
    expect(str_contains($e, 'Quill'))->toBeFalse();
    expect(str_contains($e, PL8C_CNOTE))->toBeFalse();
    expect(str_contains($e, PL8C_REPLY))->toBeFalse();
    expect(str_contains($e, PL8C_DRAFT))->toBeFalse();

    $mail = $t['editor_mail'].$t['editor_bells'];
    expect(Mail::sent(EditingChangesRequestedMail::class)->count())->toBeGreaterThanOrEqual(1);   // control: the editor was mailed
    expect(str_contains($t['editor_bells'], 'editing.comment_replied'))->toBeTrue();              // control: and rung, for the answer too
    expect(str_contains($mail, PL8C_ANSWER))->toBeFalse();
    expect(str_contains($mail, $t['batch_id']))->toBeFalse();
    expect(str_contains($mail, 'Zelda'))->toBeFalse();
    expect(str_contains($mail, 'Quill'))->toBeFalse();
    expect(str_contains($mail, PL8C_CLIENT))->toBeFalse();
    expect(str_contains($mail, PL8C_CNOTE))->toBeFalse();
    expect(str_contains($mail, PL8C_HELD))->toBeFalse();
    expect(str_contains($mail, PL8C_HELDREPLY))->toBeFalse();
});

it('the agency side: answers carry the brand\'s words but never a draft; its mails, bells and audit rows carry no words and no names', function (): void {
    $t = pl8cStory();
    $a = $t['agency'];
    expect(str_contains($a, PL8C_CLIENT))->toBeTrue();   // control
    expect(str_contains($a, PL8C_CNOTE))->toBeTrue();    // control
    expect(str_contains($a, 'Zelda Quill'))->toBeTrue(); // control: the agency sees who decided
    expect(str_contains($a, PL8C_ASK))->toBeTrue();      // control: and the editor's question, under the brand's comment
    expect(str_contains($a, PL8C_ANSWER))->toBeTrue();   // control: and the agency's own answer to it
    expect(str_contains($a, '"done":true'))->toBeTrue(); // control: and the editor's tick on it
    expect(str_contains($a, PL8C_DRAFT))->toBeFalse();

    $quiet = $t['agency_mail'].$t['agency_bells'].$t['audit'];
    expect(str_contains($t['agency_mail'], $t['batch']))->toBeTrue();   // control: the feedback mail was rendered
    expect($t['agency_bells'])->not->toBe('[]');                       // control: bells were rung
    expect(str_contains($t['audit'], 'client_ad_batch.submitted'))->toBeTrue();   // control: audit rows were written
    expect(str_contains($quiet, 'Zelda'))->toBeFalse();
    expect(str_contains($quiet, 'Quill'))->toBeFalse();
    expect(str_contains($quiet, P::ZELDA))->toBeFalse();
    expect(str_contains($quiet, PL8C_CLIENT))->toBeFalse();
    expect(str_contains($quiet, PL8C_CNOTE))->toBeFalse();
    expect(str_contains($quiet, PL8C_REPLY))->toBeFalse();
    expect(str_contains($quiet, PL8C_EDNOTE))->toBeFalse();
    expect(str_contains($quiet, PL8C_DRAFT))->toBeFalse();
    expect(str_contains($quiet, PL8C_HELD))->toBeFalse();
    expect(str_contains($quiet, PL8C_HELDREPLY))->toBeFalse();
    expect(str_contains($quiet, PL8C_ASK))->toBeFalse();
    expect(str_contains($quiet, PL8C_ANSWER))->toBeFalse();
});

it('the canary search itself works: a marker planted in a portal answer is found (seen red once by moving the internal comment to the client side)', function (): void {
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $item = P::current($batch)[0];
    expect($item)->toBeInstanceOf(ClientAdBatchItem::class);
    P::testOnlyComment($item, ['author_kind' => 'agency', 'author_user_id' => $w['manager']->id, 'body' => PL8C_INTERNAL, 'client_submission_id' => null]);
    $z = P::client($w);
    expect(str_contains((string) $z->get("ads/items/{$item->ulid}/comments")->getContent(), PL8C_INTERNAL))->toBeTrue();
});
