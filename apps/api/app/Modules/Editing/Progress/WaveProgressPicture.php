<?php

declare(strict_types=1);

namespace App\Modules\Editing\Progress;

use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Editing\Services\ClientAdBatchProgress;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Services\StrategyStepState;

/**
 * PL-8X (pl-8x-plan.md §2 and its rulings §R): decides the wave Progress view from {@see WaveProgressFacts}: the steps, the rounds and
 * what comes next. Pure: no database, no clock, no words. The answer holds codes and counts; the screen says them in the reader's language.
 *
 * The rules in short:
 *  - Eight steps; six while client ad review is off (the last is Agency review).
 *  - AMBER (`current`) is the earliest step that is not done; never "Approved".
 *  - Work a review sent back belongs to that review: Editing is done once every job was sent for review once.
 *  - Every step after Strategy counts the CREATORS of the wave who are past it, and says who is at it: one or two by name (R.X.15).
 *  - The Next bar leads with the action at the amber step; everything else waits under it (R.X.17).
 *  - An ad in a client round stays "approved" in the Agency review count until the agency itself sends it back.
 *  - A round of the wave is the nth round of every job (agency) or of every batch (client), put together; it is open while any part is.
 *  - Strategy is passed once the creators moved beyond it, whatever its marks say (ruling R13). Unfinished parts are a quiet note.
 *  - A script change draws no round (ruling R8). A `script_changed` round of a job counts only once the agency sent an ad back in it.
 *
 * @phpstan-import-type Facts from WaveProgressFacts
 * @phpstan-import-type CreatorFact from WaveProgressFacts
 * @phpstan-import-type JobFact from WaveProgressFacts
 * @phpstan-import-type AdFact from WaveProgressFacts
 * @phpstan-import-type RoundFact from WaveProgressFacts
 * @phpstan-import-type DecisionFact from WaveProgressFacts
 * @phpstan-import-type BatchFact from WaveProgressFacts
 * @phpstan-import-type SubmissionFact from WaveProgressFacts
 *
 * @phpstan-type Line array{code: string, n: int}
 * @phpstan-type Held array{code: string, n: int, names: list<string|null>}
 * @phpstan-type Step array{key: string, state: string, current: bool, done: int, total: int, held: list<Held>, lines: list<Line>}
 * @phpstan-type Event array{code: string, at: string|null, n: int|null, approved: int|null, sending: int|null}
 * @phpstan-type Part array{creators: list<string|null>, batch: string|null, state: string, waiting: string|null, events: list<Event>, todo: list<string>}
 * @phpstan-type Round array{loop: string, number: int, state: string, waiting: string|null, opened_at: string, parts: list<Part>}
 * @phpstan-type Item array{code: string, step: string|null, n: int, creator: string|null, batch: string|null, allowed: bool, target: array{page: string, id: string|null, market: string|null}|null}
 * @phpstan-type Picture array{steps: list<Step>, rounds: list<Round>, next: array{main: Item, also: list<Item>}}
 */
final class WaveProgressPicture
{
    public const string AGENCY = 'agency';

    public const string CLIENT = 'client';

    public const string OPEN = 'open';

    public const string CLOSED = 'closed';

    public const string SEND_TO_EDITOR = 'send_to_editor';

    public const string AGENCY_REVIEWS = 'agency_reviews';

    public const string SEND_AGAIN = 'send_again';

    public const string EDITOR_WORKS = 'editor_works';

    /** When parts of one round wait for different people, the round names the first of these (the agency's own work first). */
    private const array WAITING_ORDER = [self::SEND_TO_EDITOR, self::AGENCY_REVIEWS, self::SEND_AGAIN, self::EDITOR_WORKS];

    /** R.X.15: up to this many creators at a step are named; more are a number. */
    private const int NAMED = 2;

    /** Reasons that say more than the count does, so they are told even when every creator is at the step. */
    private const array TELLING = ['refilming', 'footage_again'];

    /** R.X.17: the step each line of the Next bar is about (a creator who films a clip again is at Footage: see {@see othersWork()}). */
    private const array STEP_OF = [
        'open_strategy' => 'strategy', 'open_creators' => 'strategy',
        'open_scripts' => 'scripts', 'client_reads_scripts' => 'scripts',
        'send_brief' => 'filming', 'creators_film' => 'filming',
        'review_footage' => 'footage',
        'release_jobs' => 'editing', 'assign_editor' => 'editing', 'editor_makes' => 'editing',
        'review_ads' => 'agency_review', 'editor_fixes' => 'agency_review',
        'send_to_client' => 'client_review', 'invite_client' => 'client_review', 'client_reviews' => 'client_review', 'send_to_editor' => 'client_review',
        'editor_fixes_client' => 'client_review', 'review_client_fixes' => 'client_review', 'send_again' => 'client_review',
    ];

