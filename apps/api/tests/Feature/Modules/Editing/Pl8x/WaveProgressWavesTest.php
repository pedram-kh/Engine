<?php

declare(strict_types=1);

use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersion;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Models\WaveScriptHookText;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptVersionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;
use Tests\Support\Pl8xFixtures as X;
use Tests\Support\ScriptFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-8X (pl-8x-plan.md §2, §R; inventory §4): the wave Progress view of REAL waves, every state reached by the product's own calls.
| The line reads: Strategy, Scripts, Filming, Footage, Editing, Agency review, Client review, Approved. D done, P in progress, - not
| started, the amber step in brackets.
*/

beforeEach(function (): void {
    Mail::fake();
});

/** Send the script again with other words on its hooks, client-approved, and let the editing job follow it ("Send update"). */
function pl8xNewScript(array $c, ?callable $edit = null): void
{
    if ($edit === null) {
        Pl62Fixtures::newApprovedVersion($c, $c['script'], 'A better hook');
    } else {
        $edit();
        $version = app(ScriptVersionService::class)->send($c['brand'], $c['wave'], $c['admin'], $c['script']->ulid);
        app(ClientAnswerService::class)->script($c['brand'], $c['wave'], $c['script']->ulid, $version->number, 'approved', ClientActor::agency($c['admin'], 'Yes by phone.'), 'Yes by phone.');
    }
    F::as($c['admin'])->postJson(Pl62Fixtures::url($c, $c['slot'], '/update'))->assertOk();
}

it('a wave with no rounds: every ad approved by the agency, nothing with the client: Client review is amber and the approved ads wait to be sent', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    $r = X::progress($w)->assertOk();

    expect(X::line($r))->toBe('DDDDDD[-]-');
    expect(X::step($r, 'strategy'))->toMatchArray(['done' => 5, 'total' => 5]);
    expect(X::step($r, 'scripts'))->toMatchArray(['done' => 1, 'total' => 1]);
    expect(X::step($r, 'filming'))->toMatchArray(['done' => 1, 'total' => 1]);
    expect(X::step($r, 'editing'))->toMatchArray(['done' => 1, 'total' => 1, 'lines' => []]);   // the creator, not the three ads (R.X.15)
    expect(X::step($r, 'agency_review'))->toMatchArray(['done' => 1, 'total' => 1, 'lines' => []]);
    expect(X::step($r, 'approved'))->toMatchArray(['done' => 0, 'total' => 1]);
    expect($r->json('data.rounds'))->toBe([]);
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'send_to_client', 'n' => 3, 'allowed' => true, 'target' => ['page' => 'deliverables', 'id' => null, 'market' => null]]);
});

