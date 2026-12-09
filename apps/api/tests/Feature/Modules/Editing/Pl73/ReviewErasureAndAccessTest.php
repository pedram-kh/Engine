<?php

declare(strict_types=1);

use App\Modules\Agencies\Services\MemberRemoval;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Subject\SubjectNotErasable;
use App\Modules\Erasure\Subject\SubjectSet;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl61Current;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.3 steps h and i (refusals): erasure of an agency reviewer, an editor and a creator, each tested (comments and decisions by an
 * erased or deleted person are KEPT, the author shown as "a former team member" (null); the ads stay; nothing goes to Jordan); and the
 * role and tenancy refusals of every new route, each with a positive control: a creator, a client person, another agency, a removed
 * member. The PL-8 columns (a client person as author, decider or opener) stay empty.
 */

/** @return array<string, string> a fingerprint of the three PL-7.3 tables and the ads */
function pl73Rows(): array
{
    $out = [];
    foreach (['editing_rounds', 'editing_ad_decisions', 'editing_comments', 'editing_ads'] as $t) {
        $out[$t] = md5((string) json_encode(DB::table($t)->orderBy('id')->get()));
    }
    // The versions without the columns PL-7.2 scrubs when the job's creator is erased (the file name and its modified time).
    $out['editing_ad_versions'] = md5((string) json_encode(DB::table('editing_ad_versions')->orderBy('id')->get()
        ->map(static fn (object $r): array => array_diff_key((array) $r, ['original_filename' => 1, 'file_last_modified' => 1, 'updated_at' => 1]))));

    return $out;
}

/**
 * Every PL-7.3 call on a job in its round: a comment, a sent-back ad and its version.
 *
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function pl73Calls(array $w, string $comment): array
{
    [$ad, $v] = [$w['ads'][1], $w['versions'][1]];

    return [
        'review' => ['GET', F::jobUrl($w, $w['job'], '/review'), []],
        'revisions' => ['GET', F::jobUrl($w, $w['job'], '/revisions'), []],
        'comments' => ['GET', F::url($w, "/versions/{$v}/comments"), []],
        'comment' => ['POST', F::url($w, "/versions/{$v}/comments"), ['request_id' => 'req-access-0001', 'at_ms' => 10, 'body' => 'x']],
        'edit' => ['PATCH', F::url($w, "/comments/{$comment}"), ['body' => 'y']],
        'tick' => ['POST', F::url($w, "/comments/{$comment}/done"), []],
        'untick' => ['DELETE', F::url($w, "/comments/{$comment}/done"), []],
        'approve' => ['POST', F::url($w, "/ads/{$ad}/approve"), ['version' => $v]],
        'changes' => ['POST', F::url($w, "/ads/{$ad}/changes"), ['version' => $v, 'note' => 'n']],
        'resubmit' => ['POST', F::jobUrl($w, $w['job'], '/resubmit'), []],
        'remove' => ['DELETE', F::url($w, "/comments/{$comment}"), []],
    ];
}

/** @return TestResponse<Response> */
function pl73Call(User $u, array $call): TestResponse
{
    return F::as($u)->json($call[0], $call[1], $call[2]);
}

it('(h) an agency reviewer, an editor: not erasable by the engine (refused, no row changes); a creator: erasable', function (): void {
    $w = R::inReview();
    R::comment($w, $w['versions'][0], 100, 'Reviewer words')->assertCreated();
    R::comment($w, $w['versions'][0], 200, 'Editor words', $w['editor'])->assertCreated();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    $rows = pl73Rows();
    foreach (['editor', 'manager', 'staff', 'admin'] as $who) {
        expect(fn () => (new ErasureEngine)->run(SubjectSet::resolve($w[$who])))->toThrow(SubjectNotErasable::class);
    }
    expect(pl73Rows())->toBe($rows);
});