    /** @var array<int, JobFact> by job id */
    private array $jobs = [];

    /** @var array<int, string|null> creator name by job id */
    private array $creatorOf = [];

    /** @var array<int, AdFact> live ads by ad id */
    private array $ads = [];

    /** @var array<int, RoundFact> by round id */
    private array $rounds = [];

    /** @var array<int, list<DecisionFact>> the agency's decisions by ad id, oldest first */
    private array $decisions = [];

    /** @param  Facts  $f */
    private function __construct(private readonly array $f, private readonly bool $canManage)
    {
        $names = array_column($f['creators'], 'name', 'slot');
        foreach ($f['jobs'] as $job) {
            $this->jobs[$job['id']] = $job;
            $this->creatorOf[$job['id']] = $names[$job['slot']] ?? null;
            foreach ($job['ads'] as $ad) {
                if ($ad['id'] !== null) {
                    $this->ads[$ad['id']] = $ad;
                }
            }
        }
        foreach ($f['rounds'] as $r) {
            $this->rounds[$r['id']] = $r;
        }
        foreach ($f['decisions'] as $d) {
            $this->decisions[$d['ad']][] = $d;
        }
    }

    /**
     * @param  Facts  $facts
     * @return Picture
     */
    public static function build(array $facts, bool $canManage): array
    {
        $p = new self($facts, $canManage);
        $rounds = [...$p->agencyRounds(), ...$p->clientRounds()];
        $steps = $p->steps($rounds);

        return ['steps' => $steps, 'rounds' => $rounds, 'next' => $p->next($steps)];
    }

    // ---- the steps ----

