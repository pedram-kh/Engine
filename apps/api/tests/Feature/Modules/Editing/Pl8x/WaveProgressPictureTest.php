<?php

declare(strict_types=1);

use App\Modules\Editing\Progress\WaveProgressPicture;

/*
| PL-8X (pl-8x-plan.md §2, §R): the RULES of the wave Progress view, on plain arrays with no database: every step not started, in
| progress and done with its count; the amber rule; every line of the Next bar, its order, and who may act.
|
| Each case changes ONE thing of a wave in which everything is done, so a rule that stops working shows as that one case.
*/

/**
 * A wave with one creator whose two ads the client approved: everything is done.
 *
 * @param  array<string, mixed>  $over  top-level facts to replace
 * @return array<string, mixed>
 */
function pl8xFacts(array $over = []): array
{
    return $over + [
        'client_review' => true,
        'people' => true,
        'strategy' => ['usps' => 'done', 'personas' => 'done', 'matrix' => 'done', 'concepts' => 'done', 'creators' => 'done'],
        'creators' => [pl8xCreator()],
        'jobs' => [pl8xJob()],
        'rounds' => [],
        'decisions' => [pl8xSays(1, 101, true), pl8xSays(2, 102, true)],
        'batches' => [pl8xBatch()],
    ];
}

/** @return array<string, mixed> */
function pl8xCreator(array $over = []): array
{
    return $over + ['slot' => 1, 'name' => 'Ana', 'market' => 'SK', 'agreed' => true, 'scripts' => 1, 'scripts_approved' => 1, 'scripts_with_client' => 0, 'ready_for_brief' => false, 'briefed' => true, 'footage' => 'approved'];
}

/**
 * Facts of a wave in which nothing after the strategy has started: the creators have no script.
 *
 * @param  array<string, string>  $strategy  the parts that are not done
 * @param  list<bool>  $agreed  one creator each
 * @return array<string, mixed>
 */
function pl8xEarly(array $strategy, array $agreed = [true]): array
{
    $creators = [];
    foreach ($agreed as $i => $yes) {
        $creators[] = pl8xCreator(['slot' => $i + 1, 'agreed' => $yes, 'scripts' => 0, 'scripts_approved' => 0, 'briefed' => false, 'footage' => null]);
    }

    return ['strategy' => pl8xParts($strategy), 'creators' => $creators, 'jobs' => [], 'decisions' => [], 'batches' => []];
}

/**
 * @param  array<string, string>  $over
 * @return array<string, string>
 */
function pl8xParts(array $over): array
{
    return $over + ['usps' => 'done', 'personas' => 'done', 'matrix' => 'done', 'concepts' => 'done', 'creators' => 'done'];
}

/** @return array<string, mixed> */
function pl8xJob(array $over = [], string $ads = 'approved'): array
{
    $id = $over['id'] ?? 10;

    return $over + ['id' => $id, 'ulid' => "JOB{$id}", 'slot' => 1, 'state' => 'approved', 'pool' => false, 'held' => false, 'ads' => [
        ['id' => $id * 10 + 1, 'state' => $ads, 'made' => $ads !== 'empty', 'hook_changed' => false],
        ['id' => $id * 10 + 2, 'state' => $ads, 'made' => $ads !== 'empty', 'hook_changed' => false],
    ]];
}

/** @return array<string, mixed> one decision of the agency */
function pl8xSays(int $id, int $ad, bool $approved, ?int $round = null): array
{
    return ['id' => $id, 'job' => intdiv($ad, 10), 'ad' => $ad, 'round' => $round, 'approved' => $approved, 'at' => sprintf('2026-12-01T10:%02d:00+00:00', $id)];
}

/** @return array<string, mixed> */
function pl8xBatch(array $over = [], ?string $word = 'approved'): array
{
    return $over + ['id' => 5, 'ulid' => 'BATCH5', 'name' => 'Spring', 'word' => 'approved', 'send_count' => 1, 'sendings' => [1 => '2026-12-02T10:00:00+00:00'], 'submissions' => [], 'items' => [
        ['ad' => 101, 'job' => 10, 'send' => 1, 'word' => $word], ['ad' => 102, 'job' => 10, 'send' => 1, 'word' => $word],
    ]];
}

/** @return array<string, mixed> */
function pl8xRound(array $over = []): array
{
    return $over + ['id' => 7, 'job' => 10, 'number' => 1, 'open' => true, 'reason' => 'changes_requested', 'opened_at' => '2026-12-01T11:00:00+00:00', 'resubmitted_at' => null, 'submission' => null];
}

