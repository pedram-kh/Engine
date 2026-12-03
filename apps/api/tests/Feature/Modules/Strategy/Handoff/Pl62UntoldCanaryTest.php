<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\CampaignAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 Stage 2 (Part 0.3): an accepted-but-not-told applicant (the PL-6.1 hidden marker) learns nothing from the new brief routes before a
 * send. Every route answers her EXACTLY as it answers a pending applicant, who has no assignment at all: same status, same body.
 * A route that said "not sent yet" (a different code, a 403, a 409) would tell her an assignment exists.
 */

it('before a send, every brief route answers the untold applicant exactly as it answers a pending applicant', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $untold = Pl61Fixtures::applicant($w, 'Maria');
    $pending = Pl61Fixtures::applicant($w, 'Petra');
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $untold['application']), [])->assertCreated();

    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $untold['creator']->id)->firstOrFail();
    $marker = AssignmentCandidateMarker::query()->where('assignment_id', $assignment->id)->firstOrFail();
    expect($marker->hidden)->toBeTrue()->and($marker->revealed_at)->toBeNull();

    $fake = '01JZZZZZZZZZZZZZZZZZZZZZZZ';
    $image = '01JYYYYYYYYYYYYYYYYYYYYYYY';
    $routes = static fn (string $ulid): array => [
        ['GET', "/api/v1/creators/me/assignments/{$ulid}/brief", []],
        ['POST', "/api/v1/creators/me/assignments/{$ulid}/brief/acknowledge", []],
        ['POST', "/api/v1/creators/me/assignments/{$ulid}/brief/decline", ['reason' => 'No thanks.']],
        ['GET', "/api/v1/creators/me/assignments/{$ulid}/brief/images/{$image}/file", []],
        ['GET', "/api/v1/creators/me/assignments/{$ulid}/brief/images/{$image}/thumbnail", []],
    ];

    $answer = function (string $method, string $url, array $body, $user): array {
        Pl61Fixtures::allFlags();
        $r = Pl61Current::test()->actingAs($user)->json($method, $url, $body);

        $body = json_decode((string) $r->getContent(), true);
        // The per-response ids (error id, request id) are random by design; everything else must be identical.
        foreach (array_keys($body['errors'] ?? []) as $k) {
            unset($body['errors'][$k]['id']);
        }
        unset($body['meta']['request_id']);

        return [$r->getStatusCode(), $body];
    };

    $mine = $routes($assignment->ulid);
    $hers = $routes($fake);
    foreach ($mine as $i => [$method, $url, $body]) {
        [$statusUntold, $bodyUntold] = $answer($method, $url, $body, $untold['user']);
        [$statusPending, $bodyPending] = $answer($method, $hers[$i][1], $hers[$i][2], $pending['user']);

        expect($statusUntold)->toBe(404, "{$method} {$url}")
            ->and($statusPending)->toBe($statusUntold, "{$method} {$url}: status differs from a pending applicant")
            ->and($bodyUntold)->toBe($bodyPending, "{$method} {$url}: body differs from a pending applicant");
    }
});