    /**
     * @param  list<Round>  $rounds
     * @return list<Step>
     */
    private function steps(array $rounds): array
    {
        $creators = $this->f['creators'];
        $all = count($creators);
        $is = static fn (bool $started, bool $done): string => $done ? StrategyStepState::DONE : ($started ? StrategyStepState::IN_PROGRESS : StrategyStepState::NOT_STARTED);

        $parts = array_values($this->f['strategy']);
        $partsDone = count(array_filter($parts, static fn (string $s): bool => $s === StrategyStepState::DONE));
        $started = array_filter($parts, static fn (string $s): bool => $s !== StrategyStepState::NOT_STARTED) !== [];
        $creatorsLeft = $this->f['strategy']['creators'] !== StrategyStepState::DONE;
        if ($this->pastScripts()) {
            // Ruling R13: a hand-set mark holds nothing any more, only a creator who is not agreed and has no approved script does.
            $passed = array_filter($creators, static fn (array $c): bool => ! $c['agreed'] && ! self::beyondScripts($c)) === [];
            $unmarked = count($parts) - $partsDone - ($creatorsLeft && ! $passed ? 1 : 0);
            $peopleHold = true;
        } else {
            $passed = $partsDone === count($parts);
            $unmarked = 0;
            // The creators are the one part of Strategy that counts people: who is not agreed is said only when they are all that is left.
            $peopleHold = $creatorsLeft && $partsDone === count($parts) - 1;
        }
        $steps = [self::step('strategy', $is($started, $passed), $partsDone, count($parts), ['parts_unmarked' => $unmarked])];

        $scripted = count(array_filter($creators, self::scripted(...)));
        $live = array_sum(array_column($creators, 'scripts'));
        $steps[] = self::step('scripts', $is($live > 0, $all > 0 && $scripted === $all), $scripted, $all);

        $sent = count(array_filter($creators, static fn (array $c): bool => $c['briefed']));
        $filmed = count(array_filter($creators, self::filmed(...)));
        $steps[] = self::step('filming', $is($sent > 0, $all > 0 && $filmed === $all), $filmed, $all);

        $footage = count(array_filter($creators, static fn (array $c): bool => $c['footage'] === FootageSubmission::APPROVED));
        $steps[] = self::step('footage', $is($filmed > 0, $all > 0 && $footage === $all), $footage, $all);

        // By creator (slot): the jobs not sent for review once, the ads the agency still holds, the ads the client has not approved.
        $withJobs = $uncut = $unpassed = $unsaid = $outWith = [];
        $total = $back = $toMake = $passed = $hooks = $cut = 0;
        foreach ($this->jobs as $job) {
            $withJobs[$job['slot']] = true;
            $isCut = in_array($job['state'], EditingJobs::CUT_STATES, true);
            $isCut ? $cut++ : $uncut[$job['slot']] = true;
            $open = $this->openRound($job['id']);
            if ($job['ads'] === [] || ($open !== null && $this->drawn($open))) {
                $unpassed[$job['slot']] = true;
            }
            foreach ($job['ads'] as $ad) {
                $total++;
                $this->passed($ad) ? $passed++ : $unpassed[$job['slot']] = true;
                $hooks += $this->backForItsWords($ad) ? 1 : 0;
                if ($open === null || ! in_array($ad['state'], [EditingAd::CHANGES_REQUESTED, EditingAd::UPLOADED, EditingAd::EMPTY], true)) {
                    continue;
                }
                $this->sentBackIn($ad, $open['id']) ? $back++ : $toMake++;
            }
        }
        $edited = count($withJobs) - count($uncut);
        $editingDone = $all > 0 && $edited === $all;
        $steps[] = self::step('editing', $is($this->jobs !== [], $editingDone), $edited, $all, ['ads_back' => $back, 'ads_to_make' => $toMake]);

        $agencyOpen = array_filter($rounds, static fn (array $r): bool => $r['loop'] === self::AGENCY && $r['state'] === self::OPEN) !== [];
        $steps[] = self::step('agency_review', $is($cut > 0, $editingDone && $total > 0 && $passed === $total && ! $agencyOpen), count(array_diff_key($withJobs, $unpassed)), $all, ['hook_words' => $hooks]);

        if ($this->f['client_review']) {
            $yes = [];
            $waiting = 0;
            $out = false;
            foreach ($this->f['batches'] as $b) {
                foreach ($this->liveItems($b) as $i) {
                    $out = true;
                    $outWith[$i['job']] = true;
                    if ($i['word'] === EditingAdDecision::APPROVED) {
                        $yes[$i['ad']] = true;
                    } elseif ($b['word'] === ClientAdBatchProgress::WITH_CLIENT) {
                        $waiting++;
                    }
                }
            }
            foreach ($this->jobs as $job) {
                foreach ($job['ads'] as $ad) {
                    if ($ad['id'] === null || ! isset($yes[$ad['id']])) {
                        $unsaid[$job['slot']] = ($unsaid[$job['slot']] ?? false) || isset($outWith[$job['id']]);
                    }
                }
            }
            $approved = count($yes);
            $done = $all > 0 && count($withJobs) === $all && $total > 0 && $approved === $total;
            $finished = count(array_diff_key($withJobs, $unsaid));
            $steps[] = self::step('client_review', $is($out, $done), $finished, $all, ['with_client' => $waiting]);
            $steps[] = self::step('approved', $is($approved > 0, $done), $finished, $all);
        }

        foreach ($steps as $k => $s) {
            if ($s['state'] !== StrategyStepState::DONE && $s['key'] !== 'approved') {
                $steps[$k]['current'] = true;
                break;
            }
        }

        // Rulings R2 and R.X.15: who is at a step, each creator at ONE step (the first they have not passed), so no two lines disagree.
        $at = [];
        foreach ($creators as $c) {
            $slot = $c['slot'];
            $where = match (true) {
                ! $c['agreed'] && ! self::beyondScripts($c) => ['strategy', 'not_agreed'],
                ! self::scripted($c) => ['scripts', $c['scripts'] === 0 ? 'no_script' : 'script_open'],
                ! self::filmed($c) => ['filming', $c['briefed'] ? 'filming' : 'no_brief'],
                $c['footage'] === FootageSubmission::REFILM_ASKED => ['footage', 'refilming'],
                // A script change puts the clips it touches back to review ("Send update"), also when the ads are already cut: the footage
                // was approved before (a job exists only then), so the step says it is a second look.
                $c['footage'] !== FootageSubmission::APPROVED => ['footage', isset($withJobs[$slot]) ? 'footage_again' : 'footage_review'],
                ! isset($withJobs[$slot]) => ['editing', 'no_ads'],
                isset($uncut[$slot]) => ['editing', 'ads_open'],
                isset($unpassed[$slot]) => ['agency_review', 'ads_unpassed'],
                isset($unsaid[$slot]) => ['client_review', $unsaid[$slot] ? 'client_open' : 'not_sent'],
                default => null,
            };
            if ($where !== null) {
                $at[$where[0]][$where[1]][] = $c['name'];
            }
        }
        if (! $peopleHold) {
            unset($at['strategy']);
        }
        foreach ($steps as $k => $s) {
            if ($s['state'] === StrategyStepState::IN_PROGRESS || $s['current']) {
                $steps[$k]['held'] = self::held($at[$s['key']] ?? [], $all);
            }
        }

        return $steps;
    }