it('an agency round: open with the editor, then with the agency, then closed; the second round is another curve', function (): void {
    $w = R::inReview();
    P::allFlags();
    X::finishStrategy($w);

    X::sendBack($w, [0, 1]);
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('DDDDD[P]--');   // sent back by the agency: Editing stays done, Agency review is amber
    expect(X::rounds($r))->toBe(['agency 1 open:editor_works']);
    expect(X::events($r, 0))->toBe(['agency_sent_back']);
    expect($r->json('data.rounds.0.parts.0.events.0.n'))->toBe(2);
    expect($r->json('data.rounds.0.parts.0.todo'))->toBe(['agency_reviews']);
    expect($r->json('data.rounds.0.parts.0.creators'))->toBe([$w['creator']->display_name]);
    expect(X::step($r, 'editing')['lines'])->toBe([['code' => 'ads_back', 'n' => 2]]);
    expect(X::step($r, 'agency_review'))->toMatchArray(['done' => 0, 'total' => 1]);
    // The third ad still waits for the agency's decision, so that is what comes next.
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'review_ads', 'n' => 1, 'creator' => $w['creator']->display_name, 'target' => ['page' => 'review', 'id' => $w['job']->ulid, 'market' => null]]);

    R::approve($w, $w['ads'][2], X::current($w['ads'][2]))->assertOk();
    $r = X::progress($w)->assertOk();
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'editor_fixes', 'n' => 2]);   // nothing for the agency: the editor's turn

    X::fix($w, resubmit: false);
    expect(X::step(X::progress($w), 'editing')['lines'])->toBe([['code' => 'ads_back', 'n' => 2]]);   // uploaded, not resubmitted: still there
    R::resubmit($w)->assertOk();
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['agency 1 open:agency_reviews']);
    expect(X::events($r, 0))->toBe(['agency_sent_back', 'editor_uploaded']);
    expect(X::step($r, 'editing')['lines'])->toBe([]);

    // One approved, the other sent back again: round 1 is over, round 2 is open.
    R::approve($w, $w['ads'][0], X::current($w['ads'][0]))->assertOk();
    X::sendBack($w, [1]);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['agency 1 closed', 'agency 2 open:editor_works']);
    expect(X::events($r, 0))->toBe(['agency_sent_back', 'editor_uploaded', 'agency_approved', 'agency_sent_again']);
    expect([$r->json('data.rounds.0.parts.0.events.2.n'), $r->json('data.rounds.0.parts.0.events.3.n')])->toBe([1, 1]);

    X::fix($w);
    R::approveAll($w);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['agency 1 closed', 'agency 2 closed'])->and(X::line($r))->toBe('DDDDDD[-]-');
});

it('a client round: the feedback waits, the editor works, the new version waits, send again, closed; a second one; then everything approved', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    $batch = (string) P::send($w, 'Spring ads')->assertCreated()->json('data.id');
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('DDDDDD[P]-');
    expect(X::step($r, 'client_review')['lines'])->toBe([['code' => 'with_client', 'n' => 3]]);
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'client_reviews', 'n' => 3, 'batch' => 'Spring ads', 'target' => ['page' => 'batch', 'id' => $batch, 'market' => null]]);

    $sub = X::clientAnswers($w, $batch, [0]);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['client 1 open:send_to_editor']);
    expect(X::events($r, 0))->toBe(['client_reviewed']);
    expect($r->json('data.rounds.0.parts.0.events.0'))->toMatchArray(['n' => 1, 'approved' => 2, 'sending' => 1]);
    expect($r->json('data.rounds.0.parts.0.todo'))->toBe(['editor_works', 'agency_reviews', 'send_again']);
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'send_to_editor', 'n' => 1, 'batch' => 'Spring ads']);
    expect(X::step($r, 'approved'))->toMatchArray(['state' => 'in_progress', 'done' => 0, 'total' => 1, 'current' => false]);   // two of the creator's three ads

    P::sendToEditor($w, $sub)->assertOk();
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('DDDDDD[P]P');   // the ad belongs to the client's round: Editing and Agency review stay done
    expect(X::step($r, 'agency_review'))->toMatchArray(['done' => 1, 'total' => 1]);
    expect(X::step($r, 'editing')['lines'])->toBe([['code' => 'ads_back', 'n' => 1]]);
    expect(X::rounds($r))->toBe(['client 1 open:editor_works']);
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'editor_fixes_client', 'n' => 1, 'batch' => 'Spring ads']);

    X::fix($w);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['client 1 open:agency_reviews'])->and(X::events($r, 0))->toBe(['client_reviewed', 'sent_to_editor', 'editor_uploaded']);
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'review_client_fixes', 'n' => 1, 'batch' => 'Spring ads']);

    R::approveAll($w);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['client 1 open:send_again'])->and($r->json('data.rounds.0.parts.0.todo'))->toBe([]);
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'send_again', 'batch' => 'Spring ads']);

    P::sendAgain($w, $batch)->assertOk();
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['client 1 closed']);
    expect(X::events($r, 0))->toBe(['client_reviewed', 'sent_to_editor', 'editor_uploaded', 'agency_approved_fixes', 'sent_again']);
    expect($r->json('data.rounds.0.parts.0.events.4.sending'))->toBe(2)->and($r->json('data.rounds.0.parts.0.events.4.at'))->not->toBeNull();
    expect(X::step($r, 'client_review')['lines'])->toBe([['code' => 'with_client', 'n' => 1]]);

    X::clientRound($w, $batch);
    expect(X::rounds(X::progress($w)))->toBe(['client 1 closed', 'client 2 closed']);

    X::clientAnswers($w, $batch);   // a sending approved whole makes no curve
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('DDDDDDDD')->and(X::rounds($r))->toBe(['client 1 closed', 'client 2 closed']);
    expect($r->json('data.next'))->toBe(['main' => ['code' => 'all_approved', 'step' => null, 'n' => 0, 'creator' => null, 'batch' => null, 'allowed' => true, 'target' => null], 'also' => []]);
});