it('(h) a creator\'s erasure keeps every comment, decision, round, ad and version; the review still reads; her name is gone', function (): void {
    $w = R::inReview();
    R::comment($w, $w['versions'][0], 100, 'Reviewer words')->assertCreated();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    expect(R::review($w)->json('data.job.creator.name'))->toBe($w['creator']->display_name);
    $rows = pl73Rows();
    (new ErasureEngine)->run(SubjectSet::resolve($w['user']));
    expect(pl73Rows())->toBe($rows);
    $review = R::review($w)->assertOk();
    expect($review->json('data.job.creator.name'))->toBeNull()->and($review->json('data.ads.0.comments.0.body'))->toBe('Reviewer words');
});

it('(h) a reviewer\'s and an editor\'s account gone (what the foreign keys do): comments and decisions kept, shown as a former team member', function (): void {
    $w = R::inReview();
    R::comment($w, $w['versions'][0], 100, 'From the reviewer', $w['staff'])->assertCreated();
    R::comment($w, $w['versions'][0], 200, 'From the editor', $w['editor'])->assertCreated();
    R::changes($w, $w['ads'][0], $w['versions'][0], 'Note', $w['staff'])->assertOk();
    // What `nullOnDelete` does when the account goes (the user row cannot be deleted here: other tables hold it; PL-7.1's thread test
    // does the same). The foreign keys themselves are in the rehearsal's fingerprint.
    DB::table('editing_comments')->where('author_user_id', $w['staff']->id)->update(['author_user_id' => null]);
    DB::table('editing_ad_decisions')->where('decided_by_user_id', $w['staff']->id)->update(['decided_by_user_id' => null]);
    DB::table('editing_rounds')->where('opened_by_user_id', $w['staff']->id)->update(['opened_by_user_id' => null]);
    $review = R::review($w)->assertOk();
    expect($review->json('data.ads.0.comments.0.author'))->toBeNull()->and($review->json('data.ads.0.comments.0.body'))->toBe('From the reviewer')
        ->and($review->json('data.ads.0.decisions.0.decided_by'))->toBeNull()->and($review->json('data.ads.0.decisions.0.note'))->toBe('Note')
        ->and($review->json('data.round.opened_by'))->toBeNull()
        ->and($review->json('data.ads.0.comments.1.author.id'))->toBe($w['editor']->ulid);   // control: a live author is named
    expect(EditingComment::query()->withoutGlobalScopes()->count())->toBe(2)->and(EditingAdDecision::query()->withoutGlobalScopes()->count())->toBe(1);
    // the editor's account gone too: their comment stays, unnamed
    DB::table('editing_comments')->where('author_user_id', $w['editor']->id)->update(['author_user_id' => null]);
    expect(R::review($w)->assertOk()->json('data.ads.0.comments.1.author'))->toBeNull();
});

it('(i) a creator is refused every call; the right person gets through (control)', function (): void {
    $w = R::inReview();
    $comment = (string) R::comment($w, $w['versions'][1], 50)->json('data.id');
    $rows = pl73Rows();
    foreach (pl73Calls($w, $comment) as $name => $call) {
        expect(pl73Call($w['user'], $call)->status())->toBeIn([403, 404], $name);
    }
    expect(pl73Rows())->toBe($rows);
    R::review($w)->assertOk();
    R::revisions($w)->assertOk();
    R::approve($w, $w['ads'][1], $w['versions'][1])->assertOk();
});

it('(i) a client person (portal session) is refused every call as unauthenticated; the agency gets through (control)', function (): void {
    $w = R::inReview();
    $comment = (string) R::comment($w, $w['versions'][1], 50)->json('data.id');
    $person = PortalFixtures::person($w['brand'], 'Client Person', 'client.person@client.example.test', 'active');
    R::review($w)->assertOk();   // control first: a portal sign-in changes the test's default guard
    F::allFlags();
    $rows = pl73Rows();
    foreach (pl73Calls($w, $comment) as $name => $call) {
        Pl61Current::test()->actingAs($person, 'web_portal')->json($call[0], $call[1], $call[2])->assertUnauthorized();
    }
    expect(pl73Rows())->toBe($rows);
});