    /**
     * The creators who are at a step, in words of a code: one or two of them by name, more as a number (ruling R.X.15). Nothing when
     * every creator is there for the plain reason: "0 of 6 creators" has said it.
     *
     * @param  array<string, list<string|null>>  $byCode
     * @return list<Held>
     */
    private static function held(array $byCode, int $all): array
    {
        $n = array_sum(array_map(count(...), $byCode));
        if ($n === $all && count($byCode) === 1 && ! in_array(array_key_first($byCode), self::TELLING, true)) {
            return [];
        }
        $out = [];
        foreach ($byCode as $code => $names) {
            $out[] = ['code' => $code, 'n' => count($names), 'names' => $n <= self::NAMED ? $names : []];
        }

        return $out;
    }

    /** @param  CreatorFact  $c */
    private static function scripted(array $c): bool
    {
        return $c['scripts'] > 0 && $c['scripts_approved'] === $c['scripts'];
    }

    /** @param  CreatorFact  $c */
    private static function filmed(array $c): bool
    {
        return in_array($c['footage'], FootageSubmission::SUBMITTED_STATES, true);
    }

    /** Ruling R13: somebody's script work is over, so the wave has moved past the strategy in fact. */
    private function pastScripts(): bool
    {
        return array_filter($this->f['creators'], self::beyondScripts(...)) !== [];
    }

    /**
     * Every script approved, or the brief sent (a brief needs approved scripts; a script changed afterwards is work at Scripts).
     *
     * @param  CreatorFact  $c
     */
    private static function beyondScripts(array $c): bool
    {
        return $c['briefed'] || self::scripted($c);
    }

    /**
     * @param  array<string, int>  $lines  a line with no number is left out
     * @return Step
     */
    private static function step(string $key, string $state, int $done, int $total, array $lines = []): array
    {
        $out = [];
        foreach ($lines as $code => $n) {
            if ($n > 0) {
                $out[] = ['code' => $code, 'n' => $n];
            }
        }

        return ['key' => $key, 'state' => $state, 'current' => false, 'done' => $done, 'total' => $total, 'held' => [], 'lines' => $out];
    }

    // ---- the rounds ----

    /** @return list<Round> */
    private function agencyRounds(): array
    {
        $byNumber = [];
        foreach ($this->jobs as $job) {
            $n = 0;
            foreach ($this->f['rounds'] as $r) {
                if ($r['job'] !== $job['id'] || ! $this->drawn($r)) {
                    continue;
                }
                $byNumber[++$n][] = [$r['opened_at'], $this->agencyPart($r)];
            }
        }

        return self::merge(self::AGENCY, $byNumber);
    }

    /**
     * Ruling R8: only a round in which the agency sent an ad back is a curve; a client round is the client's own curve.
     *
     * @param  RoundFact  $r
     */
    private function drawn(array $r): bool
    {
        return $r['reason'] !== EditingRound::REASON_CLIENT && $this->sentBack($r['id']) !== [];
    }

    /**
     * @param  RoundFact  $r
     * @return Part
     */
    private function agencyPart(array $r): array
    {
        $sent = $this->sentBack($r['id']);
        $yes = [];
        $again = [];
        $undecided = 0;
        foreach ($sent as $ad => $decisionId) {
            $next = $this->nextDecision($ad, $decisionId);
            if ($next === null) {
                $undecided += isset($this->ads[$ad]) ? 1 : 0;   // a retired ad waits for nobody
            } elseif ($next['approved']) {
                $yes[] = $next['at'];
            } else {
                $again[] = $next['at'];
            }
        }
        $events = [self::event('agency_sent_back', $r['opened_at'], count($sent))];
        if (! $r['open']) {
            $events[] = self::event('editor_uploaded', $r['resubmitted_at'], count($sent));
        }
        if ($yes !== []) {
            $events[] = self::event('agency_approved', self::latest($yes), count($yes));
        }
        if ($again !== []) {
            $events[] = self::event('agency_sent_again', self::latest($again), count($again));
        }
        $waiting = $r['open'] ? self::EDITOR_WORKS : ($undecided > 0 ? self::AGENCY_REVIEWS : null);

        return self::part([$this->creatorOf[$r['job']] ?? null], null, $waiting, $events, $waiting === self::EDITOR_WORKS ? [self::AGENCY_REVIEWS] : []);
    }

