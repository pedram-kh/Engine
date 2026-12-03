<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\HandoffBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 G9 (Stage 2, Part 0.2): roles on every agency write. Staff see the status and write nothing; admin and manager write; a user of
 * another agency reaches nothing; an unauthenticated caller reaches nothing.
 */

function rolesWrites(array $w): array
{
    $base = '/api/v1/agencies/'.$w['agency']->ulid.'/brands/'.$w['brand']->ulid.'/waves/'.$w['wave']->ulid.'/strategy/handoff';

    return [
        'send' => ['POST', F::url($w, $w['slot']), []],
        'resend' => ['POST', F::url($w, $w['slot'], '/resend'), []],
        'update' => ['POST', F::url($w, $w['slot'], '/update'), []],
        'dates' => ['PATCH', F::url($w, $w['slot'], '/dates'), ['film_due_on' => now()->addDays(21)->toDateString()]],
        'settings' => ['PATCH', $base, ['creator_notes' => 'Bring light.']],
    ];
}

it('G9: staff get 403 on every write and read the status; nothing is written', function (): void {
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $state = static fn (): array => [HandoffBrief::query()->withoutGlobalScopes()->firstOrFail()->current_version, HandoffBrief::query()->withoutGlobalScopes()->firstOrFail()->film_due_on->toDateString()];
    $before = $state();

    foreach (rolesWrites($w) as $name => [$method, $url, $body]) {
        $status = F::as($w['staff'])->json($method, $url, $body)->getStatusCode();
        expect($status)->toBe(403, "{$name}: staff got {$status}");
    }
    F::as($w['staff'])->getJson(F::url($w, $w['slot'], '/preview'))->assertOk();
    F::as($w['staff'])->getJson('/api/v1/agencies/'.$w['agency']->ulid.'/brands/'.$w['brand']->ulid.'/waves/'.$w['wave']->ulid.'/strategy/handoff')->assertOk();

    expect($state())->toBe($before);
});

it('G9: staff cannot send a brief that was never sent (403, no brief)', function (): void {
    $w = F::ready();

    F::as($w['staff'])->postJson(F::url($w, $w['slot']), [])->assertForbidden();

    expect(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('G9: admin and manager may send, resend and change dates', function (): void {
    Mail::fake();
    $w = F::ready();

    F::as($w['manager'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/resend'))->assertOk();
    F::as($w['manager'])->patchJson(F::url($w, $w['slot'], '/dates'), ['film_due_on' => now()->addDays(21)->toDateString()])->assertOk();
});

it('G9: a user of another agency, a creator and a guest reach none of the agency routes', function (): void {
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $other = User::factory()->agencyAdmin(Agency::factory()->createOne())->createOne();

    foreach (rolesWrites($w) as $name => [$method, $url, $body]) {
        $status = F::as($other)->json($method, $url, $body)->getStatusCode();
        expect($status)->toBeIn([403, 404], "{$name}: another agency got {$status}");
        $status = F::as($w['creator']->user)->json($method, $url, $body)->getStatusCode();
        expect($status)->toBeIn([403, 404], "{$name}: a creator got {$status}");
        $status = $this->json($method, $url, $body)->getStatusCode();
        expect($status)->toBeIn([401, 403, 404], "{$name}: a guest got {$status}");
    }
});

it('the creator\'s decline reason is on the Creators step for an admin and a manager, never for staff', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    F::as($w['creator']->user)->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'Family trip that week.'])->assertOk();

    $list = '/api/v1/agencies/'.$w['agency']->ulid.'/brands/'.$w['brand']->ulid.'/waves/'.$w['wave']->ulid.'/strategy/creators';
    $find = static fn ($response) => collect($response->json('data.markets'))->flatMap(fn ($m) => $m['slots'])->firstWhere('id', $w['slot']->ulid);

    foreach (['admin', 'manager'] as $role) {
        $row = $find(F::as($w[$role])->getJson($list)->assertOk());
        expect($row['handoff']['state'])->toBe('declined')->and($row['handoff']['decline_reason'])->toBe('Family trip that week.');
    }
    $row = $find(F::as($w['staff'])->getJson($list)->assertOk());
    expect($row['handoff']['state'])->toBe('declined')->and($row['handoff'])->not->toHaveKey('decline_reason');
});
