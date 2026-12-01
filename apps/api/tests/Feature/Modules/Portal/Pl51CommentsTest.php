<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Services\ClientAnswerService;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalJson;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S8: comments between the brand's people and the agency. Portal routes (POST, one fixed 404, rate limit, retry-safe) and the
 * agency routes (roles, admin "remove text"). Break-reverts: pl-5-1-break-reverts.md.
 */

/** The walk world with the seeder's own comments cleared, so each test counts only what it writes. */
function pl51cWorld(): array
{
    $w = PortalWorld::build();
    Pl51cWho::$active = $w['anna'] = new Pl51cWho($w['key'], Pl42WalkSeeder::ANNA, $w['anna']);
    DB::table('wave_client_answers')->update(['reason_comment_id' => null]);
    DB::table('wave_client_comments')->delete();

    return $w;
}

function pl51cConcept(array $w): array
{
    return $w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts")->assertOk()->json('data.0');
}

/** @return TestResponse<Response> */
function pl51cPost(array $w, string $body = 'Can the hook be shorter?', ?array $extra = null, $as = null): TestResponse
{
    $c = pl51cConcept($w);

    return ($as ?? $w['anna'])->post("waves/{$w['wave']->ulid}/comments", ($extra ?? ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id']]) + ['body' => $body, 'request_id' => (string) Str::uuid()]);
}

/**
 * One browser at a time on the test instance (a later sign-in ends the earlier session): this person signs in again when the other one
 * acted last. Same `get` and `post` as a portal client.
 */
final class Pl51cWho
{
    public static ?Pl51cWho $active = null;

    public function __construct(private readonly string $key, private readonly string $email, private readonly PortalClient $client) {}

    /** @return TestResponse<Response> */
    public function get(string $path): TestResponse
    {
        return $this->ready()->get($path);
    }

    /** @param  array<string, mixed>  $data */
    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function post(string $path, array $data = []): TestResponse
    {
        return $this->ready()->post($path, $data);
    }

    private function ready(): PortalClient
    {
        if (self::$active !== $this) {
            app('auth')->forgetGuards();
            $this->client->signIn($this->key, $this->email)->assertOk();
            app('auth')->forgetGuards();
            self::$active = $this;
        }

        return $this->client;
    }
}

function pl51cBoris(array $w): Pl51cWho
{
    return new Pl51cWho($w['key'], Pl42WalkSeeder::BEN, new PortalClient(PortalFixtures::current()));
}

/** @return TestResponse<Response> */
function pl51cAgency(array $w, string $method, string $suffix, array $body = [], string $as = 'manager'): TestResponse
{
    return S::call($w[$as], $method, S::u($w, 'client-comments'.$suffix), $body);
}

it('posts a comment on a concept copy: the exact fields back, the copy it was written on, nothing about the agency', function (): void {
    $w = pl51cWorld();
    $r = pl51cPost($w)->assertCreated();

    expect(array_keys($r->json('data')))->toBe(['thread', 'comment_id', 'counts'])
        ->and($r->json('data.counts'))->toBe(['open' => 1, 'resolved' => 0])
        ->and($r->json('data.thread.written_on'))->toBe(1)->and($r->json('data.thread.on_older'))->toBeFalse()
        ->and($r->json('data.thread.comments.0.body'))->toBe('Can the hook be shorter?')->and($r->json('data.thread.comments.0.mine'))->toBeTrue()
        ->and(array_keys($r->json('data.thread.comments.0')))->toBe(['id', 'author', 'mine', 'state', 'body', 'is_reason', 'edited', 'created_at', 'can_edit', 'can_delete'])
        ->and($r->headers->get('Cache-Control'))->toContain('no-store');
    $row = WaveClientComment::query()->firstOrFail();
    expect($row->author_kind)->toBe('client')->and($row->client_person_id)->not->toBeNull()->and($row->author_user_id)->toBeNull();
});

it('keeps the text plain, limited and never fetched: control and direction characters out, over 1000 refused, a link stays text', function (): void {
    $w = pl51cWorld();
    pl51cPost($w, str_repeat('x', 1001))->assertStatus(422)->assertJsonPath('errors.0.code', 'comment.invalid');
    pl51cPost($w, "   \u{200B}\u{202E}  ")->assertStatus(422)->assertJsonPath('errors.0.code', 'comment.invalid');
    $r = pl51cPost($w, "See <b>this</b>\u{202E} https://evil.example.test/x\x00y")->assertCreated();
    expect($r->json('data.thread.comments.0.body'))->toBe('See <b>this</b> https://evil.example.test/xy');
    Http::fake();
    pl51cPost($w, 'https://example.test/a')->assertCreated();
    Http::assertNothingSent();
});

it('a retry with the same request id writes once', function (): void {
    $w = pl51cWorld();
    $c = pl51cConcept($w);
    $body = ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id'], 'body' => 'Once', 'request_id' => (string) Str::uuid()];
    $w['anna']->post("waves/{$w['wave']->ulid}/comments", $body)->assertCreated();
    $w['anna']->post("waves/{$w['wave']->ulid}/comments", $body)->assertCreated();
    expect(WaveClientComment::query()->count())->toBe(1);
});

it('refuses a write without a request id, and an unshared, foreign or missing target is the one fixed 404 before the body is read', function (): void {
    $w = pl51cWorld();
    $c = pl51cConcept($w);
    $url = "waves/{$w['wave']->ulid}/comments";
    $w['anna']->post($url, ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id'], 'body' => 'x'])->assertStatus(422);

    $fixed = '{"errors":[{"status":"404","code":"not_found","title":"Not found."}]}';
    $bad = [
        'concept missing' => ['kind' => 'concept', 'market' => $w['sk'], 'concept' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'],
        'market missing' => ['kind' => 'concept', 'market' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'concept' => $c['id']],
        'kind unknown' => ['kind' => 'wave', 'market' => $w['sk']],
        'section not shared' => ['kind' => 'section', 'section' => 'matrix', 'market' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'],
    ];
    foreach ($bad as $label => $spec) {
        $r = $w['anna']->post($url, $spec + ['body' => 'x', 'request_id' => (string) Str::uuid()]);
        expect([$r->getStatusCode(), $r->getContent()])->toBe([404, $fixed], $label);
    }
    // A concept that is no longer ticked is the same miss.
    DB::table('wave_client_concepts')->delete();
    $r = $w['anna']->post($url, ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id'], 'body' => 'x', 'request_id' => (string) Str::uuid()]);
    expect([$r->getStatusCode(), $r->getContent()])->toBe([404, $fixed]);
    expect(WaveClientComment::query()->count())->toBe(0);
});

it('rate limits the writes by person, by name', function (): void {
    $w = pl51cWorld();
    $last = 0;
    for ($i = 0; $i < 32; $i++) {
        $last = pl51cPost($w, "n{$i}")->getStatusCode();
    }
    expect($last)->toBe(429);
});

it('replies, and the thread shows both people: a colleague by name, the agency by first word and agency name only', function (): void {
    $w = pl51cWorld();
    $root = pl51cPost($w)->json('data.thread.id');
    $boris = pl51cBoris($w);
    $rid = (string) Str::uuid();
    $r = $boris->post("waves/{$w['wave']->ulid}/comments/{$root}/replies", ['body' => 'Agree', 'request_id' => $rid])->assertCreated();
    expect($r->json('data.thread.comments'))->toHaveCount(2)->and($r->json('data.thread.comments.1.mine'))->toBeTrue()->and($r->json('data.thread.comments.0.mine'))->toBeFalse();

    $agency = pl51cAgency($w, 'POST', "/{$root}/replies", ['body' => 'On it'], 'manager')->assertCreated();
    $author = $w['anna']->get("waves/{$w['wave']->ulid}/comments?kind=concept&market={$w['sk']}&concept=".pl51cConcept($w)['id'])->assertOk()->json('data.threads.0.comments.2.author');
    expect($agency->json('data.thread.comments.2.author.name'))->toBe($w['manager']->name)
        ->and(array_keys($author))->toBe(['kind', 'name', 'agency'])->and($author['name'])->toBe(explode(' ', $w['manager']->name)[0])->and($author['agency'])->toBe($w['agency']->name);
    $blob = PortalJson::body($w['anna']->get("waves/{$w['wave']->ulid}/comments?kind=concept&market={$w['sk']}&concept=".pl51cConcept($w)['id']));
    foreach ([$w['manager']->email, 'role', $w['manager']->ulid] as $secret) {
        expect($blob)->not->toContain($secret);
    }
});

it('a reply is one level deep: a reply to a reply is refused', function (): void {
    $w = pl51cWorld();
    $root = pl51cPost($w)->json('data.thread.id');
    $reply = $w['anna']->post("waves/{$w['wave']->ulid}/comments/{$root}/replies", ['body' => 'r', 'request_id' => (string) Str::uuid()])->json('data.comment_id');
    $w['anna']->post("waves/{$w['wave']->ulid}/comments/{$reply}/replies", ['body' => 'rr', 'request_id' => (string) Str::uuid()])->assertNotFound();
});

it('the author edits while nothing replied and deletes; another person cannot; a delete with replies leaves "removed"', function (): void {
    $w = pl51cWorld();
    $root = pl51cPost($w, 'First')->json('data.thread.id');
    $url = "waves/{$w['wave']->ulid}/comments/{$root}";
    $boris = pl51cBoris($w);

    $boris->post("{$url}/edit", ['body' => 'Hijack', 'request_id' => (string) Str::uuid()])->assertNotFound();
    $boris->post("{$url}/delete", ['request_id' => (string) Str::uuid()])->assertNotFound();
    $e = $w['anna']->post("{$url}/edit", ['body' => 'First, edited', 'request_id' => (string) Str::uuid()])->assertOk();
    expect($e->json('data.thread.comments.0.body'))->toBe('First, edited')->and($e->json('data.thread.comments.0.edited'))->toBeTrue();

    $boris->post("{$url}/replies", ['body' => 'Reply', 'request_id' => (string) Str::uuid()])->assertCreated();
    $w['anna']->post("{$url}/edit", ['body' => 'Late', 'request_id' => (string) Str::uuid()])->assertNotFound();
    $d = $w['anna']->post("{$url}/delete", ['request_id' => (string) Str::uuid()])->assertOk();
    $thread = $w['anna']->get("waves/{$w['wave']->ulid}/comments?kind=concept&market={$w['sk']}&concept=".pl51cConcept($w)['id'])->json('data.threads.0');
    expect($d->json('data'))->toBe(['deleted' => true])->and($thread['comments'][0]['state'])->toBe('deleted')->and($thread['comments'][0]['body'])->toBeNull()
        ->and($thread['comments'][1]['body'])->toBe('Reply');
});

it('resolve: the agency or the thread author, not another client; a client reply reopens', function (): void {
    $w = pl51cWorld();
    $root = pl51cPost($w)->json('data.thread.id');
    $url = "waves/{$w['wave']->ulid}/comments/{$root}";
    $boris = pl51cBoris($w);

    $boris->post("{$url}/resolve", ['request_id' => (string) Str::uuid()])->assertNotFound();
    $r = $w['anna']->post("{$url}/resolve", ['request_id' => (string) Str::uuid()])->assertOk();
    expect($r->json('data.counts'))->toBe(['open' => 0, 'resolved' => 1])->and($r->json('data.thread.resolved'))->toBeTrue();
    $boris->post("{$url}/replies", ['body' => 'One more thing', 'request_id' => (string) Str::uuid()])->assertCreated();
    expect(WaveClientComment::query()->whereNull('parent_id')->firstOrFail()->resolved_at)->toBeNull();

    $a = pl51cAgency($w, 'PUT', "/{$root}/resolution", [], 'staff')->assertOk();
    expect($a->json('data.counts'))->toBe(['open' => 0, 'resolved' => 1]);
    pl51cAgency($w, 'DELETE', "/{$root}/resolution", [], 'staff')->assertOk()->assertJsonPath('data.counts.open', 1);
});

it('open comments of an older copy stay visible from the newer one; resolved ones of the older copy do not', function (): void {
    $w = pl51cWorld();
    $c = pl51cConcept($w);
    $old = pl51cPost($w, 'On copy one')->json('data.thread.id');
    $done = pl51cPost($w, 'Fixed already')->json('data.thread.id');
    $w['anna']->post("waves/{$w['wave']->ulid}/comments/{$done}/resolve", ['request_id' => (string) Str::uuid()])->assertOk();

    $concept = WaveConcept::query()->where('ulid', $c['id'])->firstOrFail();
    app(ClientAnswerService::class)->sendNewConceptVersion($w['brand'], $w['wave'], $concept->ulid, $w['manager']);
    // The copy only changes when the concept changed: edit it first, then send.
    DB::table('wave_concepts')->where('id', $concept->id)->update(['hook' => 'A new hook']);
    app(ClientAnswerService::class)->sendNewConceptVersion($w['brand'], $w['wave'], $concept->ulid, $w['manager']);

    $list = $w['anna']->get("waves/{$w['wave']->ulid}/comments?kind=concept&market={$w['sk']}&concept={$c['id']}")->assertOk();
    $ids = array_column($list->json('data.threads'), 'id');
    expect($ids)->toBe([$old])->and($list->json('data.threads.0.on_older'))->toBeTrue()->and($list->json('data.threads.0.written_on'))->toBe(1)
        ->and($list->json('data.counts'))->toBe(['open' => 1, 'resolved' => 0]);
    $new = pl51cPost($w, 'On copy two')->assertCreated();
    expect($new->json('data.thread.written_on'))->toBe(2)->and($new->json('data.thread.on_older'))->toBeFalse();
});

it('comments on a creator, a section and a script line carry their anchors', function (): void {
    $w = pl51cWorld();
    $wv = $w['wave']->ulid;
    $creators = PortalJson::rows($w['anna']->get("waves/{$wv}/markets/{$w['sk']}/creators"));
    $withScript = collect($creators)->first(fn (array $c): bool => ($c['scripts'] ?? []) !== []) ?? throw new RuntimeException('No creator has a script.');
    $script = $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/creators/{$withScript['id']}/scripts/{$withScript['scripts'][0]['id']}")->assertOk()->json('data');

    $c = $w['anna']->post("waves/{$wv}/comments", ['kind' => 'creator', 'market' => $w['sk'], 'creator' => $creators[0]['id'], 'body' => 'Nice', 'request_id' => (string) Str::uuid()])->assertCreated();
    expect($c->json('data.thread.anchor.kind'))->toBe('creator');
    $s = $w['anna']->post("waves/{$wv}/comments", ['kind' => 'section', 'section' => 'usps', 'body' => 'USP two?', 'request_id' => (string) Str::uuid()])->assertCreated();
    expect($s->json('data.thread.anchor.kind'))->toBe('section');
    $sp = $w['anna']->post("waves/{$wv}/comments", ['kind' => 'script', 'market' => $w['sk'], 'creator' => $withScript['id'], 'script' => $withScript['scripts'][0]['id'], 'body' => 'Whole script', 'request_id' => (string) Str::uuid()])->assertCreated();
    expect($sp->json('data.thread.anchor.kind'))->toBe('script')->and($sp->json('data.thread.written_on'))->toBe($script['version']);
    // A line that does not exist is a miss.
    $w['anna']->post("waves/{$wv}/comments", ['kind' => 'script_line', 'market' => $w['sk'], 'creator' => $withScript['id'], 'script' => $withScript['scripts'][0]['id'], 'block_kind' => 'line', 'block_ref' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'body' => 'x', 'request_id' => (string) Str::uuid()])->assertNotFound();
    // The refs the portal payload itself gives (R1): a hook and a line take a comment; a ref used as the wrong kind, or against a
    // script that is not this wave's, is the same fixed 404.
    $base = ['market' => $w['sk'], 'creator' => $withScript['id'], 'script' => $withScript['scripts'][0]['id']];
    $hook = $w['anna']->post("waves/{$wv}/comments", ['kind' => 'script_line', 'block_kind' => 'hook', 'block_ref' => $script['hooks'][0]['ref'], 'body' => 'On a hook', 'request_id' => (string) Str::uuid()] + $base)->assertCreated();
    $line = $w['anna']->post("waves/{$wv}/comments", ['kind' => 'script_line', 'block_kind' => 'line', 'block_ref' => $script['lines'][0]['ref'], 'body' => 'On a line', 'request_id' => (string) Str::uuid()] + $base)->assertCreated();
    expect($hook->json('data.thread.anchor.block_ref'))->toBe($script['hooks'][0]['ref'])->and($line->json('data.thread.anchor.block_kind'))->toBe('line');
    // A box on one hook lists that hook's threads only; the script's own list has them all.
    $q = http_build_query(['kind' => 'script_line', 'block_kind' => 'hook', 'block_ref' => $script['hooks'][0]['ref']] + $base);
    $one = $w['anna']->get("waves/{$wv}/comments?{$q}")->assertOk();
    $all = $w['anna']->get("waves/{$wv}/comments?".http_build_query(['kind' => 'script'] + $base))->assertOk();
    expect(array_column($one->json('data.threads'), 'id'))->toBe([$hook->json('data.thread.id')])->and($one->json('data.counts'))->toBe(['open' => 1, 'resolved' => 0])
        ->and(count($all->json('data.threads')))->toBeGreaterThanOrEqual(3);
    $fixed = '{"errors":[{"status":"404","code":"not_found","title":"Not found."}]}';
    $wrongKind = $w['anna']->post("waves/{$wv}/comments", ['kind' => 'script_line', 'block_kind' => 'line', 'block_ref' => $script['hooks'][0]['ref'], 'body' => 'x', 'request_id' => (string) Str::uuid()] + $base);
    $otherScript = $w['anna']->post("waves/{$wv}/comments", ['kind' => 'script_line', 'block_kind' => 'hook', 'block_ref' => $script['hooks'][0]['ref'], 'body' => 'x', 'request_id' => (string) Str::uuid(), 'script' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'] + $base);
    expect([$wrongKind->getStatusCode(), $wrongKind->getContent()])->toBe([404, $fixed])->and([$otherScript->getStatusCode(), $otherScript->getContent()])->toBe([404, $fixed]);
});

it('agency side: every role comments and replies, the author edits, only an admin removes the text of one comment', function (): void {
    $w = pl51cWorld();
    $c = pl51cConcept($w);
    $spec = ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id']];
    $made = pl51cAgency($w, 'POST', '', $spec + ['body' => 'Agency side'], 'staff')->assertCreated();
    $id = $made->json('data.comment_id');
    expect($made->json('data.thread.comments.0.mine'))->toBeTrue();

    pl51cAgency($w, 'PATCH', "/{$id}", ['body' => 'Agency side, edited'], 'manager')->assertNotFound();
    pl51cAgency($w, 'PATCH', "/{$id}", ['body' => 'Agency side, edited'], 'staff')->assertOk();
    pl51cAgency($w, 'POST', "/{$id}/remove-text", [], 'manager')->assertForbidden();
    pl51cAgency($w, 'POST', "/{$id}/remove-text", [], 'staff')->assertForbidden();
    $r = pl51cAgency($w, 'POST', "/{$id}/remove-text", [], 'admin')->assertOk();
    expect($r->json('data.thread.comments.0.state'))->toBe('removed_by_agency')->and($r->json('data.thread.comments.0.body'))->toBeNull();
    // The client sees the state word and no text.
    $seen = $w['anna']->get("waves/{$w['wave']->ulid}/comments?kind=concept&market={$w['sk']}&concept={$c['id']}")->json('data.threads.0.comments.0');
    expect($seen['state'])->toBe('removed_by_agency')->and($seen['body'])->toBeNull();
    // The list for the agency has the counts.
    $list = pl51cAgency($w, 'GET', '?'.http_build_query($spec), [], 'staff')->assertOk();
    expect($list->json('data.counts'))->toBe(['open' => 1, 'resolved' => 0]);
});

it('the reason given with "Request changes" is the first comment of the thread, and is there for the client to read', function (): void {
    $w = pl51cWorld();
    $c = pl51cConcept($w);
    $w['anna']->post("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts/{$c['id']}/answer", ['status' => 'changes_requested', 'copy' => 1, 'reason' => 'Too long', 'request_id' => (string) Str::uuid()])->assertOk();
    $list = $w['anna']->get("waves/{$w['wave']->ulid}/comments?kind=concept&market={$w['sk']}&concept={$c['id']}")->assertOk();
    expect($list->json('data.threads.0.comments.0'))->toMatchArray(['body' => 'Too long', 'is_reason' => true, 'mine' => true]);
    // A follow-up goes into the same thread as a reply, not as a second root.
    $root = $list->json('data.threads.0.id');
    $w['anna']->post("waves/{$w['wave']->ulid}/comments/{$root}/replies", ['body' => 'Also the title', 'request_id' => (string) Str::uuid()])->assertCreated();
    expect(WaveClientComment::query()->whereNull('parent_id')->count())->toBe(1)->and(WaveClientComment::query()->count())->toBe(2);
});

it('new since the last visit: the list says when the person last read, and flags what the agency wrote after', function (): void {
    $w = pl51cWorld();
    $c = pl51cConcept($w);
    $root = pl51cPost($w)->json('data.thread.id');
    pl51cAgency($w, 'POST', "/{$root}/replies", ['body' => 'Agency answer'], 'manager')->assertCreated();
    $past = now()->subDay();
    DB::table('wave_client_comments')->update(['created_at' => $past->copy()->subHour()]);
    DB::table('wave_client_comments')->where('author_kind', 'agency')->update(['created_at' => now()->subMinutes(5)]);
    DB::table('client_section_views')->update(['last_seen_at' => $past]);

    $list = $w['anna']->get("waves/{$w['wave']->ulid}/comments?kind=concept&market={$w['sk']}&concept={$c['id']}")->assertOk();
    expect($list->json('data.since'))->not->toBeNull()
        ->and($list->json('data.threads.0.comments.0.new'))->toBeFalse()->and($list->json('data.threads.0.comments.1.new'))->toBeTrue();
});

it('a comment id of another wave or of a thread that is no longer shared is the one 404', function (): void {
    $w = pl51cWorld();
    $root = pl51cPost($w)->json('data.thread.id');
    $w['anna']->post("waves/{$w['wave']->ulid}/comments/{$root}/replies", ['body' => 'ok', 'request_id' => (string) Str::uuid()])->assertCreated();
    DB::table('wave_client_concepts')->delete();
    $r = $w['anna']->post("waves/{$w['wave']->ulid}/comments/{$root}/replies", ['body' => 'late', 'request_id' => (string) Str::uuid()]);
    expect([$r->getStatusCode(), $r->getContent()])->toBe([404, '{"errors":[{"status":"404","code":"not_found","title":"Not found."}]}']);
    $w['anna']->post("waves/{$w['wave']->ulid}/comments/01ARZ3NDEKTSV4RRFFQ69G5FAV/resolve", ['request_id' => (string) Str::uuid()])->assertNotFound();
});

it('a comment on a picture takes the picture id the reads give, for a concept and for a script, and lists on that picture only', function (): void {
    $w = pl51cWorld();
    $wv = $w['wave']->ulid;
    $concepts = PortalJson::rows($w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts"));
    $withPicture = collect($concepts)->first(fn (array $c): bool => ($c['images'] ?? []) !== []) ?? throw new RuntimeException('No concept has a picture.');
    $spec = ['kind' => 'picture', 'market' => $w['sk'], 'concept' => $withPicture['id'], 'picture_kind' => 'concept', 'picture_ref' => $withPicture['images'][0]['id']];
    $made = $w['anna']->post("waves/{$wv}/comments", $spec + ['body' => 'On a picture', 'request_id' => (string) Str::uuid()])->assertCreated();
    expect($made->json('data.thread.anchor.kind'))->toBe('picture')->and($made->json('data.thread.anchor.picture_ref'))->toBe($withPicture['images'][0]['id']);
    $list = $w['anna']->get("waves/{$wv}/comments?".http_build_query($spec))->assertOk();
    expect(array_column($list->json('data.threads'), 'id'))->toBe([$made->json('data.thread.id')]);
});