it('(i) an editor and an admin of another agency: 404 through their own agency by the real ulids; the owners get through (control)', function (): void {
    $a = R::inReview();
    $comment = (string) R::comment($a, $a['versions'][1], 50)->json('data.id');
    $b = F::sent();
    $rows = pl73Rows();
    foreach (['editor', 'admin'] as $who) {
        foreach (pl73Calls($a, $comment) as $name => $call) {
            $call[1] = str_replace($a['agency']->ulid, $b['agency']->ulid, $call[1]);
            pl73Call($b[$who], $call)->assertNotFound();
        }
        expect(F::as($b[$who])->getJson(F::jobUrl($a, $a['job'], '/review'))->status())->toBeIn([403, 404]);
    }
    expect(pl73Rows())->toBe($rows);
    R::review($a)->assertOk();
    R::comments($a, $a['versions'][1], $a['editor'])->assertOk();
});

it('(i) another job\'s editor is refused every call; the job\'s editor reads, comments and ticks (control)', function (): void {
    $w = R::inReview();
    $comment = (string) R::comment($w, $w['versions'][1], 50)->json('data.id');
    $rows = pl73Rows();
    foreach (pl73Calls($w, $comment) as $name => $call) {
        pl73Call($w['editor2'], $call)->assertNotFound();
    }
    expect(pl73Rows())->toBe($rows);
    R::review($w, $w['editor'])->assertOk()->assertJsonPath('data.can.decide', false);
    R::comment($w, $w['versions'][1], 60, 'ok', $w['editor'])->assertCreated();
    F::as($w['editor'])->postJson(F::url($w, "/comments/{$comment}/done"))->assertOk();
});

it('(i) a removed member is refused every call; their comments and decisions stay; a remaining member gets through (control)', function (): void {
    $w = R::inReview();
    $comment = (string) R::comment($w, $w['versions'][1], 50, 'From staff', $w['staff'])->json('data.id');
    R::approve($w, $w['ads'][0], $w['versions'][0], $w['staff'])->assertOk();
    app(MemberRemoval::class)->remove($w['agency'], $w['admin'], $w['staff'], 'Removed in a test.');
    $rows = pl73Rows();
    foreach (pl73Calls($w, $comment) as $name => $call) {
        expect(pl73Call($w['staff'], $call)->status())->toBeIn([403, 404], $name);
    }
    expect(pl73Rows())->toBe($rows);
    $review = R::review($w, $w['manager'])->assertOk();
    expect($review->json('data.ads.1.comments.0.body'))->toBe('From staff')->and($review->json('data.ads.0.state'))->toBe('approved');
});

it('the PL-8 columns stay empty: no client person opens a round, decides or comments in PL-7', function (): void {
    $w = R::inReview();
    R::comment($w, $w['versions'][0], 100)->assertCreated();
    R::changes($w, $w['ads'][0], $w['versions'][0])->assertOk();
    R::approve($w, $w['ads'][1], $w['versions'][1])->assertOk();
    expect(EditingRound::query()->withoutGlobalScopes()->whereNotNull('opened_by_client_person_id')->count())->toBe(0)
        ->and(EditingRound::query()->withoutGlobalScopes()->where('opened_by_kind', 'agency')->count())->toBe(1)
        ->and(EditingAdDecision::query()->withoutGlobalScopes()->whereNotNull('decided_by_client_person_id')->count())->toBe(0)
        ->and(EditingAdDecision::query()->withoutGlobalScopes()->where('decided_by_kind', 'agency')->count())->toBe(2)
        ->and(EditingComment::query()->withoutGlobalScopes()->whereNotNull('author_client_person_id')->count())->toBe(0)
        ->and(EditingComment::query()->withoutGlobalScopes()->where('author_kind', 'agency')->count())->toBe(1);
});
