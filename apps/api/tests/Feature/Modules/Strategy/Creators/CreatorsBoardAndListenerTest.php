<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Boards\Enums\MovementTrigger;
use App\Modules\Boards\Models\BoardCardMovement;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Enums\CampaignApplicationStatus;
use App\Modules\Campaigns\Events\AssignmentTransitioned;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\CampaignAssignmentStateMachine;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Jobs\ReconcileWaveTrackerJob;
use App\Modules\Strategy\Listeners\ReconcileWaveTrackerOnAssignmentChange;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\WaveCreatorStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\SentryRecording;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.1 — the derived status table, the board rules (plan table rows), and the production listener's six conditions.
 */

/**
 * @param  array<string, mixed>  $w
 * @return TestResponse<Response>
 */
function pl31Decide(array $w, WaveCreator $slot, string $status = 'approved'): TestResponse
{
    $body = $status === 'approved' ? ['status' => 'approved', 'reason' => 'Said so by phone', 'client_name' => 'Anna'] : ['status' => 'suggest_another', 'reason' => 'Said so by phone', 'client_name' => 'Anna', 'comment' => 'someone else'];

    return S::call($w['admin'], 'POST', F::url($w, "{$slot->ulid}/decisions"), $body);
}

function pl31StageOf(CampaignAssignment $a): string
{
    return (string) F::card($a)->column?->stage_key;
}

function pl31PutInStage(CampaignAssignment $a, string $stage): void
{
    $card = F::card($a);
    $card->forceFill(['column_id' => BoardColumn::query()->withoutGlobalScopes()->where('board_id', $card->board_id)->where('stage_key', $stage)->value('id')])->save();
}

function pl31Accept(CampaignAssignment $a): void
{
    app(CampaignAssignmentStateMachine::class)->accept($a->refresh());
    // The reconcile is a queued job (PL-3.3, Part 0); on the sync queue Pennant flushes its in-memory state after a job, and the test
    // flags live only there. A real queue runs the job in another process, so arm them again.
    Feature::activate('waves_enabled');
    Feature::activate('strategy_enabled');
    Feature::activate(CreatorsScriptsEnabled::NAME);
}

/** @return array{0: array<string, mixed>, 1: CampaignAssignment, 2: WaveCreator} */
function pl31InvitedSlot(): array
{
    $w = F::world();
    $c = F::invitee($w['campaign']);
    $a = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $c->id)->firstOrFail();

    return [$w, $a, F::slot($w, $c)];
}

it('ST1: the status table has a row for EVERY assignment status and EVERY application status', function (): void {
    expect(array_keys(WaveCreatorStatus::ASSIGNMENT))->toEqualCanonicalizing(array_map(static fn ($c) => $c->value, AssignmentStatus::cases()))
        ->and(array_keys(WaveCreatorStatus::APPLICATION))->toEqualCanonicalizing(array_map(static fn ($c) => $c->value, CampaignApplicationStatus::cases()))
        ->and(array_unique(array_column(WaveCreatorStatus::ASSIGNMENT + WaveCreatorStatus::APPLICATION, 0)))->each->toBeIn(WaveCreatorStatus::ALL);
});

it('BR1: approved first, accepted later: the accept moves the card Invited to Selected (row 3)', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();

    pl31Decide($w, $slot)->assertCreated()->assertJsonPath('meta.card_moved', false);
    expect(pl31StageOf($a))->toBe('invited');

    pl31Accept($a);
    expect(pl31StageOf($a))->toBe('selected');
});

it('BR2: accepted first, approved later: the decision moves the card to Selected (row 7)', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    pl31Accept($a);
    $before = pl31StageOf($a);

    pl31Decide($w, $slot)->assertCreated()->assertJsonPath('meta.card_moved', true);
    expect(pl31StageOf($a))->toBe('selected')->and($before)->not->toBe('selected');
});

