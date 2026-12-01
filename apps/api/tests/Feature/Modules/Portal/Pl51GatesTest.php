<?php

declare(strict_types=1);

use App\Modules\Strategy\Mail\ClientActivityMail;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptVersionImage;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\PortalJson;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S14: the gates of the plan's threat table (B12) that no other file already holds. Held elsewhere: T1/T2/T14 the wall for
 * writes (PortalWallTest, Pl51PortalWriteTest "same 404"), T3 CSRF (Pl51PortalWriteTest, PortalThreatGatesTest), T4 retry and T5 stale
 * copy (Pl51PortalWriteTest, Pl51CommentsTest), T6 the lock (Pl51AnswersTest, Pl51RaceTest-style order tests), T7/T8 plain text and
 * T9 limits (Pl51CommentsTest), T16 person deletion (Pl51ErasureTest), T18 batching (Pl51NotificationsTest). Break-reverts: pl-5-1-break-reverts.md.
 */

const PL51G_TOKEN = 'ZQX-GATE-TOKEN-7731';

function pl51gConcept(array $w): array
{
    return $w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts")->assertOk()->json('data.0');
}

/** @return TestResponse<Response> */
function pl51gComment(array $w, string $body = 'A comment'): TestResponse
{
    $c = pl51gConcept($w);

    return $w['anna']->post("waves/{$w['wave']->ulid}/comments", ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id'], 'body' => $body, 'request_id' => (string) Str::uuid()]);
}

/** @return TestResponse<Response> */
function pl51gAnswer(array $w, string $status = 'changes_requested', string $reason = 'Please shorten it'): TestResponse
{
    $c = pl51gConcept($w);
    $copy = (int) DB::table('wave_concept_versions')->join('wave_concepts as c', 'c.id', '=', 'wave_concept_versions.concept_id')->where('c.ulid', $c['id'])->max('wave_concept_versions.number');

    return $w['anna']->post("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts/{$c['id']}/answer", ['status' => $status, 'copy' => $copy, 'request_id' => (string) Str::uuid()] + ($status === 'changes_requested' ? ['reason' => $reason] : []));
}

it('T13 every portal write is refused, and writes nothing, when the person is removed, the brand archived, the agency suspended or the flag off', function (): void {
    Mail::fake();
    $w = PortalWorld::build();
    pl51gConcept($w); // signed in and working
    $count = fn (): array => [DB::table('wave_client_comments')->count(), DB::table('wave_client_answers')->count()];
    $before = $count();

    $cases = [
        'removed person' => [fn () => DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::ANNA)->update(['status' => 'removed']), fn () => DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::ANNA)->update(['status' => 'active'])],
        'archived brand' => [fn () => DB::table('brands')->where('id', $w['brand']->id)->update(['deleted_at' => now()]), fn () => DB::table('brands')->where('id', $w['brand']->id)->update(['deleted_at' => null])],
        'suspended agency' => [fn () => DB::table('agencies')->where('id', $w['agency']->id)->update(['suspended_at' => now()]), fn () => DB::table('agencies')->where('id', $w['agency']->id)->update(['suspended_at' => null])],
        'flag off' => [fn () => Feature::deactivate('portal_enabled'), fn () => Feature::activate('portal_enabled')],
    ];
    $concept = pl51gConcept($w);
    foreach ($cases as $name => [$break, $mend]) {
        // A refused request ends the session, so each case signs in afresh and only then breaks its one thing.
        Cache::flush();
        $w['anna']->signIn($w['key'], Pl42WalkSeeder::ANNA)->assertOk();
        app('auth')->forgetGuards();
        $break();
        $c = $w['anna']->post("waves/{$w['wave']->ulid}/comments", ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $concept['id'], 'body' => 'x', 'request_id' => (string) Str::uuid()]);
        $a = $w['anna']->post("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts/{$concept['id']}/answer", ['status' => 'approved', 'copy' => 1, 'request_id' => (string) Str::uuid()]);
        // 401 exactly: the access middleware itself refuses (a 404 would mean a later layer did, which would hide a removed middleware line).
        expect([$name, $c->getStatusCode()])->toBe([$name, 401])->and([$name, $a->getStatusCode()])->toBe([$name, 401])
            ->and($count())->toBe($before);
        $mend();
    }
});