it('an agency round inside a client round: both are open, the ad leaves the agency\'s count and Agency review turns amber', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    P::sendToEditor($w, X::clientAnswers($w, $batch, [0]))->assertOk();
    X::fix($w);
    X::sendBack($w, [0]);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['agency 1 open:editor_works', 'client 1 open:editor_works']);
    expect(X::step($r, 'agency_review'))->toMatchArray(['done' => 0, 'total' => 1]);
    expect(X::line($r))->toBe('DDDDD[P]PP');

    X::fix($w);
    R::approveAll($w);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['agency 1 closed', 'client 1 open:send_again'])->and(X::line($r))->toBe('DDDDDD[P]P');
});

it('two creators in round 1, one closed and one open: one curve, open, with a story per creator', function (): void {
    $w = P::approved();
    $b = X::creator($w, 'Vera Second', 'review');
    X::agencyRound($b);
    $c = X::creator($w, 'Otis Third', 'review');
    X::sendBack($c);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['agency 1 open:editor_works']);
    expect($r->json('data.rounds.0.parts.0'))->toMatchArray(['creators' => ['Vera Second'], 'state' => 'closed', 'waiting' => null]);
    expect($r->json('data.rounds.0.parts.1'))->toMatchArray(['creators' => ['Otis Third'], 'state' => 'open', 'waiting' => 'editor_works']);
});

it('hook words changed after approval (R8): no curve; Agency review turns amber and says so; approving them again clears the line', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    pl8xNewScript($w);
    $r = X::progress($w)->assertOk();
    expect($r->json('data.rounds'))->toBe([]);
    expect(X::step($r, 'agency_review'))->toMatchArray(['state' => 'in_progress', 'done' => 0, 'total' => 1, 'lines' => [['code' => 'hook_words', 'n' => 3]]]);
    // The same change put the clips back to review, so the earliest step with work is Footage, and it says why.
    expect(X::line($r))->toBe('DDD[P]DP--');
    expect(X::step($r, 'footage'))->toMatchArray(['done' => 0, 'total' => 1, 'held' => [['code' => 'footage_again', 'n' => 1, 'names' => [$w['creator']->display_name]]], 'lines' => []]);
    F::approveAll($w);
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('DDDDD[P]--')->and(X::step($r, 'footage')['held'])->toBe([]);
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'review_ads', 'n' => 3]);

    R::approveAll($w);
    $r = X::progress($w)->assertOk();
    expect(X::step($r, 'agency_review'))->toMatchArray(['state' => 'done', 'lines' => []])->and($r->json('data.rounds'))->toBe([]);
});

