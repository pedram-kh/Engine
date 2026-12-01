<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Services\ClientCommentView;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalWorld;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S12 (ruling 11): deleting a client person keeps what they said and decided and removes only who they were. The creator side
 * of erasure (comments about an erased creator) is pinned in the Erasure folder's graph and engine tests. Break-reverts: pl-5-1-break-reverts.md.
 */

function pl51eWorld(): array
{
    Mail::fake();
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    DB::table('wave_client_comments')->delete();
    $c = $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk()->json('data');
    $c = collect($c)->firstWhere('status', 'awaiting');
    $w['anna']->post("waves/{$wv}/markets/{$w['sk']}/concepts/{$c['id']}/answer", ['status' => 'changes_requested', 'copy' => $c['copy'], 'reason' => 'ZZ-KEEP-THIS-TEXT', 'request_id' => (string) Str::uuid()])->assertOk();
    $w['anna']->post("waves/{$wv}/comments", ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id'], 'body' => 'ZZ-KEEP-THIS-COMMENT', 'request_id' => (string) Str::uuid()])->assertCreated();
    $w['concept_id'] = $c['id'];
    $w['person'] = ClientPerson::query()->where('email', Pl42WalkSeeder::ANNA)->firstOrFail();

    return $w;
}

function pl51eDelete(array $w): void
{
    $base = PortalFixtures::url($w['agency'], $w['brand']);
    app('auth')->forgetGuards();
    $a = PortalFixtures::current();
    $a->actingAs($w['admin'], 'web')->deleteJson("$base/people/{$w['person']->ulid}/access")->assertOk();
    $a->actingAs($w['admin'], 'web')->deleteJson("$base/people/{$w['person']->ulid}")->assertNoContent();
}

it('keeps the person\'s comments and decisions, with the text, and removes only who they were', function (): void {
    $w = pl51eWorld();
    $answers = DB::table('wave_client_answers')->where('client_person_id', $w['person']->id)->count();
    $comments = DB::table('wave_client_comments')->where('client_person_id', $w['person']->id)->count();
    expect($answers)->toBeGreaterThan(0)->and($comments)->toBeGreaterThan(0);

    pl51eDelete($w);

    expect(ClientPerson::query()->whereKey($w['person']->id)->exists())->toBeFalse()
        ->and(DB::table('wave_client_answers')->whereNull('client_person_id')->where('by_kind', 'client')->count())->toBe($answers)
        ->and(DB::table('wave_client_comments')->whereNull('client_person_id')->where('author_kind', 'client')->count())->toBe($comments)
        ->and(WaveClientComment::query()->where('body', 'ZZ-KEEP-THIS-COMMENT')->exists())->toBeTrue()
        ->and(WaveClientComment::query()->where('body', 'ZZ-KEEP-THIS-TEXT')->exists())->toBeTrue();
});

it('shows the kept words and decisions to a colleague as "a former client contact"', function (): void {
    $w = pl51eWorld();
    $wv = $w['wave']->ulid;
    pl51eDelete($w);

    app('auth')->forgetGuards();
    $boris = new PortalClient(PortalFixtures::current());
    $boris->signIn($w['key'], Pl42WalkSeeder::BEN)->assertOk();
    app('auth')->forgetGuards();

    $item = collect($boris->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk()->json('data'))->firstWhere('id', $w['concept_id']);
    expect($item['status'])->toBe('changes_requested')->and($item['history'][0]['by'])->toBe(['kind' => 'client', 'name' => ClientCommentView::FORMER_CONTACT, 'mine' => false, 'agency' => null]);

    $threads = $boris->get("waves/{$wv}/comments?kind=concept&market={$w['sk']}&concept={$w['concept_id']}")->assertOk()->json('data.threads');
    $dump = json_encode($threads);
    expect($dump)->toContain('ZZ-KEEP-THIS-COMMENT')->and($dump)->toContain(ClientCommentView::FORMER_CONTACT)->and($dump)->not->toContain('Anna Client')->and($dump)->not->toContain(Pl42WalkSeeder::ANNA);
});

it('scrubs the IP and browser of every audit row the person acted in, and removes the sign-in history', function (): void {
    $w = pl51eWorld();
    DB::table('audit_logs')->where('actor_type', 'client_person')->where('actor_id', $w['person']->id)->update(['ip' => '203.0.113.9', 'user_agent' => 'ZZ-Browser']);
    expect(AuditLog::query()->where('actor_type', 'client_person')->where('actor_id', $w['person']->id)->count())->toBeGreaterThan(0);

    pl51eDelete($w);

    expect(AuditLog::query()->where('actor_type', 'client_person')->where('actor_id', $w['person']->id)->whereNotNull('ip')->count())->toBe(0)
        ->and(AuditLog::query()->where('actor_type', 'client_person')->where('actor_id', $w['person']->id)->whereNotNull('user_agent')->count())->toBe(0)
        ->and(DB::table('client_devices')->where('client_person_id', $w['person']->id)->count())->toBe(0)
        ->and(DB::table('client_login_codes')->where('client_person_id', $w['person']->id)->count())->toBe(0)
        ->and(DB::table('portal_sessions')->count())->toBe(0);
});