/** @return array{steps: array<string, array<string, mixed>>, rounds: list<array<string, mixed>>, next: array<string, mixed>} */
function pl8xBuild(array $facts, bool $canManage = true): array
{
    /** @phpstan-ignore argument.type (hand-made facts of one case) */
    $p = WaveProgressPicture::build($facts, $canManage);

    return ['steps' => collect($p['steps'])->keyBy('key')->all(), 'rounds' => $p['rounds'], 'next' => $p['next']];
}

/** @return list<string> the codes of the Next bar: the main line, then the others */
function pl8xNext(array $facts): array
{
    $n = pl8xBuild($facts)['next'];

    return [$n['main']['code'], ...array_column($n['also'], 'code')];
}

it('everything done: eight done steps, no amber one, and the bar says every ad is approved', function (): void {
    $p = pl8xBuild(pl8xFacts());
    expect(array_keys($p['steps']))->toBe(['strategy', 'scripts', 'filming', 'footage', 'editing', 'agency_review', 'client_review', 'approved']);
    expect(array_unique(array_column($p['steps'], 'state')))->toBe(['done']);
    expect(array_filter(array_column($p['steps'], 'current')))->toBe([]);
    expect($p['next']['main']['code'])->toBe('all_approved')->and($p['next']['main']['target'])->toBeNull();
});

it('client ad review off: six steps, the last one Agency review, and no word about the client', function (): void {
    $p = pl8xBuild(pl8xFacts(['client_review' => false, 'people' => false, 'batches' => []]));
    expect(array_keys($p['steps']))->toBe(['strategy', 'scripts', 'filming', 'footage', 'editing', 'agency_review']);
    expect($p['next']['main']['code'])->toBe('all_passed');
});

