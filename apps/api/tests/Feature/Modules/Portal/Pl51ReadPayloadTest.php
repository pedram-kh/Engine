<?php

declare(strict_types=1);

use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalJson;
use Tests\Support\PortalWorld;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S11: the portal read payloads carry the states, the person's own answers, the history as a client may see it, comment counts
 * and the agency's users as first word + agency. The field lists themselves are pinned in WavePortalTest. Break-reverts: pl-5-1-break-reverts.md.
 */

function pl51rConcepts(array $w): array
{
    return $w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts")->assertOk()->json('data');
}

it('shows the newest FROZEN copy of a concept, never the live edit, and says when an approved concept changed since', function (): void {
    $w = PortalWorld::build();
    $c = collect(pl51rConcepts($w))->firstWhere('status', 'approved') ?? pl51rConcepts($w)[0];
    $copy = (int) $c['copy'];
    $frozenTitle = $c['title'];

    DB::table('wave_concepts')->where('ulid', $c['id'])->update(['title' => 'ZZ-LIVE-EDIT-NOT-YET-SENT', 'hook' => 'ZZ-LIVE-HOOK']);
    $after = collect(pl51rConcepts($w))->firstWhere('id', $c['id']);

    expect($after['title'])->toBe($frozenTitle)->and($after['hook'])->not->toBe('ZZ-LIVE-HOOK')->and($after['copy'])->toBe($copy)
        ->and(json_encode(pl51rConcepts($w)))->not->toContain('ZZ-LIVE');
    if ($c['status'] === 'approved') {
        expect($after['changed_since_approval'])->toBeTrue();
    }
});

it('gives each person their own answer; a colleague sees it in the history by name, not as their own', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $c = collect(pl51rConcepts($w))->firstWhere('status', 'awaiting');
    $w['anna']->post("waves/{$wv}/markets/{$w['sk']}/concepts/{$c['id']}/answer", ['status' => 'changes_requested', 'copy' => $c['copy'], 'reason' => 'Shorter', 'request_id' => (string) Str::uuid()])->assertOk();

    $mine = collect(pl51rConcepts($w))->firstWhere('id', $c['id']);
    expect($mine['answer']['status'])->toBe('changes_requested')->and($mine['answer']['copy'])->toBe($c['copy'])
        ->and($mine['history'][0]['by'])->toBe(['kind' => 'client', 'name' => 'Anna Client', 'mine' => true, 'agency' => null]);

    app('auth')->forgetGuards();
    $boris = new PortalClient(PortalFixtures::current());
    $boris->signIn($w['key'], Pl42WalkSeeder::BEN)->assertOk();
    app('auth')->forgetGuards();
    $seen = PortalJson::find($boris->get("waves/{$wv}/markets/{$w['sk']}/concepts")->assertOk(), 'id', $c['id']);
    expect($seen['answer'])->toBeNull()->and($seen['status'])->toBe('changes_requested')
        ->and($seen['history'][0]['by']['mine'])->toBeFalse()->and($seen['history'][0]['by']['name'])->toBe('Anna Client');
});

it('shows an agency user as the first word of the name plus the agency, never an email or a role, in every history', function (): void {
    Mail::fake();
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $c = collect(pl51rConcepts($w))->firstWhere('status', 'awaiting');
    app(ClientAnswerService::class)->concept($w['brand'], $w['wave'], $c['id'], (int) $c['copy'], 'approved', ClientActor::agency($w['manager'], 'Phone call with the client', 'Anna'));
    $body = '';
    $agencyEntries = 0;
    foreach ([pl51rConcepts($w), $w['anna']->get("waves/{$wv}/markets/{$w['sk']}/creators")->json('data')] as $items) {
        foreach ($items as $item) {
            foreach ($item['history'] as $h) {
                if ($h['by']['kind'] === 'agency') {
                    $agencyEntries++;
                    expect($h['by']['name'])->not->toContain(' ')->and($h['by']['agency'])->toBe($w['agency']->name)->and(array_keys($h['by']))->toBe(['kind', 'name', 'mine', 'agency']);
                }
            }
        }
        $body .= json_encode($items);
    }
    expect($agencyEntries)->toBeGreaterThan(0)->and($body)->not->toContain($w['manager']->email)->and($body)->not->toContain($w['admin']->email)->and($body)->not->toContain('agency_admin')->and($body)->not->toContain('recorded_by');
});

it('counts the open and resolved threads of an item, in the same payload', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    DB::table('wave_client_comments')->delete();
    $c = pl51rConcepts($w)[0];
    foreach ([1, 2] as $_) {
        $w['anna']->post("waves/{$wv}/comments", ['kind' => 'concept', 'market' => $w['sk'], 'concept' => $c['id'], 'body' => 'Thought', 'request_id' => (string) Str::uuid()])->assertCreated();
    }
    $id = DB::table('wave_client_comments')->orderBy('id')->value('id');
    DB::table('wave_client_comments')->where('id', $id)->update(['resolved_at' => now()]);

    expect(collect(pl51rConcepts($w))->firstWhere('id', $c['id'])['comments'])->toBe(['open' => 1, 'resolved' => 1]);
});

it('a section approval is shown in meta and does not change the section content', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $w['anna']->post("waves/{$wv}/usps/answer", ['status' => 'approved', 'request_id' => (string) Str::uuid()])->assertOk();
    $usps = $w['anna']->get("waves/{$wv}/usps")->assertOk()->json();

    expect($usps['meta']['answer']['status'])->toBe('approved')->and($usps['meta']['history'][0]['by']['mine'])->toBeTrue()
        ->and(array_keys($usps['data']))->toBe(['audience_title', 'usps']);
});