it('BR3: Suggest another sends a Selected card back to Invited (row 8) and an accept over it does nothing', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    pl31Accept($a);
    pl31Decide($w, $slot)->assertCreated();
    pl31Decide($w, $slot, 'suggest_another')->assertCreated()->assertJsonPath('meta.card_moved', true);
    expect(pl31StageOf($a))->toBe('invited');

    $assignment = $a->refresh();
    event(new AssignmentTransitioned($assignment, AssignmentStatus::Invited, AssignmentStatus::Accepted, AuditAction::AssignmentAccepted));
    expect(pl31StageOf($a))->toBe('invited');

    // Events, not a schedule: a card the agency put in Selected by hand stays there when an accept event arrives.
    pl31PutInStage($a, 'selected');
    event(new AssignmentTransitioned($assignment, AssignmentStatus::Invited, AssignmentStatus::Accepted, AuditAction::AssignmentAccepted));
    expect(pl31StageOf($a))->toBe('selected');
});

it('BR4: Filming or later: the card is NOT moved by a decision, which says so (beyond_selected)', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    pl31Accept($a);
    pl31PutInStage($a, 'filming');

    pl31Decide($w, $slot, 'suggest_another')->assertCreated()->assertJsonPath('meta.card_moved', false)->assertJsonPath('meta.card_not_moved', 'beyond_selected');
    expect(pl31StageOf($a))->toBe('filming');
    pl31Decide($w, $slot)->assertCreated();
    expect(pl31StageOf($a))->toBe('filming');
});

it('BR5: Remove from Selected sends the card back to Invited; from Filming or later it is refused and nothing changes', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    pl31Accept($a);
    pl31Decide($w, $slot)->assertCreated();
    expect(pl31StageOf($a))->toBe('selected');

    pl31PutInStage($a, 'filming');
    S::call($w['admin'], 'DELETE', F::url($w, $slot->ulid))->assertStatus(422)->assertJsonPath('errors.0.code', 'wave_creator.remove_blocked_in_work');
    S::call($w['admin'], 'POST', F::url($w, "{$slot->ulid}/replace"), ['creator' => F::applicant($w['campaign'])->ulid])->assertStatus(422);
    expect(WaveCreator::query()->whereKey($slot->id)->exists())->toBeTrue()->and(pl31StageOf($a))->toBe('filming');

    pl31PutInStage($a, 'selected');
    S::call($w['admin'], 'DELETE', F::url($w, $slot->ulid))->assertOk();
    expect(pl31StageOf($a))->toBe('invited')->and(WaveCreator::query()->whereKey($slot->id)->exists())->toBeFalse();
});

it('BR6: a rule move writes ONE movement row (triggered by an event, no user text) and one card_moved audit row with ids only', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    pl31Accept($a);
    $moves = BoardCardMovement::query()->count();
    pl31Decide($w, $slot)->assertCreated();

    $row = BoardCardMovement::query()->latest('id')->firstOrFail();
    $audit = F::lastAudit('wave_creator.card_moved');
    expect(BoardCardMovement::query()->count())->toBe($moves + 1)
        ->and($row->triggered_by)->toBe(MovementTrigger::Event)
        ->and($row->triggered_event_key)->toBe('wave_creator.selected')
        ->and(json_encode($audit->metadata))->not->toContain('Anna')
        ->and(F::meta('wave_creator.card_moved', 'trigger'))->toBe('decision');
});

it('L1: flags off: the listener runs ZERO queries, for the accept event and for any other', function (): void {
    [$w, $a] = pl31InvitedSlot();
    $queries = [];
    foreach ([[], ['strategy_enabled'], ['waves_enabled']] as $off) {
        Feature::activate('strategy_enabled');
        Feature::activate('waves_enabled');
        Feature::activate(CreatorsScriptsEnabled::NAME);
        if ($off === []) {
            Feature::deactivate(CreatorsScriptsEnabled::NAME);
        }
        foreach ($off as $f) {
            Feature::deactivate($f);
        }
        $event = new AssignmentTransitioned($a->refresh(), AssignmentStatus::Invited, AssignmentStatus::Accepted, AuditAction::AssignmentAccepted);
        DB::flushQueryLog();
        DB::enableQueryLog();
        (new ReconcileWaveTrackerOnAssignmentChange)->handle($event);
        $queries[] = count(DB::getQueryLog());
        DB::disableQueryLog();
    }
    expect($queries)->toBe([0, 0, 0]);
});