// Rulings R.X.15: from Scripts on the count is of CREATORS, and who is at the step is told with it (`held`); `lines` are the other things.
it('each step: not started, in progress, done, with its count', function (string $step, array $over, string $state, int $done, int $total, array $lines): void {
    $s = pl8xBuild(pl8xFacts($over))['steps'][$step];
    expect([$s['state'], $s['done'], $s['total'], array_column([...$s['held'], ...$s['lines']], 'n', 'code')])->toBe([$state, $done, $total, $lines]);
})->with([
    'strategy not started' => ['strategy', pl8xEarly(array_fill_keys(['usps', 'personas', 'matrix', 'concepts', 'creators'], 'not_started'), []), 'not_started', 0, 5, []],
    'strategy in progress' => ['strategy', pl8xEarly(['personas' => 'in_progress', 'matrix' => 'not_started', 'concepts' => 'not_started', 'creators' => 'not_started'], []), 'in_progress', 1, 5, []],
    'strategy: only the creators are left, all of them' => ['strategy', pl8xEarly(['creators' => 'in_progress'], [false]), 'in_progress', 4, 5, []],
    'strategy: one creator of two is left' => ['strategy', pl8xEarly(['creators' => 'in_progress'], [true, false]), 'in_progress', 4, 5, ['not_agreed' => 1]],
    'strategy done' => ['strategy', [], 'done', 5, 5, []],

    'scripts not started' => ['scripts', ['creators' => [pl8xCreator(['scripts' => 0, 'scripts_approved' => 0])]], 'not_started', 0, 1, []],
    'scripts: one creator, one of two approved' => ['scripts', ['creators' => [pl8xCreator(['scripts' => 2])]], 'in_progress', 0, 1, []],
    'scripts: one creator has none' => ['scripts', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'scripts' => 0, 'scripts_approved' => 0])]], 'in_progress', 1, 2, ['no_script' => 1]],
    'scripts: one has none, one is not approved' => ['scripts', ['creators' => [pl8xCreator(['scripts' => 0, 'scripts_approved' => 0]), pl8xCreator(['slot' => 2, 'scripts' => 2])]], 'in_progress', 0, 2, ['no_script' => 1, 'script_open' => 1]],
    'scripts done' => ['scripts', [], 'done', 1, 1, []],

    'filming not started' => ['filming', ['creators' => [pl8xCreator(['briefed' => false, 'footage' => null])]], 'not_started', 0, 1, []],
    'filming: brief sent, nothing submitted' => ['filming', ['creators' => [pl8xCreator(['footage' => 'in_progress'])]], 'in_progress', 0, 1, []],
    'filming: one of two submitted' => ['filming', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'footage' => 'not_started'])]], 'in_progress', 1, 2, ['filming' => 1]],
    'filming: the brief is not sent to one of two' => ['filming', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'briefed' => false, 'footage' => null])]], 'in_progress', 1, 2, ['no_brief' => 1]],
    'filming done while a clip is filmed again' => ['filming', ['creators' => [pl8xCreator(['footage' => 'refilm_asked'])]], 'done', 1, 1, []],

    'footage not started' => ['footage', ['creators' => [pl8xCreator(['footage' => 'in_progress'])], 'jobs' => []], 'not_started', 0, 1, []],
    'footage submitted' => ['footage', ['creators' => [pl8xCreator(['footage' => 'submitted'])], 'jobs' => []], 'in_progress', 0, 1, []],
    'footage: one of two waits for the review' => ['footage', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'footage' => 'submitted'])]], 'in_progress', 1, 2, ['footage_review' => 1]],
    'footage filmed again' => ['footage', ['creators' => [pl8xCreator(['footage' => 'refilm_asked'])], 'jobs' => []], 'in_progress', 0, 1, ['refilming' => 1]],
    'footage to check again after a script change' => ['footage', ['creators' => [pl8xCreator(['footage' => 'submitted'])]], 'in_progress', 0, 1, ['footage_again' => 1]],
    'footage done' => ['footage', [], 'done', 1, 1, []],

    'editing not started' => ['editing', ['jobs' => [], 'decisions' => [], 'batches' => []], 'not_started', 0, 1, []],
    'editing: ads to make' => ['editing', ['jobs' => [pl8xJob(['state' => 'editing'], 'empty')], 'decisions' => [], 'batches' => []], 'in_progress', 0, 1, []],
    'editing: all made, not sent for review' => ['editing', ['jobs' => [pl8xJob(['state' => 'editing'], 'uploaded')], 'decisions' => [], 'batches' => []], 'in_progress', 0, 1, []],
    'editing: a creator has no ads yet' => ['editing', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2])]], 'in_progress', 1, 2, ['no_ads' => 1]],
    'editing: one of a creator\'s two jobs is not sent yet' => ['editing', ['jobs' => [pl8xJob(), pl8xJob(['id' => 11, 'state' => 'editing'], 'empty')]], 'in_progress', 0, 1, []],
    'editing: one creator of two has ads in the making' => ['editing', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2])], 'jobs' => [pl8xJob(), pl8xJob(['id' => 11, 'slot' => 2, 'state' => 'editing'], 'empty')]], 'in_progress', 1, 2, ['ads_open' => 1]],
    'editing done' => ['editing', [], 'done', 1, 1, []],

    'agency review not started' => ['agency_review', ['jobs' => [pl8xJob(['state' => 'editing'], 'uploaded')], 'decisions' => [], 'batches' => []], 'not_started', 0, 1, []],
    'agency review: nothing decided' => ['agency_review', ['jobs' => [pl8xJob(['state' => 'in_review'], 'in_review')], 'decisions' => [], 'batches' => []], 'in_progress', 0, 1, []],
    'agency review: all approved of the ads there are, a creator still to come' => ['agency_review', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2])]], 'in_progress', 1, 2, []],
    'agency review: one creator of two is not through' => ['agency_review', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2])], 'jobs' => [pl8xJob(), pl8xJob(['id' => 11, 'slot' => 2, 'state' => 'in_review'], 'in_review')]], 'in_progress', 1, 2, ['ads_unpassed' => 1]],
    'agency review done' => ['agency_review', [], 'done', 1, 1, []],

    'client review not started' => ['client_review', ['batches' => []], 'not_started', 0, 1, []],
    'client review: with the client' => ['client_review', ['batches' => [pl8xBatch(['word' => 'with_client'], null)]], 'in_progress', 0, 1, ['with_client' => 2]],
    'client review: the ads of a second creator were never sent' => ['client_review', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2])], 'jobs' => [pl8xJob(), pl8xJob(['id' => 11, 'slot' => 2])]], 'in_progress', 1, 2, ['not_sent' => 1]],
    'client review: one creator of two is with the client' => ['client_review', ['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2])], 'jobs' => [pl8xJob(), pl8xJob(['id' => 11, 'slot' => 2])], 'batches' => [pl8xBatch(), pl8xBatch(['id' => 6, 'word' => 'with_client', 'items' => [['ad' => 111, 'job' => 11, 'send' => 1, 'word' => null], ['ad' => 112, 'job' => 11, 'send' => 1, 'word' => null]]])]], 'in_progress', 1, 2, ['client_open' => 1, 'with_client' => 2]],
    'client review done' => ['client_review', [], 'done', 1, 1, []],

    'approved not started' => ['approved', ['batches' => []], 'not_started', 0, 1, []],
    'approved done' => ['approved', [], 'done', 1, 1, []],
]);

