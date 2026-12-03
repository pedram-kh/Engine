<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersion;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 Q1: after the send the client's answer on the creator, and on the script versions that were sent, is locked. A NEW script
 * version is a new subject: it can be sent to the client and approved, and "Send update" then delivers it.
 */

function lockedAnswer(callable $call): string
{
    try {
        $call();
    } catch (StrategyRuleViolation $e) {
        return $e->errorCode;
    }

    return 'not refused';
}

it('after the send, an answer on the creator and on the sent script version is refused with a plain code, in every form', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    F::allFlags();
    $svc = app(ClientAnswerService::class);
    $answers = WaveClientAnswer::query()->count();

    foreach (['approved', 'suggest_another', 'withdrawn'] as $status) {
        // Recorded on the client's behalf (the agency) and by a client person: both go through the one writer.
        expect(lockedAnswer(fn () => $svc->creator($w['brand'], $w['wave'], $w['slot']->ulid, $status, ClientActor::agency($w['admin'], 'on the phone'), 'because')))->toBe('answer.locked_after_send');
    }
    foreach (['approved', 'changes_requested', 'withdrawn'] as $status) {
        expect(lockedAnswer(fn () => $svc->script($w['brand'], $w['wave'], $w['script']->ulid, 1, $status, ClientActor::agency($w['admin'], 'on the phone'), 'because')))->toBe('answer.locked_after_send');
    }

    expect(WaveClientAnswer::query()->count())->toBe($answers);
});

it('a NEW script version can still be sent and approved after the send; "Send update" delivers it, and it then locks too', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    F::allFlags();

    // Nothing new yet: there is nothing to send.
    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/update'))->assertStatus(409)->assertJsonPath('errors.0.code', 'handoff.no_update_pending');

    $v2 = F::newApprovedVersion($w, $w['script'], 'A better line');
    expect($v2->number)->toBe(2);

    $node = F::as($w['admin'])->getJson(CreatorFixtures::url($w))->assertOk()->json('data.markets.0.slots.0.handoff');
    expect($node['update_pending'])->toBeTrue()->and($node['version'])->toBe(1);

    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/update'))->assertOk();
    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    $second = HandoffBriefVersion::query()->where('brief_id', $brief->id)->where('number', 2)->firstOrFail();
    expect($brief->current_version)->toBe(2)
        ->and($second->kind)->toBe('update')
        ->and(HandoffBriefVersionScript::query()->where('version_id', $second->id)->firstOrFail()->changed)->toBeTrue();

    // Sent again: nothing pending, and version 2 is now locked as well.
    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/update'))->assertStatus(409);
    F::allFlags();
    expect(lockedAnswer(fn () => app(ClientAnswerService::class)->script($w['brand'], $w['wave'], $w['script']->ulid, 2, 'changes_requested', ClientActor::agency($w['admin'], 'x'), 'no')))->toBe('answer.locked_after_send');
});

it('before the send nothing is locked: the answer can still change', function (): void {
    $w = F::ready();
    F::allFlags();

    app(ClientAnswerService::class)->creator($w['brand'], $w['wave'], $w['slot']->ulid, 'suggest_another', ClientActor::agency($w['admin'], 'on the phone'), 'another please');

    expect(WaveClientAnswer::query()->where('status', 'suggest_another')->count())->toBe(1);
});