    /** @return list<Round> */
    private function clientRounds(): array
    {
        $byNumber = [];
        foreach ($this->f['batches'] as $b) {
            $n = 0;
            foreach ($b['submissions'] as $s) {
                if ($s['changed'] !== []) {
                    $byNumber[++$n][] = [$s['at'], $this->clientPart($b, $s)];
                }
            }
        }

        return self::merge(self::CLIENT, $byNumber);
    }

    /**
     * @param  BatchFact  $b
     * @param  SubmissionFact  $s
     * @return Part
     */
    private function clientPart(array $b, array $s): array
    {
        $events = [self::event('client_reviewed', $s['at'], $s['changes'], $s['approved'], $s['send'])];
        $changed = array_fill_keys(array_column($s['changed'], 'ad'), true);
        $forwarded = [];
        $open = false;
        $uploaded = [];
        foreach ($this->f['rounds'] as $r) {
            if ($r['submission'] !== $s['id']) {
                continue;
            }
            $open = $open || $r['open'];
            $uploaded[] = $r['resubmitted_at'];
            foreach ($this->sentBack($r['id']) as $ad => $decisionId) {
                if (isset($changed[$ad])) {
                    $forwarded[$ad] = $decisionId;
                }
            }
        }
        if ($forwarded !== []) {
            $events[] = self::event('sent_to_editor', $s['forwarded_at'], count($forwarded));
            if (! $open) {
                $events[] = self::event('editor_uploaded', self::latest($uploaded), count($forwarded));
                $approvals = [];
                $left = 0;
                foreach ($forwarded as $ad => $decisionId) {
                    $at = $this->approvedAfter($ad, $decisionId);
                    if ($at !== null) {
                        $approvals[] = $at;
                    } elseif (isset($this->ads[$ad])) {
                        $left++;
                    }
                }
                if ($left === 0 && $approvals !== []) {
                    $events[] = self::event('agency_approved_fixes', self::latest($approvals), count($approvals));
                }
            }
        }
        $again = $s['send'] < $b['send_count'];
        if ($again) {
            $events[] = self::event('sent_again', $b['sendings'][$s['send'] + 1] ?? null, null, null, $s['send'] + 1);
        }
        $creators = [];
        foreach ($s['changed'] as $c) {
            $creators[$c['job']] = $this->creatorOf[$c['job']] ?? null;
        }
        // Over when the batch went out again, or when every ad the client asked to change left the script.
        if ($again || array_intersect_key($changed, $this->ads) === []) {
            return self::part(array_values($creators), $b['name'], null, $events, []);
        }
        $rest = $forwarded === [] ? [self::SEND_TO_EDITOR, self::EDITOR_WORKS, self::AGENCY_REVIEWS, self::SEND_AGAIN] : [self::EDITOR_WORKS, self::AGENCY_REVIEWS, self::SEND_AGAIN];
        $waiting = match ($b['word']) {
            ClientAdBatchProgress::WITH_EDITOR => self::EDITOR_WORKS,
            ClientAdBatchProgress::NEW_VERSION => self::AGENCY_REVIEWS,
            ClientAdBatchProgress::SEND_AGAIN => self::SEND_AGAIN,
            default => self::SEND_TO_EDITOR,
        };
        $at = array_search($waiting, $rest, true);

        return self::part(array_values($creators), $b['name'], $waiting, $events, array_slice($rest, $at === false ? 0 : $at + 1));
    }

    /**
     * @param  array<int, list<array{0: string, 1: Part}>>  $byNumber
     * @return list<Round>
     */
    private static function merge(string $loop, array $byNumber): array
    {
        ksort($byNumber);
        $out = [];
        foreach ($byNumber as $n => $rows) {
            $parts = array_column($rows, 1);
            $opened = array_column($rows, 0);
            sort($opened);
            $waits = array_filter(array_column($parts, 'waiting'));
            $first = null;
            foreach (self::WAITING_ORDER as $w) {
                if (in_array($w, $waits, true)) {
                    $first = $w;
                    break;
                }
            }
            $out[] = ['loop' => $loop, 'number' => $n, 'state' => $first === null ? self::CLOSED : self::OPEN, 'waiting' => $first, 'opened_at' => $opened[0] ?? '', 'parts' => $parts];
        }

        return $out;
    }