it('R.X.15: a creator is at ONE step, the first they have not passed; one or two are named, more are counted', function (): void {
    $noScript = ['scripts' => 0, 'scripts_approved' => 0, 'briefed' => false, 'footage' => null];
    $done = static fn (int $slot): array => pl8xCreator(['slot' => $slot, 'name' => "Done {$slot}"]);
    $held = static function (array $creators): array {
        $steps = pl8xBuild(pl8xFacts(['creators' => $creators, 'jobs' => array_map(static fn (int $i): array => pl8xJob(['id' => 10 + $i, 'slot' => $i + 1]), range(0, 4))]))['steps'];

        return array_filter(array_map(static fn (array $s): array => $s['held'], $steps));
    };
    $lola = pl8xCreator(['slot' => 6, 'name' => 'Lola'] + $noScript);
    $five = array_map($done, range(1, 5));
    // Pedram's case: 5 of 6 have an approved script, and Lola has none. She is told once, at Scripts, not again at every later step.
    $one = $held([...$five, $lola]);
    expect($one['scripts'] ?? null)->toBe([['code' => 'no_script', 'n' => 1, 'names' => ['Lola']]]);
    expect(array_keys($one))->toBe(['scripts', 'client_review']);   // at Client review stand the creators whose ads were never sent
    $s = pl8xBuild(pl8xFacts(['creators' => [...$five, $lola]]))['steps']['scripts'];
    expect([$s['done'], $s['total'], $s['state'], $s['current']])->toBe([5, 6, 'in_progress', true]);

    // Two are named, also when each is there for another reason; a third makes it a number.
    $max = pl8xCreator(['slot' => 7, 'name' => 'Max', 'scripts' => 2] + $noScript);
    expect($held([...$five, $lola, $max])['scripts'])->toBe([['code' => 'no_script', 'n' => 1, 'names' => ['Lola']], ['code' => 'script_open', 'n' => 1, 'names' => ['Max']]]);
    $kim = pl8xCreator(['slot' => 8, 'name' => 'Kim'] + $noScript);
    expect($held([...$five, $lola, $max, $kim])['scripts'])->toBe([['code' => 'no_script', 'n' => 2, 'names' => []], ['code' => 'script_open', 'n' => 1, 'names' => []]]);
    // A creator whose account is gone has no name: the screen says so in its own words.
    expect($held([...$five, ['name' => null] + $lola])['scripts'][0]['names'])->toBe([null]);
});

it('R.X.15: at no step do the creators past it and the creators at it say more than the wave has', function (): void {
    $creators = [
        pl8xCreator(), pl8xCreator(['slot' => 2, 'name' => 'Bea', 'footage' => 'submitted']), pl8xCreator(['slot' => 3, 'name' => 'Cid', 'footage' => null]),
        pl8xCreator(['slot' => 4, 'name' => 'Dov', 'footage' => null, 'briefed' => false, 'scripts_approved' => 0]),
        pl8xCreator(['slot' => 5, 'name' => 'Eli', 'agreed' => false, 'scripts' => 0, 'scripts_approved' => 0, 'footage' => null, 'briefed' => false]),
    ];
    $steps = pl8xBuild(pl8xFacts(['strategy' => pl8xParts(['creators' => 'in_progress']), 'creators' => $creators]))['steps'];
    $at = [];
    foreach ($steps as $key => $s) {
        $n = array_sum(array_column($s['held'], 'n'));
        $at[$key] = array_merge(...array_column($s['held'], 'names'));
        if ($key !== 'strategy') {
            expect($s['total'])->toBe(5);
            expect($s['done'] + $n)->toBeLessThanOrEqual(5, $key);
        }
    }
    expect($at)->toBe(['strategy' => ['Eli'], 'scripts' => ['Dov'], 'filming' => ['Cid'], 'footage' => ['Bea'], 'editing' => [], 'agency_review' => [], 'client_review' => [], 'approved' => []]);
});

