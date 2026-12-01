<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptVersion;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\PortalFixtures;
use Tests\Support\SharingFixtures as Sh;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S3 + S4: client answers (rulings 2 to 8) and frozen concept copies (ruling 6). Break-reverts: pl-5-1-break-reverts.md.
 */

/** @return array{0: array<string, mixed>, 1: string, 2: ClientAnswerService, 3: ClientActor, 4: ClientActor} */
function pl51Concept(): array
{
    $w = Sh::world();
    $id = C::make($w, C::persona($w), ['hook' => 'Old hook']);
    Sh::concept($w, $id)->assertOk();
    $anna = Sh::person($w);
    $boris = PortalFixtures::person($w['brand'], 'Boris', 'boris@client.example.test');

    return [$w, $id, app(ClientAnswerService::class), ClientActor::client($anna->id, $anna), ClientActor::client($boris->id, $boris)];
}

it('makes a frozen copy when a concept is put forward, and the copy never changes with later edits (D5)', function (): void {
    [$w, $id] = pl51Concept();
    $concept = WaveConcept::query()->where('ulid', $id)->firstOrFail();
    $copy = ConceptVersions::latest($concept) ?? throw new RuntimeException('The concept has no frozen copy.');
    expect((int) $copy->number)->toBe(1)->and($copy->made_reason)->toBe('tick')
        ->and(ConceptVersions::changedSince($concept, $copy))->toBeFalse();

    S::call($w['staff'], 'PATCH', S::u($w, "concepts/{$id}"), ['hook' => 'New hook'])->assertOk();
    $concept->refresh();
    expect(WaveConceptVersion::query()->findOrFail($copy->id)->content['hook'])->toBe('Old hook')
        ->and(ConceptVersions::changedSince($concept, ConceptVersions::latest($concept)))->toBeTrue();
    expect(fn () => WaveConceptVersion::query()->findOrFail($copy->id)->update(['content_hash' => str_repeat('a', 64)]))->toThrow(LogicException::class);
});

it('keeps an approval approved after an edit, and shows "changed since approval" from the hash (D5)', function (): void {
    [$w, $id, $svc, $anna] = pl51Concept();
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'approved', $anna);
    S::call($w['staff'], 'PATCH', S::u($w, "concepts/{$id}"), ['hook' => 'Edited after approval'])->assertOk();

    $concept = WaveConcept::query()->where('ulid', $id)->firstOrFail();
    expect($concept->status->value)->toBe('approved')
        ->and(ConceptVersions::changedSince($concept, ConceptVersions::latest($concept)))->toBeTrue()
        ->and(ClientAnswers::conceptNewest($concept->id)?->status->value)->toBe('approved');
});

it('stores who answered, takes the latest answer of any client person, and keeps every answer (rulings 2, 3)', function (): void {
    [$w, $id, $svc, $anna, $boris] = pl51Concept();
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'approved', $anna);
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'changes_requested', $boris, 'Shorter hook please');

    $concept = WaveConcept::query()->where('ulid', $id)->firstOrFail();
    $newest = ClientAnswers::conceptNewest($concept->id) ?? throw new RuntimeException('The concept has no answer.');
    expect($concept->status->value)->toBe('changes_requested')
        ->and($newest->client_name)->toBe('Boris')->and($newest->source)->toBe('client')->and($newest->comment)->toBe('Shorter hook please');
    $history = ClientAnswers::conceptHistory($concept->id);
    expect($history->pluck('client_name')->all())->toBe(['Boris', 'Anna'])
        ->and(WaveClientAnswer::query()->where('by_kind', 'client')->whereNotNull('client_person_id')->count())->toBe(2);
});

it('undoes and changes an answer: each is recorded, the concept goes back to awaiting, an undo of nothing writes nothing (ruling 3)', function (): void {
    [$w, $id, $svc, $anna] = pl51Concept();
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'approved', $anna);
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'approved', $anna); // the same answer again: nothing new
    expect(WaveClientAnswer::query()->count())->toBe(1);

    $out = $svc->concept($w['brand'], $w['wave'], $id, 1, 'withdrawn', $anna);
    $concept = WaveConcept::query()->where('ulid', $id)->firstOrFail();
    expect($out['written'])->toBeTrue()->and($concept->status->value)->toBe('awaiting')
        ->and(ClientAnswers::conceptNewest($concept->id))->toBeNull()
        ->and(AuditLog::query()->where('action', 'wave_client_answer.withdrawn')->count())->toBe(1);

    expect($svc->concept($w['brand'], $w['wave'], $id, 1, 'withdrawn', $anna)['written'])->toBeFalse()
        ->and(WaveClientAnswer::query()->count())->toBe(2);
});

it('only an answer on the newest copy counts: "Send new version" makes copy 2 and refuses copy 1 with a message the web can show (D1, ruling 6)', function (): void {
    [$w, $id, $svc, $anna] = pl51Concept();
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'approved', $anna);
    S::call($w['staff'], 'PATCH', S::u($w, "concepts/{$id}"), ['hook' => 'Second hook'])->assertOk();
    $svc->sendNewConceptVersion($w['brand'], $w['wave'], $id, $w['manager']);

    $concept = WaveConcept::query()->where('ulid', $id)->firstOrFail();
    expect((int) ConceptVersions::latest($concept)?->number)->toBe(2)->and($concept->status->value)->toBe('awaiting')
        ->and(ClientAnswers::conceptNewest($concept->id))->toBeNull();

    try {
        $svc->concept($w['brand'], $w['wave'], $id, 1, 'approved', $anna);
        $this->fail('a stale copy must be refused');
    } catch (StrategyRuleViolation $e) {
        expect($e->status)->toBe(409)->and($e->errorCode)->toBe('concept.version_changed')->and($e->meta['latest'] ?? null)->toBe(2);
    }
    $svc->concept($w['brand'], $w['wave'], $id, 2, 'approved', $anna);
    expect(WaveConcept::query()->where('ulid', $id)->firstOrFail()->status->value)->toBe('approved')
        ->and(WaveClientAnswer::query()->count())->toBe(2);
    // sending again with nothing changed makes no third copy
    $svc->sendNewConceptVersion($w['brand'], $w['wave'], $id, $w['manager']);
    expect(WaveConceptVersion::query()->count())->toBe(2);
});