    /**
     * @param  list<string|null>  $creators
     * @param  list<Event>  $events
     * @param  list<string>  $todo
     * @return Part
     */
    private static function part(array $creators, ?string $batch, ?string $waiting, array $events, array $todo): array
    {
        return ['creators' => $creators, 'batch' => $batch, 'state' => $waiting === null ? self::CLOSED : self::OPEN, 'waiting' => $waiting, 'events' => $events, 'todo' => $todo];
    }

    /**
     * The last of these moments (all written in one form, so the text order is the time order).
     *
     * @param  list<string|null>  $at
     */
    private static function latest(array $at): ?string
    {
        $known = array_values(array_filter($at));
        sort($known);

        return array_pop($known);
    }

    /** @return Event */
    private static function event(string $code, ?string $at, ?int $n = null, ?int $approved = null, ?int $sending = null): array
    {
        return ['code' => $code, 'at' => $at, 'n' => $n, 'approved' => $approved, 'sending' => $sending];
    }

    // ---- what comes next ----

    /**
     * Ruling R.X.17: the bar and the amber step point at the same thing. The first line about the amber step leads (the agency's own work
     * before another's); everything else waits below it in the order of plan §2.5, the work closest to the end first, so what has only
     * just begun comes last. With no line about the amber step, the first line there is leads.
     *
     * @param  list<Step>  $steps
     * @return array{main: Item, also: list<Item>}
     */
    private function next(array $steps): array
    {
        $list = [...$this->agencyWork($steps), ...$this->othersWork()];
        if ($list === []) {
            $done = array_filter($steps, static fn (array $s): bool => $s['state'] !== StrategyStepState::DONE) === [];
            $list = [self::item($done ? ($this->f['client_review'] ? 'all_approved' : 'all_passed') : 'nothing', 0, null)];
        }
        $amber = array_column(array_filter($steps, static fn (array $s): bool => $s['current']), 'key')[0] ?? null;
        $lead = 0;
        foreach ($list as $i => $item) {
            if ($amber !== null && $item['step'] === $amber) {
                $lead = $i;
                break;
            }
        }
        $main = $list[$lead];
        unset($list[$lead]);

        return ['main' => $main, 'also' => array_values($list)];
    }

    /**
     * Work that waits for the agency, closest to the end of the loop first (plan §2.5).
     *
     * @param  list<Step>  $steps
     * @return list<Item>
     */
    private function agencyWork(array $steps): array
    {
        $out = [];
        $batchJobs = [];
        $words = [];
        foreach ($this->f['batches'] as $b) {
            $words[$b['word']][] = $b;
            foreach ($b['items'] as $i) {
                $batchJobs[$i['job']] = $b;
            }
        }
        foreach ($words[ClientAdBatchProgress::FEEDBACK] ?? [] as $b) {
            $last = $b['submissions'] === [] ? [] : $b['submissions'][count($b['submissions']) - 1]['changed'];
            $n = count(array_filter($last, fn (array $c): bool => isset($this->ads[$c['ad']])));
            $out[] = self::item('send_to_editor', $n, self::target('batch', $b['ulid']), batch: $b['name'], allowed: $this->canManage);
        }
        $reviews = [];
        foreach ($this->jobs as $job) {
            $n = count(array_filter($job['ads'], static fn (array $a): bool => $a['state'] === EditingAd::IN_REVIEW));
            if ($n === 0) {
                continue;
            }
            $b = $batchJobs[$job['id']] ?? null;
            $inRound = $b !== null && $b['word'] === ClientAdBatchProgress::NEW_VERSION;
            $reviews[$inRound ? 'client' : 'agency'][] = self::item($inRound ? 'review_client_fixes' : 'review_ads', $n, self::target('review', $job['ulid']), $this->creatorOf[$job['id']], $inRound ? $b['name'] : null);
        }
        array_push($out, ...($reviews['client'] ?? []));
        foreach ($words[ClientAdBatchProgress::SEND_AGAIN] ?? [] as $b) {
            $out[] = self::item('send_again', 0, self::target('batch', $b['ulid']), batch: $b['name'], allowed: $this->canManage);
        }
        if ($this->f['client_review']) {
            $free = 0;
            foreach ($this->jobs as $job) {
                $free += $job['state'] === EditingJob::APPROVED && ! isset($batchJobs[$job['id']]) ? count($job['ads']) : 0;
            }
            if ($free > 0) {
                $out[] = $this->f['people']
                    ? self::item('send_to_client', $free, self::target('deliverables'), allowed: $this->canManage)
                    : self::item('invite_client', $free, self::target('brand'), allowed: $this->canManage);
            }
        }
        array_push($out, ...($reviews['agency'] ?? []));
        $held = count(array_filter($this->jobs, static fn (array $j): bool => $j['held'] && $j['state'] === EditingJob::READY));
        if ($held > 0) {
            $out[] = self::item('release_jobs', $held, self::target('editing'), allowed: $this->canManage);
        }
        $pool = count(array_filter($this->jobs, static fn (array $j): bool => $j['pool']));
        if ($pool > 0) {
            $out[] = self::item('assign_editor', $pool, self::target('editing'), allowed: $this->canManage);
        }
        $ready = [];
        foreach ($this->f['creators'] as $c) {
            if ($c['footage'] === FootageSubmission::SUBMITTED) {
                $out[] = self::item('review_footage', 1, self::target('creators', null, $c['market']), $c['name']);
            }
            if ($c['ready_for_brief']) {
                $ready[] = $c;
            }
        }
        if ($ready !== []) {
            $out[] = self::item('send_brief', count($ready), self::target('creators', null, $ready[0]['market']), count($ready) === 1 ? $ready[0]['name'] : null, allowed: $this->canManage);
        }
        $unwritten = 0;
        foreach ($this->f['creators'] as $c) {
            $unwritten += $c['scripts'] === 0 || $c['scripts'] > $c['scripts_approved'] + $c['scripts_with_client'] ? 1 : 0;
        }
        $strategyDone = $steps[0]['state'] === StrategyStepState::DONE;
        if ($unwritten > 0 && ($strategyDone || $steps[1]['state'] !== StrategyStepState::NOT_STARTED)) {
            $out[] = self::item('open_scripts', $unwritten, self::target('scripts'));
        }
        if (! $strategyDone) {
            $rest = $this->f['strategy'];
            unset($rest['creators']);
            // Past the scripts, the marks are nobody's next work (ruling R13): what holds Strategy is a creator.
            $onlyCreators = $this->pastScripts() || array_unique(array_values($rest)) === [StrategyStepState::DONE];
            $out[] = self::item($onlyCreators ? 'open_creators' : 'open_strategy', 0, self::target($onlyCreators ? 'creators' : 'strategy'));
        }

        return $out;
    }