it('amber is the earliest step that is not done, one at a time, and never Approved', function (array $over, ?string $amber): void {
    $p = pl8xBuild(pl8xFacts($over));
    expect(array_keys(array_filter($p['steps'], static fn (array $s): bool => $s['current'])))->toBe($amber === null ? [] : [$amber]);
})->with([
    'all done' => [[], null],
    'strategy and everything after it are undone' => [pl8xEarly(['usps' => 'in_progress']), 'strategy'],
    'scripts and client review are both undone' => [['creators' => [pl8xCreator(['scripts' => 2])], 'batches' => []], 'scripts'],
    'the client has not answered' => [['batches' => [pl8xBatch(['word' => 'with_client'], null)]], 'client_review'],
    'no creators at all' => [['creators' => [], 'jobs' => [], 'decisions' => [], 'batches' => []], 'scripts'],
]);

it('an ad sent back inside a CLIENT round stays in the agency\'s count; sent back by the agency it does not', function (string $reason, ?int $submission, int $passed, string $state): void {
    $job = pl8xJob(['state' => 'changes_requested']);
    $job['ads'][0]['state'] = 'changes_requested';
    $p = pl8xBuild(pl8xFacts([
        'jobs' => [$job],
        'rounds' => [pl8xRound(['reason' => $reason, 'submission' => $submission])],
        'decisions' => [pl8xSays(1, 101, true), pl8xSays(2, 102, true), pl8xSays(3, 101, false, 7)],
        'batches' => [pl8xBatch(['word' => 'with_editor', 'submissions' => [['id' => 9, 'send' => 1, 'at' => '2026-12-02T12:00:00+00:00', 'approved' => 1, 'changes' => 1, 'forwarded_at' => '2026-12-02T13:00:00+00:00', 'changed' => [['ad' => 101, 'job' => 10]]]]])],
    ]));
    expect([$p['steps']['agency_review']['done'], $p['steps']['agency_review']['state']])->toBe([$passed, $state]);
    expect($p['steps']['editing']['state'])->toBe('done');
    expect(array_column($p['steps']['editing']['lines'], 'n', 'code'))->toBe(['ads_back' => 1]);
})->with([
    'the client asked' => ['client_feedback', 9, 1, 'done'],
    'the agency asked' => ['changes_requested', null, 0, 'in_progress'],
]);