it('a new hook after approval (R8): the editor has an ad to make, with no curve; a curve comes only when the agency sends an ad back', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    pl8xNewScript($w, function () use ($w): void {
        $hook = WaveScriptHook::factory()->create(['script_id' => $w['script']->id, 'position' => 3]);
        ScriptFixtures::text($hook, 'audio', 'A fourth hook');
    });
    expect(DB::table('editing_rounds')->where('reason', 'script_changed')->count())->toBe(1);   // control: the product did open a round
    $r = X::progress($w)->assertOk();
    expect($r->json('data.rounds'))->toBe([]);
    expect(X::step($r, 'editing'))->toMatchArray(['state' => 'done', 'done' => 1, 'total' => 1, 'lines' => [['code' => 'ads_to_make', 'n' => 1]]]);
    // The new hook has no clip yet, so the creator films again: Footage is the earliest step with work.
    expect(X::line($r))->toBe('DDD[P]DP--')->and(array_column(X::step($r, 'footage')['held'], 'n', 'code'))->toBe(['refilming' => 1]);
    expect(X::step($r, 'agency_review'))->toMatchArray(['state' => 'in_progress', 'done' => 0, 'total' => 1]);

    X::fix($w);
    $new = EditingAd::query()->withoutGlobalScopes()->where('job_id', $w['job']->id)->where('state', 'in_review')->sole()->ulid;
    X::sendBack(['ads' => [$new]] + $w, [0]);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['agency 1 open:editor_works']);
    expect(X::step($r, 'editing')['lines'])->toBe([['code' => 'ads_back', 'n' => 1]]);
});

it('a retired ad counts nowhere, and a client round whose only changed ad left the script is closed', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    $batch = (string) P::send($w)->assertCreated()->json('data.id');
    X::clientAnswers($w, $batch, [2]);
    expect(X::rounds(X::progress($w)))->toBe(['client 1 open:send_to_editor']);   // control
    pl8xNewScript($w, function () use ($w): void {
        $last = ScriptFixtures::hooksOf($w['script'])[2];
        WaveScriptHookText::query()->where('hook_id', $last->id)->delete();
        WaveScriptHook::query()->whereKey($last->id)->delete();
    });
    expect(EditingAd::query()->withoutGlobalScopes()->where('job_id', $w['job']->id)->where('state', 'retired')->count())->toBe(1);
    $r = X::progress($w)->assertOk();
    expect(X::step($r, 'client_review'))->toMatchArray(['done' => 1, 'total' => 1, 'state' => 'done']);   // with the retired ad it would be 0 of 1
    expect(X::rounds($r))->toBe(['client 1 closed'])->and(X::line($r))->toBe('DDDDDDDD');
});

it('several batches at different points, and a withdrawn one that counts for nothing', function (): void {
    $w = P::approved();
    $b = X::creator($w, 'Vera Second');
    $c = X::creator($w, 'Otis Third');
    $one = (string) P::send($w, 'One', [$w['job']->ulid])->assertCreated()->json('data.id');
    P::send($w, 'Two', [$b['job']->ulid])->assertCreated();
    $three = (string) P::send($w, 'Three', [$c['job']->ulid])->assertCreated()->json('data.id');
    X::clientAnswers($w, $one, [1]);
    $r = X::progress($w)->assertOk();
    expect(X::step($r, 'client_review')['lines'])->toBe([['code' => 'with_client', 'n' => 6]]);   // control: Two and Three
    F::as($w['manager'])->postJson(P::batchUrl($w, $three, '/withdraw'))->assertOk();

    $r = X::progress($w)->assertOk();
    expect(X::step($r, 'client_review'))->toMatchArray(['done' => 0, 'total' => 3, 'lines' => [['code' => 'with_client', 'n' => 3]]]);
    expect(array_column(X::step($r, 'client_review')['held'], 'n', 'code'))->toBe(['client_open' => 2, 'not_sent' => 1]);   // Otis's batch was withdrawn
    expect(X::rounds($r))->toBe(['client 1 open:send_to_editor']);
    expect($r->json('data.rounds.0.parts'))->toHaveCount(1)->and($r->json('data.rounds.0.parts.0.batch'))->toBe('One');
    // Closest to the end first: the feedback, then the ads of the withdrawn batch, free to send again.
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'send_to_editor', 'batch' => 'One']);
    expect($r->json('data.next.also.0'))->toMatchArray(['code' => 'send_to_client', 'n' => 3]);
});