it('L2: a normal campaign: with all three flags on, the accept writes exactly the statements it writes with them off, and the listener adds ONE read', function (): void {
    $w = F::world(linked: false);
    $run = static function () use ($w): array {
        $c = F::invitee($w['campaign']);
        $a = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $c->id)->firstOrFail();
        $log = [];
        DB::listen(static function ($q) use (&$log): void {
            $log[] = $q->sql;
        });
        $result = app(CampaignAssignmentStateMachine::class)->accept($a);

        return [$log, $result->status, DB::table('board_cards')->where('assignment_id', $a->id)->value('column_id') !== null];
    };

    $sentry = SentryRecording::install();
    Feature::deactivate(CreatorsScriptsEnabled::NAME);
    [$off, $statusOff] = $run();
    Feature::activate(CreatorsScriptsEnabled::NAME);
    [$on, $statusOn] = $run();

    $writes = static fn (array $log): array => array_values(array_filter($log, static fn ($q) => preg_match('/^\s*(insert|update|delete)/i', $q) === 1));
    $own = static fn ($q) => str_starts_with($q, 'select "id" from "waves" where "campaign_id"');
    $sentry->flush();
    SentryRecording::reset();
    expect($sentry->bodies)->toBe([])->and($statusOn)->toBe($statusOff)->and($writes($on))->toBe($writes($off))
        ->and(count(array_filter($on, $own)))->toBe(1)->and(count(array_filter($off, $own)))->toBe(0)
        ->and(WaveCreator::query()->count())->toBe(0)->and(DB::table('wave_creator_decisions')->count())->toBe(0);
});

it('L3: an exception inside the listener leaves the accept committed and is reported with ids only', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    pl31Decide($w, $slot)->assertCreated();
    $sentry = SentryRecording::install();

    try {
        // Break the deferred work: the lookup it runs under the wave lock fails.
        DB::statement('ALTER TABLE wave_creators RENAME TO wave_creators_gone');
        pl31Accept($a);
        DB::statement('ALTER TABLE wave_creators_gone RENAME TO wave_creators');
        $sentry->flush();

        expect(CampaignAssignment::query()->withoutGlobalScopes()->whereKey($a->id)->value('status'))->toBe(AssignmentStatus::Accepted)
            ->and($sentry->bodies)->not->toBeEmpty();
        $body = implode("\n", $sentry->bodies);
        expect($body)->toContain('wave tracker reconcile on assignment change failed')->and($body)->toContain("assignment_id={$a->id}")
            ->and($body)->not->toContain('Anna');
    } finally {
        SentryRecording::reset();
    }
});

it('L4: the work runs only AFTER the accept transaction commits, inside the accept never', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    pl31Decide($w, $slot)->assertCreated();
    $a->refresh();

    $seen = null;
    DB::listen(static function ($q) use (&$seen): void {
        if ($seen === null && str_contains($q->sql, 'update "board_cards"')) {
            $seen = DB::transactionLevel();
        }
    });
    DB::beginTransaction();
    try {
        app(CampaignAssignmentStateMachine::class)->accept($a);
        // Still inside the caller's own transaction: nothing may have moved the card yet.
        expect(pl31StageOf($a))->not->toBe('selected');
    } finally {
        DB::commit();
    }
    expect(pl31StageOf($a))->toBe('selected');
});

it('L5: the listener needs no agency tenancy context (the creator accepts on their own request)', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    pl31Decide($w, $slot)->assertCreated();
    app()->forgetInstance('tenancy.agency');
    if (class_exists(TenancyContext::class)) {
        app(TenancyContext::class)->forget();
    }

    pl31Accept($a);
    expect(pl31StageOf($a))->toBe('selected');
});

it('B37: every write to wave_creators and wave_creator_decisions in the Strategy module is inside WaveCreatorGuard::transaction (source check)', function (): void {
    $allowed = ['WaveCreatorService.php', 'WaveCreatorDecisionService.php'];
    $writers = [];
    foreach (glob(app_path('Modules/Strategy/*/*.php')) ?: [] as $file) {
        // PL-5.1 S2: the reader `ClientAnswers::creatorPurge` holds the delete that WaveCreatorService used to hold; it is called only
        // from WaveCreatorService, inside its guarded transaction (pinned by Pl51ReaderSeamTest).
        if (basename($file) === 'ClientAnswers.php') {
            continue;
        }
        $src = (string) file_get_contents($file);
        if (preg_match('/WaveCreator(Decision)?::(query\(\)->)?(create|insert|upsert|updateOrCreate)|WaveCreator(Decision)?::query\(\)->[^;]*->(delete|update)\(/', $src) === 1) {
            $writers[] = basename($file);
            // A file that writes must open the wave-locked transaction, once per public writer.
            expect(substr_count($src, 'WaveCreatorGuard::transaction('))->toBeGreaterThanOrEqual(1, basename($file));
        }
    }
    expect(array_diff($writers, $allowed))->toBe([]);
});