    /**
     * Work that waits for somebody else: the editor, the client, a creator.
     *
     * @return list<Item>
     */
    private function othersWork(): array
    {
        $out = [];
        $inBatch = [];
        $rows = ['editor' => [], 'client' => []];
        foreach ($this->f['batches'] as $b) {
            $mine = [];
            $waiting = 0;
            foreach ($this->liveItems($b) as $i) {
                $mine[$i['job']] = true;
                $waiting += $i['word'] === null ? 1 : 0;
            }
            if ($b['word'] === ClientAdBatchProgress::WITH_EDITOR) {
                $n = 0;
                foreach (array_keys($mine) as $job) {
                    $inBatch[$job] = true;
                    $n += $this->withEditor($job);
                }
                $rows['editor'][] = self::item('editor_fixes_client', $n, self::target('batch', $b['ulid']), batch: $b['name']);
            } elseif ($b['word'] === ClientAdBatchProgress::WITH_CLIENT) {
                $rows['client'][] = self::item('client_reviews', $waiting, self::target('batch', $b['ulid']), batch: $b['name']);
            }
        }
        array_push($out, ...$rows['editor'], ...$rows['client']);
        $making = 0;
        foreach ($this->jobs as $job) {
            if ($job['state'] === EditingJob::CHANGES_REQUESTED && ! isset($inBatch[$job['id']])) {
                $out[] = self::item('editor_fixes', $this->withEditor($job['id']), self::target('review', $job['ulid']), $this->creatorOf[$job['id']]);
            }
            $making += in_array($job['state'], [EditingJob::READY, EditingJob::EDITING], true) && ! $job['pool'] && ! $job['held'] ? 1 : 0;
        }
        if ($making > 0) {
            $out[] = self::item('editor_makes', $making, self::target('editing'));
        }
        $film = ['footage' => [], 'filming' => []];
        foreach ($this->f['creators'] as $c) {
            if ($c['briefed'] && ! in_array($c['footage'], [FootageSubmission::SUBMITTED, FootageSubmission::APPROVED], true)) {
                $film[$c['footage'] === FootageSubmission::REFILM_ASKED ? 'footage' : 'filming'][] = $c;
            }
        }
        foreach ($film as $step => $who) {
            if ($who !== []) {
                $item = self::item('creators_film', count($who), self::target('creators', null, $who[0]['market']), count($who) === 1 ? $who[0]['name'] : null);
                $item['step'] = $step;
                $out[] = $item;
            }
        }
        $scripts = array_sum(array_column($this->f['creators'], 'scripts_with_client'));
        if ($scripts > 0) {
            $out[] = self::item('client_reads_scripts', $scripts, self::target('scripts'));
        }

        return $out;
    }

