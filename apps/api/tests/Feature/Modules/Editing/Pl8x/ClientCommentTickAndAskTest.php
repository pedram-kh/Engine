<?php

declare(strict_types=1);

use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\Support\PortalClient;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8X walk fixes (Pedram's walk of 2026-12-13), the server side:
|   R.X.9   the editor ticks the client's comments of the round; the editor and the agency see it, the client never;
|   R.X.10  the editor asks the agency under a client's comment: an internal row, marked so for the agency, never in a portal answer;
|   R.X.5   the batch names its current sending: when and by whom.
| The markers of both are also in the canary (ClientAdPart2CanaryTest), over every portal answer and mail.
*/

const P8X_ASK = 'P8X-ASK-MARK';

/**
 * The brand asked to change Hook A (a comment at 700 ms), the agency sent it to the editor, and the round is open.
 *
 * @return array{w: array<string, mixed>, batch: string, item: string, ask: string, v: string, z: PortalClient}
 */
function p8xRoundOpen(): array
{
    Mail::fake();
    $w = P::approved();
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    $item = P::current($batch)[0];
    $z = P::client($w);
    $ask = (string) $z->post("ads/items/{$item->ulid}/comments", ['request_id' => (string) Str::uuid(), 'at_ms' => 700, 'body' => 'The logo comes too late.'])->assertCreated()->json('data.id');
    P::decideAll($z, $batch, [0], 'Show the logo sooner.');
    P::sendToEditor($w, (string) P::submit($z, $batch)->assertOk()->json('data.submission.id'))->assertOk();

    return ['w' => $w, 'batch' => $batch, 'item' => $item->ulid, 'ask' => $ask, 'v' => (string) EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->value('ulid'), 'z' => $z];
}

/** @return TestResponse<Response> */
function p8xTick(array $w, string $comment, bool $done = true, mixed $as = null): TestResponse
{
    return F::as($as ?? $w['editor'])->json($done ? 'POST' : 'DELETE', F::url($w, "/comments/{$comment}/done"));
}

/** @return TestResponse<Response> */
function p8xAsk(array $w, string $comment, string $body = P8X_ASK, mixed $as = null, ?string $requestId = null): TestResponse
{
    return F::as($as ?? $w['editor'])->postJson(F::url($w, "/comments/{$comment}/replies"), ['request_id' => $requestId ?? (string) Str::uuid(), 'body' => $body]);
}

/** @return array<string, mixed> the client's comment as the editor's round page reads it */
function p8xOnRound(array $s): array
{
    $ad = P::row(R::revisions($s['w'])->assertOk()->json('data.ads'), 'id', $s['w']['ads'][0]);

    return P::row($ad['client_comments'], 'id', $s['ask']);
}

/** @return array<string, mixed> the same comment as the agency's batch page reads it */
function p8xOnBatch(array $s, mixed $as = null): array
{
    $list = F::as($as ?? $s['w']['manager'])->getJson(P::batchUrl($s['w'], $s['batch'], "/items/{$s['item']}/client-comments"))->assertOk()->json('data.comments');

    return P::row($list, 'id', $s['ask']);
}

it('R.X.9: the editor ticks the client\'s comment and takes it back; the round page and the agency\'s batch page both say it', function (): void {
    $s = p8xRoundOpen();
    expect(p8xOnRound($s))->toMatchArray(['done' => false, 'can' => ['tick' => true, 'reply' => true], 'author' => ['label' => 'Client']]);
    expect(p8xOnBatch($s)['done'])->toBeFalse();

    $r = p8xTick($s['w'], $s['ask'])->assertOk()->assertJsonPath('data.done', true);
    expect((string) $r->getContent())->not->toContain('Zelda');   // the answer names the author "Client" only
    expect($r->json('data.author'))->toBe(['label' => 'Client']);
    expect(p8xOnRound($s)['done'])->toBeTrue()->and(p8xOnBatch($s)['done'])->toBeTrue();
    expect(EditingComment::query()->withoutGlobalScopes()->where('ulid', $s['ask'])->firstOrFail()->done_by_user_id)->toBe($s['w']['editor']->id);

    p8xTick($s['w'], $s['ask'], false)->assertOk()->assertJsonPath('data.done', false);
    expect(p8xOnRound($s)['done'])->toBeFalse()->and(p8xOnBatch($s)['done'])->toBeFalse();
});

it('R.X.9: only the job\'s editor ticks it: the agency and a client comment that was not sent to the editor get the same 404', function (): void {
    $s = p8xRoundOpen();
    foreach (['admin', 'manager', 'staff'] as $who) {
        p8xTick($s['w'], $s['ask'], true, $s['w'][$who])->assertNotFound();
        expect(p8xOnBatch($s)['done'])->toBeFalse();
    }
    // A comment of the brand that is a draft, and one that is submitted but not sent to the editor.
    $item = P::current($s['batch'])[0];
    $draft = P::testOnlyComment($item, ['author_kind' => 'client', 'author_client_person_id' => $s['w']['zelda']->id, 'body' => 'A draft.']);
    p8xTick($s['w'], $draft->ulid)->assertNotFound();
    p8xAsk($s['w'], $draft->ulid)->assertNotFound();
    $held = P::testOnlyComment($item, ['author_kind' => 'client', 'author_client_person_id' => $s['w']['zelda']->id, 'body' => 'Submitted.', 'client_submission_id' => EditingRound::query()->withoutGlobalScopes()->where('reason', 'client_feedback')->sole()->client_submission_id]);
    p8xTick($s['w'], $held->ulid)->assertNotFound();
    p8xAsk($s['w'], $held->ulid)->assertNotFound();
    p8xTick($s['w'], $s['ask'])->assertOk();   // control: the one that was sent
});

it('R.X.10: the editor\'s question is an internal row under the client\'s comment; the agency reads it apart from the client conversation', function (): void {
    $s = p8xRoundOpen();
    $id = (string) Str::uuid();
    $r = p8xAsk($s['w'], $s['ask'], P8X_ASK, null, $id)->assertCreated()->assertJsonPath('data.body', P8X_ASK)->assertJsonPath('data.created', true);
    p8xAsk($s['w'], $s['ask'], P8X_ASK, null, $id)->assertCreated()->assertJsonPath('data.created', false)->assertJsonPath('data.id', $r->json('data.id'));   // a double click
    $parent = EditingComment::query()->withoutGlobalScopes()->where('ulid', $s['ask'])->firstOrFail();
    $row = EditingComment::query()->withoutGlobalScopes()->where('parent_id', $parent->id)->sole();
    expect([$row->audience, $row->author_kind, $row->author_user_id, $row->batch_item_id, $row->client_submission_id, $row->at_ms, $row->round_id])
        ->toBe(['internal', 'agency', $s['w']['editor']->id, null, null, 700, $parent->round_id]);

    expect(array_column(p8xOnRound($s)['replies'], 'body'))->toBe([P8X_ASK]);
    foreach (['admin', 'manager', 'staff'] as $who) {
        $seen = p8xOnBatch($s, $s['w'][$who]);
        expect(array_column($seen['internal_replies'], 'body'))->toBe([P8X_ASK]);
        expect($seen['internal_replies'][0]['author'])->toMatchArray(['kind' => 'agency', 'name' => 'Yorick Vane']);
        expect($seen['replies'])->toBe([]);   // never among the replies the brand reads
    }
    // The version's own comment list (the review page) does not show a reply without its comment.
    expect((string) R::comments($s['w'], $s['v'])->assertOk()->getContent())->not->toContain(P8X_ASK);
});

it('R.X.10: no portal answer holds the editor\'s question or the tick (controls: the client reads the comment and the agency\'s own reply)', function (): void {
    $s = p8xRoundOpen();
    p8xAsk($s['w'], $s['ask'])->assertCreated();
    p8xTick($s['w'], $s['ask'])->assertOk();
    F::as($s['w']['manager'])->postJson(F::url($s['w'], "/client-comments/{$s['ask']}/replies"), ['request_id' => (string) Str::uuid(), 'body' => 'We will move it.'])->assertCreated();
    expect((string) F::as($s['w']['manager'])->getJson(P::batchUrl($s['w'], $s['batch'], "/items/{$s['item']}/client-comments"))->getContent())->toContain(P8X_ASK);   // control

    $z = P::client($s['w']);
    foreach (["ads/items/{$s['item']}", "ads/items/{$s['item']}/comments", "ads/batches/{$s['batch']}", 'ads/batches'] as $url) {
        $text = (string) $z->get($url)->assertOk()->getContent();
        expect($text)->not->toContain(P8X_ASK);
        expect($text)->not->toContain('"done"');
        expect($text)->not->toContain('internal_replies');
        expect($text)->not->toContain('Yorick');
        expect($text)->not->toContain('Vane');
    }
    $list = (string) $z->get("ads/items/{$s['item']}/comments")->assertOk()->getContent();
    expect($list)->toContain('The logo comes too late.');
    expect($list)->toContain('We will move it.');
});

it('R.X.10: the editor changes and removes the question; the agency cannot answer a client\'s comment from the internal side', function (): void {
    $s = p8xRoundOpen();
    $q = (string) p8xAsk($s['w'], $s['ask'])->assertCreated()->json('data.id');
    F::as($s['w']['editor'])->patchJson(F::url($s['w'], "/comments/{$q}"), ['body' => 'Which logo?'])->assertOk();
    expect(p8xOnBatch($s)['internal_replies'][0]['body'])->toBe('Which logo?');
    F::as($s['w']['editor'])->deleteJson(F::url($s['w'], "/comments/{$q}"))->assertOk();
    expect(p8xOnBatch($s)['internal_replies'][0])->toMatchArray(['body' => null, 'removed' => true]);
    foreach (['admin', 'manager', 'staff'] as $who) {
        p8xAsk($s['w'], $s['ask'], 'From the team', $s['w'][$who])->assertNotFound();
    }
    p8xAsk($s['w'], $s['ask'])->assertCreated();   // control
});

it('R.X.10: it rings the agency as any reply of the editor, with ids only', function (): void {
    $s = p8xRoundOpen();
    $bells = static fn () => Notification::query()->where('type', 'editing.comment_replied')->where('recipient_user_id', $s['w']['manager']->id)->get();
    expect($bells())->toHaveCount(0);
    p8xAsk($s['w'], $s['ask'])->assertCreated();
    expect($bells())->toHaveCount(1);
    expect((string) json_encode($bells()->first()?->data))->not->toContain(P8X_ASK);
});

it('R.X.10: the question closes with the version: once a newer one is uploaded it is refused, as any reply', function (): void {
    $s = p8xRoundOpen();
    p8xAsk($s['w'], $s['ask'])->assertCreated();   // control
    R::reupload($s['w'], $s['w']['ads'][0]);
    p8xAsk($s['w'], $s['ask'], 'Later')->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.replies_closed');
    expect(p8xOnRound($s)['can'])->toBe(['tick' => true, 'reply' => false]);
});

it('client ad review off: the editor can neither tick nor ask under a client\'s comment', function (): void {
    $s = p8xRoundOpen();
    p8xTick($s['w'], $s['ask'])->assertOk();   // control
    Feature::deactivate(ClientAdReviewEnabled::NAME);
    p8xTick($s['w'], $s['ask'], false)->assertNotFound();
    p8xAsk($s['w'], $s['ask'])->assertNotFound();
});

it('R.X.5: after Send again the batch names the current sending, and keeps the first one', function (): void {
    $s = p8xRoundOpen();
    $w = $s['w'];
    $read = static fn (): array => (array) F::as($w['manager'])->getJson(P::batchUrl($w, $s['batch']))->assertOk()->json('data');
    $first = $read();
    expect($first['last_sent_at'])->toBeNull()->and($first['last_sent_by'])->toBeNull()->and($first['sent_by']['name'])->toBe($w['manager']->name);

    R::reupload($w, $w['ads'][0]);
    R::resubmit($w)->assertOk();
    R::approveAll($w);
    $this->travel(2)->days();
    P::sendAgain($w, $s['batch'], $w['admin'])->assertOk();
    $again = $read();
    expect($again['last_sent_by']['name'])->toBe($w['admin']->name)->and($again['last_sent_at'])->toBe(now()->toIso8601String());
    expect($again['sent_at'])->toBe($first['sent_at'])->and($again['sent_by'])->toBe($first['sent_by']);
    // The brand is not told who at the agency pressed it.
    $z = P::client($w);
    expect((string) $z->get("ads/batches/{$s['batch']}")->assertOk()->getContent())->not->toContain('last_sent');
});

it('R.X.5: the two new columns leave the one live name per wave in force', function (): void {
    expect(Schema::hasColumns('client_ad_batches', ['last_sent_at', 'last_sent_by_user_id']))->toBeTrue();
    $w = P::approved();
    P::send($w)->assertCreated();
    $index = collect(Schema::getIndexes('client_ad_batches'))->firstWhere('name', 'uq_client_ad_batches_name');
    expect($index)->not->toBeNull()->and($index['unique'] ?? false)->toBeTrue();
    $row = (array) P::batch((string) F::as($w['manager'])->getJson(F::url($w, "/waves/{$w['wave']->ulid}/client-batches"))->json('data.batches.0.id'))->getAttributes();
    unset($row['id']);
    $second = ['ulid' => (string) Str::ulid(), 'name' => mb_strtoupper((string) $row['name'])] + $row;
    expect(static fn () => DB::transaction(static fn () => DB::table('client_ad_batches')->insert($second)))->toThrow(UniqueConstraintViolationException::class);
    // Control: the same name on a withdrawn batch is free.
    DB::table('client_ad_batches')->insert(['state' => 'withdrawn', 'withdrawn_at' => now()] + $second);
    expect(DB::table('client_ad_batches')->count())->toBe(2);
});