it('creators at different steps: amber is the earliest, the later steps keep their counts; one added late moves it back and the line names them (R2, R.X.15)', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    expect(X::line(X::progress($w)))->toBe('DDDDDD[-]-');   // control: before anyone was added
    X::creator($w, 'Fay Footage', 'footage');
    X::creator($w, 'Sue Submitted', 'submitted');
    X::creator($w, 'Bo Briefed', 'briefed');
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('DD[P]PPP--');
    expect(X::step($r, 'filming'))->toMatchArray(['done' => 3, 'total' => 4, 'held' => [['code' => 'filming', 'n' => 1, 'names' => ['Bo Briefed']]]]);
    expect(X::step($r, 'footage'))->toMatchArray(['done' => 2, 'total' => 4, 'held' => [['code' => 'footage_review', 'n' => 1, 'names' => ['Sue Submitted']]]]);
    expect(X::step($r, 'editing'))->toMatchArray(['done' => 1, 'total' => 4, 'held' => [['code' => 'ads_open', 'n' => 1, 'names' => ['Fay Footage']]]]);
    expect(X::step($r, 'agency_review'))->toMatchArray(['done' => 1, 'total' => 4, 'held' => []]);
    // R.X.17: the amber step is Filming, so the bar leads with it; the rest waits below.
    expect([$r->json('data.next.main.code'), $r->json('data.next.main.creator')])->toBe(['creators_film', 'Bo Briefed']);
    expect(array_column($r->json('data.next.also'), 'code'))->toBe(['send_to_client', 'assign_editor', 'review_footage']);

    X::creator($w, 'Late Lou', 'added');
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('[P]PPPPP--');
    expect(X::step($r, 'strategy'))->toMatchArray(['done' => 4, 'total' => 5, 'held' => [['code' => 'not_agreed', 'n' => 1, 'names' => ['Late Lou']]]]);
    expect(X::step($r, 'scripts'))->toMatchArray(['done' => 4, 'total' => 5, 'held' => []]);   // told once, at the step Lou is at
    expect($r->json('data.next.main.code'))->toBe('open_creators');
});

it('a creator who declined, was not selected or was taken off the wave is in no count, and Scripts can be done without them', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    $no = X::creator($w, 'Nora No', 'added');
    $dec = X::creator($w, 'Dee Declined', 'briefed');
    $gone = X::creator($w, 'Gus Gone', 'added');
    expect(X::step(X::progress($w), 'filming')['total'])->toBe(4);   // control: all four count
    F::as($w['admin'])->postJson(CreatorFixtures::url($w, "{$no['slot']->ulid}/not-selected"), ['confirm' => true])->assertSuccessful();
    $dec['brief']->forceFill(['declined_at' => now(), 'decline_reason' => 'No time.'])->save();
    F::as($w['admin'])->deleteJson(CreatorFixtures::url($w, $gone['slot']->ulid))->assertSuccessful();
    $r = X::progress($w)->assertOk();
    expect(X::step($r, 'filming')['total'])->toBe(1)->and(X::step($r, 'scripts'))->toMatchArray(['state' => 'done', 'done' => 1, 'total' => 1, 'lines' => []]);
    foreach (['Nora No', 'Dee Declined', 'Gus Gone'] as $name) {
        expect(str_contains((string) $r->getContent(), $name))->toBeFalse($name);
    }
});