    /** @return array{page: string, id: string|null, market: string|null} */
    private static function target(string $page, ?string $id = null, ?string $market = null): array
    {
        return ['page' => $page, 'id' => $id, 'market' => $market];
    }

    /**
     * @param  array{page: string, id: string|null, market: string|null}|null  $target
     * @return Item
     */
    private static function item(string $code, int $n, ?array $target, ?string $creator = null, ?string $batch = null, bool $allowed = true): array
    {
        return ['code' => $code, 'step' => self::STEP_OF[$code] ?? null, 'n' => $n, 'creator' => $creator, 'batch' => $batch, 'allowed' => $allowed, 'target' => $target];
    }

    // ---- one ad ----

    /** The ads of a job the editor has to bring (back) before it is resubmitted. */
    private function withEditor(int $jobId): int
    {
        return count(array_filter($this->jobs[$jobId]['ads'] ?? [], static fn (array $a): bool => in_array($a['state'], [EditingAd::CHANGES_REQUESTED, EditingAd::UPLOADED, EditingAd::EMPTY], true)));
    }

    /** @return RoundFact|null */
    private function openRound(int $jobId): ?array
    {
        foreach ($this->f['rounds'] as $r) {
            if ($r['job'] === $jobId && $r['open']) {
                return $r;
            }
        }

        return null;
    }

    /**
     * The ads the agency sent back in a round, each with the decision that did.
     *
     * @return array<int, int> ad id => decision id
     */
    private function sentBack(int $roundId): array
    {
        $out = [];
        foreach ($this->f['decisions'] as $d) {
            if ($d['round'] === $roundId && ! $d['approved']) {
                $out[$d['ad']] = $d['id'];
            }
        }

        return $out;
    }

    /** @param  AdFact  $ad */
    private function sentBackIn(array $ad, int $roundId): bool
    {
        return $ad['id'] !== null && isset($this->sentBack($roundId)[$ad['id']]);
    }

    /** @return DecisionFact|null the agency's first decision on this ad after that one */
    private function nextDecision(int $ad, int $decisionId): ?array
    {
        foreach ($this->decisions[$ad] ?? [] as $d) {
            if ($d['id'] > $decisionId) {
                return $d;
            }
        }

        return null;
    }

    private function approvedAfter(int $ad, int $decisionId): ?string
    {
        foreach ($this->decisions[$ad] ?? [] as $d) {
            if ($d['id'] > $decisionId && $d['approved']) {
                return $d['at'];
            }
        }

        return null;
    }

    /** @param  AdFact  $ad
     * @return DecisionFact|null */
    private function lastDecision(array $ad): ?array
    {
        $mine = $ad['id'] === null ? [] : ($this->decisions[$ad['id']] ?? []);

        return $mine === [] ? null : $mine[count($mine) - 1];
    }

    /**
     * Passed the agency: approved, or back only because of the CLIENT (its new version is part of the client's round).
     *
     * @param  AdFact  $ad
     */
    private function passed(array $ad): bool
    {
        if ($ad['state'] === EditingAd::APPROVED) {
            return true;
        }
        $last = $this->lastDecision($ad);

        return $last !== null && ! $last['approved'] && $last['round'] !== null && ($this->rounds[$last['round']]['reason'] ?? null) === EditingRound::REASON_CLIENT;
    }

    /**
     * Ruling R8: an ad the agency had approved is back in its review because the words of its hook changed.
     *
     * @param  AdFact  $ad
     */
    private function backForItsWords(array $ad): bool
    {
        return $ad['state'] === EditingAd::IN_REVIEW && $ad['hook_changed'] && ($this->lastDecision($ad)['approved'] ?? false);
    }

    /**
     * The items of a batch whose ad still counts (not retired).
     *
     * @param  BatchFact  $b
     * @return list<array{ad: int, job: int, send: int, word: string|null}>
     */
    private function liveItems(array $b): array
    {
        return array_values(array_filter($b['items'], fn (array $i): bool => isset($this->ads[$i['ad']])));
    }
}