function pl33Row(array $w, string $key): array
{
    $r = DB::table('wave_steps')->where('wave_id', $w['wave']->id)->where('step_key', $key)->sole();
    $r = (array) $r;

    return [$r['status'], $r['status_source']];
}

it('L6 (PL-3.3): ANY assignment event, not only the accept, recomputes step 5 and rule F1 writes ugc.creators', function (): void {
    [$w, $a] = pl31InvitedSlot();
    // The slot was written by a fixture, not through the service: the tracker has not heard of it.
    expect(pl33Row($w, 'ugc.creators'))->toBe(['not_started', 'system']);

    app(CampaignAssignmentStateMachine::class)->decline($a->refresh());
    expect(pl33Row($w, 'ugc.creators'))->toBe(['in_progress', 'system']);
});

it('L7 (PL-3.3): with the sprint flag off the same event writes no tracker row and the listener runs no query', function (): void {
    [$w, $a] = pl31InvitedSlot();
    Feature::deactivate(CreatorsScriptsEnabled::NAME);
    app(CampaignAssignmentStateMachine::class)->decline($a->refresh());
    expect(pl33Row($w, 'ugc.creators'))->toBe(['not_started', 'system']);
});

it('L8 (PL-3.3): a failure in the tracker part leaves the accept committed and is reported to Sentry (ids only)', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    $sentry = SentryRecording::install();

    try {
        DB::statement('ALTER TABLE wave_steps RENAME TO wave_steps_gone');
        pl31Accept($a);
        DB::statement('ALTER TABLE wave_steps_gone RENAME TO wave_steps');
        $sentry->flush();

        expect(CampaignAssignment::query()->withoutGlobalScopes()->whereKey($a->id)->value('status'))->toBe(AssignmentStatus::Accepted)
            ->and($sentry->bodies)->not->toBeEmpty()
            ->and(implode("\n", $sentry->bodies))->toContain("assignment_id={$a->id}");
    } finally {
        SentryRecording::reset();
    }
});

it('L9 (PL-3.3): every assignment and application status has a row in the listener coverage table (a new case forces a decision)', function (): void {
    expect(array_keys(ReconcileWaveTrackerOnAssignmentChange::COVERAGE['assignment']))->toEqualCanonicalizing(array_map(static fn ($c) => $c->value, AssignmentStatus::cases()))
        ->and(array_keys(ReconcileWaveTrackerOnAssignmentChange::COVERAGE['application']))->toEqualCanonicalizing(array_map(static fn ($c) => $c->value, CampaignApplicationStatus::cases()));
});

it('L10 (PL-3.3, Part 0): the accept request only QUEUES the reconcile (ids only); the wave lock is taken by the job, never in the request', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    Queue::fake();

    app(CampaignAssignmentStateMachine::class)->accept($a->refresh());

    Queue::assertPushed(ReconcileWaveTrackerJob::class, fn ($j) => $j->waveId === $w['wave']->id && $j->creatorId === $slot->creator_id && $j->isAccept === true && $j->assignmentId === $a->id);
    // Nothing of the tracker work ran in the request: the row is as the fixture left it.
    expect(pl33Row($w, 'ugc.creators'))->toBe(['not_started', 'system']);

    (new ReconcileWaveTrackerJob($w['wave']->id, $slot->creator_id, true, $a->id))->handle();
    expect(pl33Row($w, 'ugc.creators')[1])->toBe('system')->and(pl33Row($w, 'ugc.creators')[0])->not->toBe('not_started');
});

