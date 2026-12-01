<?php

declare(strict_types=1);

use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\SharingFixtures as Sh;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-5.1 2.1 and 2.3: what the agency reads about the client's standing, and "Send new version". Break-reverts: pl-5-1-break-reverts.md. */

/** @return array<string, mixed> */
function pl51Row(array $w, string $id): array
{
    foreach (S::call($w['staff'], 'GET', S::u($w, 'concepts').'?market='.$w['mk']['SK'])->assertOk()->json('data') as $row) {
        if ($row['id'] === $id) {
            return $row['attributes'];
        }
    }
    throw new RuntimeException('The concept is not in the list.');
}

it('shows the copy, sent date, unsent edits and changed-since-approval, and sends a new version without locking anything', function (): void {
    $w = Sh::world();
    $id = C::make($w, C::persona($w), ['hook' => 'First']);
    expect(pl51Row($w, $id)['client']['copy'])->toBeNull()->and(pl51Row($w, $id)['client']['unsent'])->toBeTrue();

    Sh::concept($w, $id)->assertOk();
    $row = pl51Row($w, $id);
    expect($row['client'])->toMatchArray(['copy' => 1, 'unsent' => false, 'changed_since_approval' => false, 'open_comments' => 0])
        ->and($row['client']['sent_at'])->toBeString()->and($row)->not->toHaveKey('reset_to_awaiting');

    $anna = Sh::person($w);
    app(ClientAnswerService::class)->concept($w['brand'], $w['wave'], $id, 1, 'approved', ClientActor::client($anna->id, $anna));
    S::call($w['staff'], 'PATCH', S::u($w, "concepts/{$id}"), ['hook' => 'Edited'])->assertOk();
    $row = pl51Row($w, $id);
    expect($row['status'])->toBe('approved')->and($row['client'])->toMatchArray(['copy' => 1, 'unsent' => true, 'changed_since_approval' => true]);

    $sent = S::call($w['staff'], 'POST', S::u($w, "concepts/{$id}/send"))->assertOk()->json('data.attributes');
    expect($sent['status'])->toBe('awaiting')->and($sent['client'])->toMatchArray(['copy' => 2, 'unsent' => false, 'changed_since_approval' => false]);
    // nothing changed: sending again makes no third copy
    expect(S::call($w['staff'], 'POST', S::u($w, "concepts/{$id}/send"))->assertOk()->json('data.attributes.client.copy'))->toBe(2);
});

it('names who answered in the history: a client person, or the agency user on the client\'s behalf with the reason and the optional name', function (): void {
    $w = Sh::world();
    $id = C::make($w, C::persona($w));
    Sh::concept($w, $id)->assertOk();
    $anna = Sh::person($w);
    $svc = app(ClientAnswerService::class);
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'approved', ClientActor::client($anna->id, $anna));
    $svc->concept($w['brand'], $w['wave'], $id, 1, 'withdrawn', ClientActor::client($anna->id, $anna));
    S::call($w['manager'], 'POST', S::u($w, "concepts/{$id}/decision"), ['status' => 'approved', 'reason' => 'Said so on the phone', 'client_name' => 'Anna on the phone'])->assertOk();

    $history = S::call($w['staff'], 'GET', S::u($w, "concepts/{$id}/decisions"))->assertOk()->json('data');
    expect($history)->toHaveCount(3)
        ->and($history[0])->toMatchArray(['by' => 'agency', 'answer_status' => 'approved', 'behalf_reason' => 'Said so on the phone', 'client_name' => 'Anna on the phone', 'copy' => 1])
        ->and($history[0]['recorded_by']['name'])->toBeString()
        ->and($history[1])->toMatchArray(['by' => 'client', 'answer_status' => 'withdrawn', 'copy' => 1])
        ->and($history[2])->toMatchArray(['by' => 'client', 'answer_status' => 'approved']);
    expect($history[2]['client_name'])->not->toBe('');
});

it('counts open client comments of a concept on its row', function (): void {
    $w = Sh::world();
    $id = C::make($w, C::persona($w));
    Sh::concept($w, $id)->assertOk();
    S::call($w['staff'], 'POST', S::u($w, 'client-comments'), ['kind' => 'concept', 'market' => $w['mk']['SK'], 'concept' => $id, 'body' => 'Agency note to the client'])->assertCreated();
    expect(pl51Row($w, $id)['client']['open_comments'])->toBe(1);
});
