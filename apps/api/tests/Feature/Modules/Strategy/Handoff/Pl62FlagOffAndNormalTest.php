<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Events\FeatureRetrieved;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 S9: the flag off is the old product, a normal campaign never knows the feature exists, and a confirmed creator is
 * "confirmed" (never "contracted") only with the flag on.
 */

it('flag off: every new creator route and every new agency route is closed (404 not_found)', function (): void {
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $brief = "/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief";

    Feature::deactivate(HandoffEnabled::NAME);
    $creator = $w['creator']->user;
    foreach ([
        ['getJson', $brief], ['postJson', $brief.'/acknowledge'], ['postJson', $brief.'/decline'],
        ['getJson', $brief.'/images/01JZZZZZZZZZZZZZZZZZZZZZZZ/file'], ['getJson', $brief.'/images/01JZZZZZZZZZZZZZZZZZZZZZZZ/thumbnail'],
    ] as [$method, $url]) {
        F::allFlags();
        Feature::deactivate(HandoffEnabled::NAME);
        $r = Pl61Current::test()->actingAs($creator)->{$method}($url);
        expect($r->getStatusCode())->toBe(404, "$method $url")->and($r->json('errors.0.code'))->toBe('not_found');
    }
    foreach ([
        ['getJson', F::url($w, $w['slot'], '/preview')], ['postJson', F::url($w, $w['slot'])], ['postJson', F::url($w, $w['slot'], '/resend')],
        ['postJson', F::url($w, $w['slot'], '/update')], ['patchJson', F::url($w, $w['slot'], '/dates')],
    ] as [$method, $url]) {
        F::allFlags();
        Feature::deactivate(HandoffEnabled::NAME);
        $r = Pl61Current::test()->actingAs($w['admin'])->{$method}($url, []);
        expect($r->getStatusCode())->toBe(404, "$method $url");
    }
});

it('flag off: the agency wave payload has no handoff node and the agency settings have no handoff keys', function (): void {
    $w = F::ready();
    F::allFlags();
    $on = Pl61Current::test()->actingAs($w['admin'])->getJson(CreatorFixtures::url($w, ''))->assertOk()->json();
    expect(json_encode($on))->toContain('"handoff"');

    F::allFlags();
    Feature::deactivate(HandoffEnabled::NAME);
    $off = Pl61Current::test()->actingAs($w['admin'])->getJson(CreatorFixtures::url($w, ''))->assertOk()->json();
    expect(json_encode($off))->not->toContain('"handoff"');

    $settings = "/api/v1/agencies/{$w['agency']->ulid}/settings";
    expect(json_encode(Pl61Current::test()->actingAs($w['admin'])->getJson($settings)->assertOk()->json()))->not->toContain('handoff_');
    F::allFlags();
    expect(json_encode(Pl61Current::test()->actingAs($w['admin'])->getJson($settings)->assertOk()->json()))->toContain('handoff_ack_working_days');
});

it('a confirmed creator reads "confirmed" and never "contracted"; with the flag off she reads what she always read', function (): void {
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    $on = json_encode(F::as($w['creator']->user)->getJson('/api/v1/creators/me/assignments')->assertOk()->json());
    expect($on)->toContain('"wave_status":"confirmed"')->and($on)->toContain('"has_brief":true')->and($on)->not->toContain('contracted');

    F::allFlags();
    Feature::deactivate(HandoffEnabled::NAME);
    $off = json_encode(Pl61Current::test()->actingAs($w['creator']->user)->getJson('/api/v1/creators/me/assignments')->assertOk()->json());
    expect($off)->not->toContain('"confirmed"')->and($off)->not->toContain('has_brief');
});

it('a NORMAL campaign: no Pennant read of the flag, no query to a hand-off table or the markers, with all five flags on', function (): void {
    $w = CreatorFixtures::world();
    F::allFlags();
    $normal = Campaign::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    $creator = CreatorFixtures::invitee($normal, AssignmentStatus::Contracted);
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $normal->id)->firstOrFail();

    $read = new ArrayObject;
    $sql = new ArrayObject;
    Event::listen(FeatureRetrieved::class, static function (FeatureRetrieved $e) use ($read): void {
        $read->append($e->feature);
    });
    DB::listen(static function ($q) use ($sql): void {
        $sql->append($q->sql);
    });

    foreach (['/api/v1/creators/me/assignments', "/api/v1/creators/me/assignments/{$assignment->ulid}"] as $url) {
        F::allFlags();
        $read->exchangeArray([]);
        $sql->exchangeArray([]);
        $body = json_encode(Pl61Current::test()->actingAs(User::query()->findOrFail($creator->user_id))->getJson($url)->assertOk()->json());
        expect($body)->not->toContain('wave_wording')->and($body)->not->toContain('has_brief');
        // allFlags() above activated the flag itself; only reads made by the request are counted (the list was reset after it).
        expect(in_array(HandoffEnabled::NAME, $read->getArrayCopy(), true))->toBeFalse($url);
        $touch = array_filter(array_map(static fn (string $s): string => preg_replace('/not exists \(select 1 from "assignment_candidate_markers".*?revealed_at" is null\)/', '', $s) ?? $s, $sql->getArrayCopy()), static fn (string $s): bool => preg_match('/(from|into|update) "(handoff_\w+|assignment_candidate_markers)"/', $s) === 1 || str_contains($s, 'handoff_briefs'));
        // (the PL-6.1 hidden-marker scope is a sub-select of the assignment query and unchanged: the golden test counts it.)
        expect($touch)->toBe([], $url);
    }
});

it('a NORMAL campaign\'s job page (where C2 added a call): no Pennant read of the flag and no query to a hand-off table or the markers', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world(false);
    $a = Pl61Fixtures::applicant($w);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), ['agreed_fee_minor_units' => 100_00, 'agreed_fee_currency' => 'EUR', 'fee_per' => 'video'])->assertCreated();

    $read = new ArrayObject;
    $sql = new ArrayObject;
    Event::listen(FeatureRetrieved::class, static function (FeatureRetrieved $e) use ($read): void {
        $read->append($e->feature);
    });
    DB::listen(static function ($q) use ($sql): void {
        $sql->append($q->sql);
    });

    Pl61Fixtures::allFlags();
    $read->exchangeArray([]);
    $sql->exchangeArray([]);
    Pl61Current::test()->actingAs($a['user'])->getJson("/api/v1/creators/me/jobs/{$w['campaign']->ulid}")->assertOk();

    expect(in_array(HandoffEnabled::NAME, $read->getArrayCopy(), true))->toBeFalse();
    $touch = array_filter($sql->getArrayCopy(), static fn (string $s): bool => preg_match('/(from|into|update) "handoff_\w+"/', $s) === 1);
    expect($touch)->toBe([]);
});