it('L10b: the queued job is a no-op when the sprint flag was turned off before it ran', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    Feature::deactivate(CreatorsScriptsEnabled::NAME);
    DB::flushQueryLog();
    DB::enableQueryLog();
    (new ReconcileWaveTrackerJob($w['wave']->id, $slot->creator_id, true, $a->id))->handle();
    $ran = count(DB::getQueryLog());
    DB::disableQueryLog();
    // Not just "the row did not change": the job reads and writes nothing at all once the flag is off.
    expect($ran)->toBe(0)->and(pl33Row($w, 'ugc.creators'))->toBe(['not_started', 'system']);
});

it('L15 (close-out): the queued job needs no agency tenancy context (a worker has none) and still does the work', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    app(TenancyContext::class)->forget();

    (new ReconcileWaveTrackerJob($w['wave']->id, $slot->creator_id, true, $a->id))->handle();

    expect(pl33Row($w, 'ugc.creators')[0])->not->toBe('not_started');
});

it('L11 (close-out): with ANY of the three flags off, nothing is dispatched, even for a campaign a wave uses', function (): void {
    [$w, $a] = pl31InvitedSlot();
    Queue::fake();
    foreach ([[CreatorsScriptsEnabled::NAME], ['strategy_enabled'], ['waves_enabled']] as $off) {
        Feature::activate('strategy_enabled');
        Feature::activate('waves_enabled');
        Feature::activate(CreatorsScriptsEnabled::NAME);
        foreach ($off as $f) {
            Feature::deactivate($f);
        }
        (new ReconcileWaveTrackerOnAssignmentChange)->handle(new AssignmentTransitioned($a->refresh(), AssignmentStatus::Invited, AssignmentStatus::Accepted, AuditAction::AssignmentAccepted));
    }
    Queue::assertNothingPushed();
});

it('L12 (close-out): the job is dispatched only AFTER the campaign transaction commits, with ids only', function (): void {
    [$w, $a, $slot] = pl31InvitedSlot();
    Queue::fake();

    DB::beginTransaction();
    try {
        app(CampaignAssignmentStateMachine::class)->accept($a->refresh());
        Queue::assertNothingPushed();
    } finally {
        DB::commit();
    }

    Queue::assertPushed(ReconcileWaveTrackerJob::class, 1);
    Queue::assertPushed(ReconcileWaveTrackerJob::class, function (ReconcileWaveTrackerJob $job): bool {
        // Four integers and a boolean: no model, no name, no text.
        $properties = array_filter(get_object_vars($job), static fn ($v, $k) => in_array($k, ['waveId', 'creatorId', 'isAccept', 'assignmentId'], true), ARRAY_FILTER_USE_BOTH);

        return count($properties) === 4 && collect($properties)->every(static fn ($v) => is_int($v) || is_bool($v));
    });
});

it('L13 (close-out): a normal campaign (no wave uses it) dispatches no job and the listener stops after its one read', function (): void {
    $w = F::world(linked: false);
    $c = F::invitee($w['campaign']);
    $a = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $c->id)->firstOrFail();
    Queue::fake();
    $reads = 0;
    DB::listen(static function ($q) use (&$reads): void {
        if (str_starts_with($q->sql, 'select "id" from "waves" where "campaign_id"')) {
            $reads++;
        }
    });

    app(CampaignAssignmentStateMachine::class)->accept($a);

    Queue::assertNothingPushed();
    expect($reads)->toBe(1);
});

it('L14 (close-out): the job is bounded (3 tries, backoff 5 s then 30 s, 60 s timeout, default queue) and a final failure reports ids only', function (): void {
    $job = new ReconcileWaveTrackerJob(7, 8, true, 9);
    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([5, 30])->and($job->timeout)->toBe(60)->and($job->queue)->toBeNull();

    $sentry = SentryRecording::install();
    try {
        $job->failed(new RuntimeException('could not lock for Anna Horvathova <b>x</b>'));
        $sentry->flush();
        $body = implode("\n", $sentry->bodies);
        expect($sentry->bodies)->not->toBeEmpty()
            ->and($body)->toContain('assignment_id=9')->and($body)->toContain('creator_id=8')->and($body)->toContain('wave_id=7')
            ->and($body)->not->toContain('Anna')->and($body)->not->toContain('could not lock');
    } finally {
        SentryRecording::reset();
    }
});