it('R.X.17: the Next bar leads with the action at the amber step, wherever that step is, and everything else waits below in its order', function (array $over, string $amber, array $codes, array $steps): void {
    $p = pl8xBuild(pl8xFacts($over));
    expect(array_key_first(array_filter($p['steps'], static fn (array $s): bool => $s['current'])))->toBe($amber);
    expect([$p['next']['main']['code'], ...array_column($p['next']['also'], 'code')])->toBe($codes);
    expect([$p['next']['main']['step'], ...array_column($p['next']['also'], 'step')])->toBe($steps);
})->with(static function (): array {
    $late = ['scripts' => 0, 'scripts_approved' => 0, 'briefed' => false, 'footage' => null];
    $review = pl8xJob(['id' => 11, 'state' => 'in_review'], 'in_review');

    return [
        // Before the ruling the first case led with "review ads" while the amber step was Scripts.
        'a late creator with no script, ads to review' => [['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2] + $late)], 'jobs' => [pl8xJob(), $review]], 'scripts', ['open_scripts', 'review_ads'], ['scripts', 'agency_review']],
        'a creator films, ads to review: the creator leads although the agency could act elsewhere' => [['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'footage' => 'in_progress'])], 'jobs' => [pl8xJob(), $review]], 'filming', ['creators_film', 'review_ads'], ['filming', 'agency_review']],
        'a creator films a clip again: that is work at Footage' => [['creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'footage' => 'refilm_asked'])], 'jobs' => [pl8xJob(), $review]], 'footage', ['creators_film', 'review_ads'], ['footage', 'agency_review']],
        'at one step the agency\'s own work comes before the editor\'s' => [['jobs' => [$review, pl8xJob(['id' => 12, 'state' => 'changes_requested'], 'changes_requested')], 'batches' => []], 'agency_review', ['review_ads', 'editor_fixes'], ['agency_review', 'agency_review']],
        'more than two wait: all of them are there, the newest work last' => [[
            'creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'footage' => 'submitted']), pl8xCreator(['slot' => 3, 'footage' => null, 'briefed' => false, 'ready_for_brief' => true]), pl8xCreator(['slot' => 4] + $late)],
            'jobs' => [pl8xJob(), $review, pl8xJob(['id' => 15, 'state' => 'ready', 'pool' => true], 'empty')], 'batches' => [],
        ], 'scripts', ['open_scripts', 'send_to_client', 'review_ads', 'assign_editor', 'review_footage', 'send_brief'], ['scripts', 'client_review', 'agency_review', 'editing', 'footage', 'filming']],
        'held jobs: release or assign them, before a job that is in the pool already; a held job is not the editor\'s work' => [[
            'jobs' => [pl8xJob(['id' => 14, 'state' => 'ready', 'held' => true], 'empty'), pl8xJob(['id' => 15, 'state' => 'ready', 'pool' => true], 'empty'), pl8xJob(['id' => 16, 'state' => 'editing'], 'empty')], 'batches' => [],
        ], 'editing', ['release_jobs', 'assign_editor', 'editor_makes'], ['editing', 'editing', 'editing']],
        'a held job that waits for a re-filmed clip cannot be released yet, so nobody is asked to' => [[
            'creators' => [pl8xCreator(['footage' => 'refilm_asked'])], 'jobs' => [pl8xJob(['id' => 14, 'state' => 'on_hold', 'held' => true], 'empty')], 'batches' => [],
        ], 'footage', ['creators_film'], ['footage']],
    ];
});

it('the Next bar: below the action of the amber step (Scripts here), what waits for the agency, the work closest to the end first', function (): void {
    $review = pl8xJob(['id' => 12, 'state' => 'in_review'], 'in_review');
    $facts = pl8xFacts([
        'creators' => [
            pl8xCreator(), pl8xCreator(['slot' => 2, 'name' => 'Bea', 'footage' => 'submitted']),
            pl8xCreator(['slot' => 3, 'name' => 'Cid', 'footage' => null, 'briefed' => false, 'ready_for_brief' => true]),
            pl8xCreator(['slot' => 4, 'name' => 'Dov', 'footage' => null, 'briefed' => false, 'scripts_approved' => 0]),
        ],
        'jobs' => [pl8xJob(), pl8xJob(['id' => 11, 'state' => 'in_review'], 'in_review'), $review, pl8xJob(['id' => 13]), pl8xJob(['id' => 14]), pl8xJob(['id' => 15, 'state' => 'ready', 'pool' => true], 'empty')],
        'batches' => [
            pl8xBatch(['id' => 1, 'name' => 'Feedback', 'word' => 'feedback'], 'changes_requested'),
            pl8xBatch(['id' => 2, 'name' => 'Newer', 'word' => 'new_version', 'items' => [['ad' => 111, 'job' => 11, 'send' => 1, 'word' => 'changes_requested']]]),
            pl8xBatch(['id' => 3, 'name' => 'Again', 'word' => 'send_again', 'items' => [['ad' => 131, 'job' => 13, 'send' => 1, 'word' => 'changes_requested']]]),
        ],
    ]);
    $order = ['send_to_editor', 'review_client_fixes', 'send_again', 'send_to_client', 'review_ads', 'assign_editor', 'review_footage', 'send_brief'];
    // Take the first away each time: the next one moves up.
    $without = [
        static fn (array $f): array => ['batches' => [$f['batches'][1], $f['batches'][2]], 'jobs' => array_values(array_filter($f['jobs'], static fn (array $j): bool => $j['id'] !== 10))] + $f,
        static fn (array $f): array => ['batches' => [$f['batches'][1]], 'jobs' => array_values(array_filter($f['jobs'], static fn (array $j): bool => $j['id'] !== 11))] + $f,
        static fn (array $f): array => ['batches' => [], 'jobs' => array_values(array_filter($f['jobs'], static fn (array $j): bool => $j['id'] !== 13))] + $f,
        static fn (array $f): array => ['jobs' => array_values(array_filter($f['jobs'], static fn (array $j): bool => $j['id'] !== 14))] + $f,
        static fn (array $f): array => ['jobs' => array_values(array_filter($f['jobs'], static fn (array $j): bool => $j['id'] !== 12))] + $f,
        static fn (array $f): array => ['jobs' => []] + $f,
        static fn (array $f): array => ['creators' => [$f['creators'][0], $f['creators'][2], $f['creators'][3]]] + $f,
        static fn (array $f): array => ['creators' => [$f['creators'][0], $f['creators'][2]]] + $f,   // Cid's brief is gone, Dov's script stays
    ];
    expect(pl8xNext($facts))->toBe(['open_scripts', ...$order]);
    foreach ($without as $i => $take) {
        $facts = $take($facts);
        expect(pl8xNext($facts))->toBe(['open_scripts', ...array_slice($order, $i + 1)]);
    }
});

it('R13: an unfinished strategy part holds Strategy only until a creator is past the scripts', function (array $over, string $state, ?string $amber, array $lines, string $next): void {
    $p = pl8xBuild(pl8xFacts($over));
    expect([$p['steps']['strategy']['state'], array_key_first(array_filter($p['steps'], static fn (array $s): bool => $s['current']))])->toBe([$state, $amber]);
    $s = $p['steps']['strategy'];
    expect(array_column([...$s['lines'], ...$s['held']], 'n', 'code'))->toBe($lines);
    expect($p['next']['main']['code'])->toBe($next);
    if ($amber !== 'strategy') {
        expect([$p['next']['main']['code'], ...array_column($p['next']['also'], 'code')])->not->toContain('open_strategy');
    }
})->with([
    // Controls: nothing later has started, or the scripts are there but not approved. The marks hold, and there is no quiet note.
    'nothing later started' => [pl8xEarly(['usps' => 'in_progress', 'matrix' => 'in_progress']), 'in_progress', 'strategy', [], 'open_strategy'],
    'a script is written, not approved' => [['creators' => [pl8xCreator(['scripts_approved' => 0, 'briefed' => false, 'footage' => null])]] + pl8xEarly(['usps' => 'in_progress']), 'in_progress', 'strategy', [], 'open_strategy'],
    'the scripts are approved' => [['creators' => [pl8xCreator(['briefed' => false, 'footage' => null, 'ready_for_brief' => true])]] + pl8xEarly(['usps' => 'in_progress', 'matrix' => 'in_progress']), 'done', 'filming', ['parts_unmarked' => 2], 'send_brief'],
    'every ad is approved (walk wave e)' => [['strategy' => pl8xParts(['usps' => 'not_started', 'personas' => 'not_started', 'matrix' => 'in_progress', 'concepts' => 'in_progress'])], 'done', null, ['parts_unmarked' => 4], 'all_approved'],
    'no note when every part is complete' => [[], 'done', null, [], 'all_approved'],
    'a script changed after the brief is work at Scripts' => [['strategy' => pl8xParts(['usps' => 'in_progress']), 'creators' => [pl8xCreator(['scripts_approved' => 0])]], 'done', 'scripts', ['parts_unmarked' => 1], 'open_scripts'],
    // Ruling R2 stays.
    'a late creator, agreed, with no script' => [['strategy' => pl8xParts(['usps' => 'in_progress']), 'creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'scripts' => 0, 'scripts_approved' => 0, 'briefed' => false, 'footage' => null])]], 'done', 'scripts', ['parts_unmarked' => 1], 'open_scripts'],
    'a late creator who is not agreed' => [['strategy' => pl8xParts(['usps' => 'in_progress', 'creators' => 'in_progress']), 'creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'agreed' => false, 'scripts' => 0, 'scripts_approved' => 0, 'briefed' => false, 'footage' => null])]], 'in_progress', 'strategy', ['parts_unmarked' => 1, 'not_agreed' => 1], 'open_creators'],
    'a late creator with no footage' => [['strategy' => pl8xParts(['usps' => 'in_progress']), 'creators' => [pl8xCreator(), pl8xCreator(['slot' => 2, 'footage' => 'in_progress'])]], 'done', 'filming', ['parts_unmarked' => 1], 'creators_film'],
]);

it('R13: when a creator is all that holds Strategy, the bar opens the creators, not the strategy', function (): void {
    $late = pl8xCreator(['slot' => 2, 'agreed' => false, 'scripts' => 0, 'scripts_approved' => 0, 'briefed' => false, 'footage' => null]);
    $past = pl8xFacts(['strategy' => pl8xParts(['usps' => 'in_progress', 'creators' => 'in_progress']), 'creators' => [pl8xCreator(), $late]]);
    expect(pl8xNext($past))->toBe(['open_creators', 'open_scripts']);
    expect(pl8xNext(pl8xFacts(pl8xEarly(['usps' => 'in_progress', 'creators' => 'in_progress'], [false]))))->toBe(['open_strategy']);   // control
});

it('the Next bar with nothing for the agency: whose turn it is', function (array $over, string $code, int $n, ?string $page): void {
    $main = pl8xBuild(pl8xFacts($over))['next']['main'];
    expect([$main['code'], $main['n'], $main['target']['page'] ?? null])->toBe([$code, $n, $page]);
})->with([
    'the editor fixes the client\'s changes' => [['batches' => [pl8xBatch(['word' => 'with_editor'], 'changes_requested')], 'jobs' => [pl8xJob(['state' => 'changes_requested'], 'changes_requested')]], 'editor_fixes_client', 2, 'batch'],
    'the client reviews' => [['batches' => [pl8xBatch(['word' => 'with_client'], null)]], 'client_reviews', 2, 'batch'],
    'the editor fixes the agency\'s changes' => [['batches' => [], 'jobs' => [pl8xJob(['state' => 'changes_requested'], 'changes_requested')]], 'editor_fixes', 2, 'review'],
    'the editor makes the ads' => [['batches' => [], 'jobs' => [pl8xJob(['state' => 'editing'], 'empty')]], 'editor_makes', 1, 'editing'],
    'a creator films' => [['batches' => [], 'jobs' => [], 'creators' => [pl8xCreator(['footage' => 'in_progress'])]], 'creators_film', 1, 'creators'],
    'the client reads a script' => [['batches' => [], 'jobs' => [], 'creators' => [pl8xCreator(['briefed' => false, 'footage' => null, 'scripts_approved' => 0, 'scripts_with_client' => 1])]], 'client_reads_scripts', 1, 'scripts'],
]);

it('no one at the brand can open the portal: the bar asks for an invitation first', function (): void {
    expect(pl8xNext(pl8xFacts(['batches' => []])))->toBe(['send_to_client']);   // control
    expect(pl8xNext(pl8xFacts(['batches' => [], 'people' => false])))->toBe(['invite_client']);
});

it('staff see the same line, marked as not theirs, only where an admin or manager must act', function (): void {
    $send = pl8xFacts(['batches' => []]);
    expect(pl8xBuild($send, false)['next']['main'])->toMatchArray(['code' => 'send_to_client', 'allowed' => false]);
    expect(pl8xBuild($send, true)['next']['main'])->toMatchArray(['code' => 'send_to_client', 'allowed' => true]);
    $review = pl8xFacts(['batches' => [], 'jobs' => [pl8xJob(['state' => 'in_review'], 'in_review')]]);
    expect(pl8xBuild($review, false)['next']['main'])->toMatchArray(['code' => 'review_ads', 'allowed' => true]);
});

it('an agency round still open after its ad left the script keeps Agency review open, although every live ad is approved', function (): void {
    $facts = pl8xFacts(['jobs' => [pl8xJob(['state' => 'changes_requested'])], 'batches' => [], 'rounds' => [pl8xRound()],
        'decisions' => [pl8xSays(1, 101, true), pl8xSays(2, 102, true), pl8xSays(3, 103, false, 7)]]);
    $p = pl8xBuild($facts);
    expect($p['steps']['agency_review'])->toMatchArray(['state' => 'in_progress', 'current' => true, 'done' => 0, 'total' => 1]);   // not "1 of 1" beside an open round
    expect($p['rounds'])->toHaveCount(1)->and($p['rounds'][0]['waiting'])->toBe('editor_works');
    // Control: the same round resubmitted is over (the ad that left waits for nobody), and the step is done.
    $over = pl8xBuild(['rounds' => [pl8xRound(['open' => false, 'resubmitted_at' => '2026-12-01T12:00:00+00:00'])]] + $facts);
    expect($over['steps']['agency_review']['state'])->toBe('done')->and($over['rounds'][0]['state'])->toBe('closed');
});

it('R8: a script_changed round is no curve, until the agency sends an ad back in it', function (): void {
    $job = pl8xJob(['state' => 'changes_requested']);
    $job['ads'][1] = ['id' => 102, 'state' => 'empty', 'made' => false, 'hook_changed' => false];
    $facts = pl8xFacts(['jobs' => [$job], 'batches' => [], 'decisions' => [pl8xSays(1, 101, true)], 'rounds' => [pl8xRound(['reason' => 'script_changed'])]]);
    $p = pl8xBuild($facts);
    expect($p['rounds'])->toBe([])->and(array_column($p['steps']['editing']['lines'], 'n', 'code'))->toBe(['ads_to_make' => 1]);
    $sent = pl8xBuild(['decisions' => [pl8xSays(1, 101, true), pl8xSays(2, 101, false, 7)]] + $facts);
    expect(array_column($sent['rounds'], 'number'))->toBe([1])->and($sent['rounds'][0]['state'])->toBe('open');
});