it('T10 and T11: no marker, no e-mail address and no internal key in any write response or any comment read', function (): void {
    Mail::fake();
    $w = PortalWorld::build();
    $body = PortalJson::body(pl51gComment($w, 'Thread opener')->assertCreated());
    $body .= PortalJson::body(pl51gAnswer($w)->assertOk());
    $thread = $w['anna']->get("waves/{$w['wave']->ulid}/comments?kind=concept&market={$w['sk']}&concept=".pl51gConcept($w)['id']);
    $body .= $thread->getContent();
    $body .= json_encode($w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts")->json());

    expect(strlen($body))->toBeGreaterThan(500);
    foreach (Pl42WalkSeeder::CANARY as $marker) {
        expect($body)->not->toContain($marker);
    }
    foreach (['CANARY_NOTE', 'CANARY_NOTE_REPLY', '@client.example.test', '@pl32-walk', 'agency_id', 'client_person_id', 'author_user_id', 'recorded_by_user_id', 'behalf_reason', 'ip_address', 'user_agent'] as $forbidden) {
        expect($body)->not->toContain($forbidden);
    }
});

it('T15 the words a client writes are in no job, no failed job, no audit row, no notification and no e-mail', function (): void {
    Mail::fake();
    $w = PortalWorld::build();
    pl51gComment($w, 'Comment '.PL51G_TOKEN)->assertCreated();
    pl51gAnswer($w, 'changes_requested', 'Reason '.PL51G_TOKEN)->assertOk();

    expect(DB::table('wave_client_comments')->where('body', 'like', '%'.PL51G_TOKEN.'%')->count())->toBeGreaterThanOrEqual(2); // the scan below is not empty by accident
    foreach (['jobs', 'failed_jobs', 'audit_logs', 'notifications'] as $table) {
        expect(json_encode(DB::table($table)->get()))->not->toContain(PL51G_TOKEN);
    }
    expect(DB::table('audit_logs')->where('action', 'like', 'wave_client_%')->count())->toBeGreaterThan(0);
    Mail::assertQueued(ClientActivityMail::class);
    foreach (Mail::queued(ClientActivityMail::class) as $mail) {
        expect($mail->render())->not->toContain(PL51G_TOKEN);
    }
});

it('T20 a rolled-back answer sends no notification and no mail, and keeps no row', function (): void {
    Mail::fake();
    $w = PortalWorld::build();
    DB::table('notifications')->delete();
    $c = pl51gConcept($w);
    $personId = (int) DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::ANNA)->value('id');
    $copy = (int) DB::table('wave_concept_versions')->join('wave_concepts as k', 'k.id', '=', 'wave_concept_versions.concept_id')->where('k.ulid', $c['id'])->max('wave_concept_versions.number');
    $answers = DB::table('wave_client_answers')->count();

    try {
        DB::transaction(function () use ($w, $c, $personId, $copy): void {
            app(ClientAnswerService::class)->concept($w['brand'], $w['wave'], $c['id'], $copy, 'changes_requested', ClientActor::client($personId), 'Rolled back '.PL51G_TOKEN);
            throw new RuntimeException('force the rollback');
        });
    } catch (RuntimeException) {
    }

    expect(DB::table('wave_client_answers')->count())->toBe($answers)->and(DB::table('notifications')->count())->toBe(0);
    Mail::assertNotQueued(ClientActivityMail::class);
    Mail::assertNotSent(ClientActivityMail::class);
});

it('T19 an answer an agency user records for the client is its own kind, with a required reason, and never reads as the client\'s own', function (): void {
    Mail::fake();
    $w = PortalWorld::build();
    $c = pl51gConcept($w);
    $svc = app(ClientAnswerService::class);

    expect(fn () => $svc->concept($w['brand'], $w['wave'], $c['id'], null, 'approved', ClientActor::agency($w['manager'], '   ')))->toThrow(StrategyRuleViolation::class);
    $svc->concept($w['brand'], $w['wave'], $c['id'], null, 'approved', ClientActor::agency($w['manager'], 'Agreed by phone', 'A. Typed'));
    $row = WaveClientAnswer::query()->latest('id')->firstOrFail();
    expect($row->by_kind)->toBe('agency_on_behalf')->and($row->client_person_id)->toBeNull()->and($row->recorded_by_user_id)->toBe($w['manager']->id)
        ->and($row->behalf_reason)->toBe('Agreed by phone');

    $item = PortalJson::find($w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts"), 'id', $c['id']);
    expect($item['answer'])->toBeNull() // not Anna's own
        ->and($item['history'][0]['by']['kind'])->toBe('agency');
    expect(DB::table('audit_logs')->where('action', 'wave_client_answer.recorded_on_behalf')->count())->toBeGreaterThanOrEqual(1)
        ->and(DB::table('audit_logs')->where('action', 'wave_client_answer.recorded')->where('metadata', 'like', '%on_behalf%')->count())->toBe(0);
});

it('T17 a picture a frozen copy points at stays held, and an unrelated key does not', function (): void {
    $w = PortalWorld::build();
    $image = WaveConceptVersionImage::query()->orderBy('id')->first();
    if ($image === null) {
        $concept = WaveConcept::withoutGlobalScopes()->where('wave_id', $w['wave']->id)->where('title', 'One Order, No Drama')->firstOrFail();
        expect(ConceptVersions::latest($concept))->not->toBeNull();
        $image = WaveConceptVersionImage::query()->firstOrFail();
    }

    expect(ConceptVersions::heldKeys([(string) $image->storage_key]))->toBe([(string) $image->storage_key])
        ->and(ConceptVersions::heldKeys(['no/such/key.png']))->toBe([]);
});

it('T21 editing an approved concept leaves it approved and says "changed since approval"; nothing resets it', function (): void {
    Mail::fake();
    $w = PortalWorld::build();
    $c = pl51gConcept($w);
    expect($c['status'])->toBe('approved');
    $id = $c['id'];
    S::call($w['admin'], 'PATCH', S::u($w, "concepts/{$id}"), ['title' => 'A changed title'])->assertOk();

    $after = PortalJson::find($w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts"), 'id', $id);
    expect(DB::table('wave_concepts')->where('ulid', $id)->value('status'))->toBe('approved')->and($after['status'])->toBe('approved')
        ->and($after['changed_since_approval'])->toBeTrue()->and($after['title'])->toBe($c['title']);
});