it('retries are safe: the same request id writes once', function (): void {
    [$w, $id, $svc, $anna] = pl51Concept();
    $rid = '0b0e6c3e-4a53-4d1f-9a55-0f7e0f6c1a11';
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'changes_requested', $anna, 'Why not blue', $rid);
    $again = $svc->concept($w['brand'], $w['wave'], $id, 1, 'changes_requested', $anna, 'Why not blue', $rid);
    expect($again['written'])->toBeFalse()->and(WaveClientAnswer::query()->count())->toBe(1);
});

it('requires a reason for "request changes" and "suggest another", as the first comment of the thread (ruling 4, 10)', function (): void {
    [$w, $id, $svc, $anna] = pl51Concept();
    expect(fn () => $svc->concept($w['brand'], $w['wave'], $id, 1, 'changes_requested', $anna))->toThrow(StrategyRuleViolation::class);
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'changes_requested', $anna, 'Too long');
    $answer = WaveClientAnswer::query()->firstOrFail();
    expect($answer->reason_comment_id)->not->toBeNull()
        ->and(DB::table('wave_client_comments')->where('id', $answer->reason_comment_id)->value('is_reason'))->toBeTruthy();
});

it('an agency user can never create a row that reads as a client answer (ruling 8)', function (): void {
    [$w, $id, $svc] = pl51Concept();
    // a reason is required
    expect(fn () => $svc->concept($w['brand'], $w['wave'], $id, null, 'approved', ClientActor::agency($w['manager'], null, 'Anna')))->toThrow(StrategyRuleViolation::class);
    $svc->concept($w['brand'], $w['wave'], $id, null, 'approved', ClientActor::agency($w['manager'], 'Said yes on the phone', 'Anna at the client'));

    $row = WaveClientAnswer::query()->firstOrFail();
    expect($row->by_kind)->toBe('agency_on_behalf')->and($row->client_person_id)->toBeNull()
        ->and($row->recorded_by_user_id)->toBe($w['manager']->id)->and($row->behalf_reason)->toBe('Said yes on the phone');
    expect(ClientAnswers::conceptNewest(WaveConcept::query()->firstOrFail()->id)?->source)->toBe('agency');
    // a client-kind row with an agency user is refused by the model's own factory too: ClientActor::agency never reads as a client
    expect(ClientActor::agency($w['manager'], 'x')->isClient())->toBeFalse();
    expect(WaveClientAnswer::query()->where('by_kind', 'client')->count())->toBe(0);
});

it('audit rows of an answer carry literal keys: ids, words and numbers, never a name or a reason (ruling 8)', function (): void {
    [$w, $id, $svc, $anna] = pl51Concept();
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'changes_requested', $anna, 'SECRET-REASON-TEXT');
    $row = AuditLog::query()->where('action', 'wave_client_answer.recorded')->firstOrFail();
    $meta = $row->metadata ?? [];
    expect(array_keys($meta))->toBe(['wave', 'market', 'subject', 'item', 'ref', 'by', 'status', 'previous_status', 'copy', 'has_comment']);
    $whole = (string) json_encode($row->toArray());
    foreach (['SECRET-REASON-TEXT', 'Anna'] as $secret) {
        expect($whole)->not->toContain($secret);
    }
});

it('creator answers: approve, suggest another needs a reason, the newest answer decides, undo reads as no answer', function (): void {
    $w = Sh::world();
    $slot = F::slot($w, F::invitee($w['campaign']));
    $svc = app(ClientAnswerService::class);
    $anna = Sh::person($w);
    $actor = ClientActor::client($anna->id, $anna);

    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'approved', $actor);
    expect(ClientAnswers::creatorNewest($slot->id)?->status)->toBe(CreatorDecisionStatus::Approved);
    expect(fn () => $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'suggest_another', $actor))->toThrow(StrategyRuleViolation::class);
    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'suggest_another', $actor, 'Wrong audience');
    expect(ClientAnswers::creatorNewest($slot->id)?->status)->toBe(CreatorDecisionStatus::SuggestAnother);
    $svc->creator($w['brand'], $w['wave'], $slot->ulid, 'withdrawn', $actor);
    expect(ClientAnswers::creatorNewest($slot->id)?->status)->toBe(CreatorDecisionStatus::Withdrawn)
        ->and(ClientAnswers::creatorApprovedByWave($w['wave']->id))->toBe([$slot->id => false])
        ->and(ClientAnswers::creatorHistory($slot->id)->pluck('answer_status')->all())->toBe(['withdrawn', 'suggest_another', 'approved']);
});

it('section answers are only recorded and shown, and never touch a step (ruling 5)', function (): void {
    $w = Sh::world();
    $svc = app(ClientAnswerService::class);
    $anna = Sh::person($w);
    $before = DB::table('wave_steps')->get()->toArray();

    $out = $svc->section($w['brand'], $w['wave'], 'usps', null, hash('sha256', 'x'), 'approved', ClientActor::client($anna->id, $anna));
    expect($out['written'])->toBeTrue()
        ->and(ClientAnswers::currentSectionAnswer($w['wave']->id, 'usps', null)?->status)->toBe('approved')
        ->and(DB::table('wave_steps')->get()->toArray())->toEqual($before);
});
