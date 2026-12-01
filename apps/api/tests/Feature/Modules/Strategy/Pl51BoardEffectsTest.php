<?php

declare(strict_types=1);

use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\CampaignAssignmentStateMachine;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\SharingFixtures as Sh;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S7 (ruling 9, D7, D9): the board and the tracker after a CLIENT answer. The only automatic card move is Invited -> Selected when
 * the creator is client-approved AND has accepted; back to Invited on an undo or "suggest another"; a card past Selected never moves and
 * the agency is told (the result carries `card_not_moved`, and S10 sends it as a warning). Break-reverts: pl-5-1-break-reverts.md.
 */

function pl51Slot(): array
{
    // A client answer now e-mails the agency (PL-5.1 S10): catch it, as every notifier test does.
    Mail::fake();
    $w = Sh::world();
    $c = F::invitee($w['campaign']);
    $a = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $c->id)->firstOrFail();

    return [$w, $a, F::slot($w, $c)];
}

function pl51Stage(CampaignAssignment $a): string
{
    return (string) F::card($a)->column?->stage_key;
}

function pl51Put(CampaignAssignment $a, string $stage): void
{
    $card = F::card($a);
    $card->forceFill(['column_id' => BoardColumn::query()->withoutGlobalScopes()->where('board_id', $card->board_id)->where('stage_key', $stage)->value('id')])->save();
}

function pl51Accept(CampaignAssignment $a): void
{
    // The reconcile after an accept is a queued job; PortalFixtures::armed() sets the queue to null, so run it inline here.
    config(['queue.default' => 'sync']);
    app(CampaignAssignmentStateMachine::class)->accept($a->refresh());
    Feature::activate('waves_enabled');
    Feature::activate('strategy_enabled');
    Feature::activate(CreatorsScriptsEnabled::NAME);
}

function pl51Client(array $w): ClientActor
{
    $p = Sh::person($w);

    return ClientActor::client($p->id, $p);
}

it('approved by the client AND accepted by the creator moves Invited to Selected, whichever comes second', function (): void {
    [$w, $a, $slot] = pl51Slot();
    $svc = app(ClientAnswerService::class);
    $client = pl51Client($w);

    // the client first, then the creator accepts
    $r = $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'approved', $client);
    expect($r['board'])->toBe(['moved' => false, 'card_not_moved' => null])->and(pl51Stage($a))->toBe('invited');
    pl51Accept($a);
    expect(pl51Stage($a))->toBe('selected');
});

it('an undo or "suggest another" brings a Selected card back to Invited', function (): void {
    [$w, $a, $slot] = pl51Slot();
    $svc = app(ClientAnswerService::class);
    $client = pl51Client($w);
    pl51Accept($a);
    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'approved', $client);
    expect(pl51Stage($a))->toBe('selected');

    $r = $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'withdrawn', $client);
    expect($r['board']['moved'])->toBeTrue()->and(pl51Stage($a))->toBe('invited');

    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'approved', $client);
    expect(pl51Stage($a))->toBe('selected');
    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'suggest_another', $client, 'Wrong audience');
    expect(pl51Stage($a))->toBe('invited');
});

it('a card past Selected never moves, and the result says so (the agency gets a warning)', function (): void {
    [$w, $a, $slot] = pl51Slot();
    $svc = app(ClientAnswerService::class);
    $client = pl51Client($w);
    pl51Accept($a);
    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'approved', $client);
    pl51Put($a, 'filming');

    $r = $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'withdrawn', $client);
    expect($r['board'])->toBe(['moved' => false, 'card_not_moved' => 'beyond_selected'])->and(pl51Stage($a))->toBe('filming');
    $r = $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'suggest_another', $client, 'No');
    expect($r['board']['card_not_moved'])->toBe('beyond_selected')->and(pl51Stage($a))->toBe('filming');
});

it('the creators step, the tracker row and the slot list agree after an approval and after its undo (D7)', function (): void {
    [$w, $a, $slot] = pl51Slot();
    $svc = app(ClientAnswerService::class);
    $client = pl51Client($w);
    pl51Accept($a);
    $row = fn (): string => (string) DB::table('wave_steps')->where('wave_id', $w['wave']->id)->where('step_key', 'ugc.creators')->value('status');
    $overall = fn (): ?string => StrategyFixtures::call($w['admin'], 'GET', F::url($w))->json('data.state.state');
    $market = fn (): ?string => StrategyFixtures::call($w['admin'], 'GET', F::url($w))->json('data.markets.0.state');

    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'approved', $client);
    $done = [$row(), $overall(), $market()];
    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'withdrawn', $client);
    $after = [$row(), $overall(), $market()];

    // The tracker row and the step state are the same words after the approval and after the undo (F1, D7); the market the creator is in
    // reads done, then in progress again.
    expect($done[0])->toBe($done[1])->and($after[0])->toBe($after[1])
        ->and($done[2])->toBe('done')->and($after[2])->toBe('in_progress');
});

it('section answers never mark a step done', function (): void {
    $w = Sh::world();
    $steps = DB::table('wave_steps')->orderBy('id')->get()->toArray();
    $c = pl51Client($w);
    $svc = app(ClientAnswerService::class);
    foreach (['usps' => null, 'personas' => $w['mk']['SK'], 'matrix' => $w['mk']['SK']] as $section => $market) {
        $svc->section($w['brand'], $w['wave'], $section, $market, hash('sha256', $section), 'approved', $c);
    }
    expect(WaveClientAnswer::query()->where('subject_kind', 'section')->count())->toBe(3)
        ->and(DB::table('wave_steps')->orderBy('id')->get()->toArray())->toEqual($steps);
});