it('a job whose script left the brief is in no count', function (): void {
    $w = P::approved();
    $b = X::creator($w, 'Vera Second');
    expect(X::step(X::progress($w), 'editing'))->toMatchArray(['done' => 2, 'total' => 2]);   // control: both jobs count
    $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($b['brief']->id)->firstOrFail();
    $version = HandoffBriefVersion::query()->where('brief_id', $brief->id)->where('number', $brief->current_version)->firstOrFail();
    HandoffBriefVersionScript::query()->where('version_id', $version->id)->delete();
    $submission = FootageSubmission::query()->where('brief_id', $brief->id)->sole();
    DB::transaction(fn () => EditingJobs::follow($brief, $submission, EditingJobs::CAUSE_UPDATE, null));
    expect(F::fresh($b['job'])->script_removed_at)->not->toBeNull();   // control: the product took the job out
    $r = X::progress($w)->assertOk();
    expect(X::step($r, 'editing'))->toMatchArray(['done' => 1, 'total' => 2, 'held' => [['code' => 'no_ads', 'n' => 1, 'names' => ['Vera Second']]]]);
    expect(X::step($r, 'agency_review'))->toMatchArray(['done' => 1, 'total' => 2]);
});

it('a creator asked to film again: Filming stays done, Footage is amber and says so', function (): void {
    $w = P::approved();
    X::finishStrategy($w);
    $s = X::creator($w, 'Sue Submitted', 'submitted');
    expect(X::progress($w)->json('data.next.main'))->toBe(['code' => 'review_footage', 'step' => 'footage', 'n' => 1, 'creator' => 'Sue Submitted', 'batch' => null, 'allowed' => true, 'target' => ['page' => 'creators', 'id' => null, 'market' => 'SK']]);
    DB::table('footage_submissions')->where('brief_id', $s['brief']->id)->update(['state' => 'refilm_asked']);
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('DDD[P]PP--');
    expect(X::step($r, 'footage'))->toMatchArray(['done' => 1, 'total' => 2, 'held' => [['code' => 'refilming', 'n' => 1, 'names' => ['Sue Submitted']]]]);
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'creators_film', 'step' => 'footage', 'creator' => 'Sue Submitted']);
});

it('more than five rounds are all answered, in order, with the moment each opened (the screen folds them)', function (): void {
    $w = R::inReview();
    P::allFlags();
    foreach (range(1, 5) as $i) {
        X::sendBack($w);
        X::fix($w);
    }
    X::sendBack($w);
    $r = X::progress($w)->assertOk();
    expect(X::rounds($r))->toBe(['agency 1 closed', 'agency 2 closed', 'agency 3 closed', 'agency 4 closed', 'agency 5 closed', 'agency 6 open:editor_works']);
    expect(P::rows($r->json('data.rounds'))->pluck('opened_at')->filter()->count())->toBe(6);
});

it('R13: a wave whose strategy was never marked: Progress is where the ads are, and at the end every ad is approved', function (): void {
    $w = P::approved();
    $r = X::progress($w)->assertOk();
    $strategy = X::step($r, 'strategy');
    expect($strategy['state'])->toBe('done')->and($strategy['done'])->toBeLessThan(5);   // control: parts ARE unfinished
    expect($strategy['lines'])->toBe([['code' => 'parts_unmarked', 'n' => 5 - $strategy['done']]]);
    expect(X::line($r))->toBe('DDDDDD[-]-');
    $batch = (string) P::send($w, 'All good')->assertCreated()->json('data.id');
    X::clientAnswers($w, $batch, []);
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('DDDDDDDD');
    expect($r->json('data.next.main.code'))->toBe('all_approved')->and($r->json('data.next.also'))->toBe([]);
});

it('a wave just created, and one with no campaign: Strategy is amber, nothing else started, and the bar opens the strategy', function (): void {
    $w = CreatorFixtures::world(linked: false);
    P::allFlags();
    $r = X::progress($w)->assertOk();
    expect(X::line($r))->toBe('[-]-------');
    expect($r->json('data.next.main'))->toMatchArray(['code' => 'open_strategy', 'target' => ['page' => 'strategy', 'id' => null, 'market' => null]]);
    expect(X::step($r, 'filming'))->toMatchArray(['done' => 0, 'total' => 0]);
});
