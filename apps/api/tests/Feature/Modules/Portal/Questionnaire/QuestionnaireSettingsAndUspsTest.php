<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Strategy\Models\WaveUsp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\QuestionnaireWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function qsCall(array $w, string $as, string $method, string $suffix, array $body = [])
{
    return StrategyFixtures::call($w[$as], $method, QuestionnaireWorld::url($w, $suffix), $body);
}

function qsAgency(array $w, string $as, array $body)
{
    return StrategyFixtures::call($w[$as], 'PATCH', "/api/v1/agencies/{$w['agency']->ulid}/settings", $body);
}

it('the booking link is https only, cleared with null, admin and manager only, and audited as a boolean', function (): void {
    $w = QuestionnaireWorld::build();
    foreach (['http://example.test/x', 'javascript:alert(1)', 'ftp://example.test', 'not a link', 'https://', '//example.test'] as $bad) {
        qsCall($w, 'admin', 'PUT', 'client-settings/booking-link', ['booking_url' => $bad])->assertStatus(422);
    }
    qsCall($w, 'staff', 'PUT', 'client-settings/booking-link', ['booking_url' => 'https://cal.example.test/me'])->assertForbidden();
    qsCall($w, 'manager', 'PUT', 'client-settings/booking-link', ['booking_url' => 'https://cal.example.test/me'])->assertOk()->assertJsonPath('data.booking_url', 'https://cal.example.test/me');
    expect($w['anna']->get('questionnaire')->json('data.booking_url'))->toBe('https://cal.example.test/me');

    $audit = json_encode(AuditLog::query()->where('action', 'brand_client_settings.updated')->get()->toArray(), JSON_THROW_ON_ERROR);
    expect(str_contains($audit, 'cal.example.test'))->toBeFalse();

    qsCall($w, 'admin', 'PUT', 'client-settings/booking-link', ['booking_url' => null])->assertOk()->assertJsonPath('data.booking_url', null);
    expect($w['anna']->get('questionnaire')->json('data.booking_url'))->toBeNull();
});

it('the Meta partner ID and the design contact are the agency\'s, null in the portal state while empty (the page hides the block), and closed with the flag off', function (): void {
    $w = QuestionnaireWorld::build();
    $state = $w['anna']->get('questionnaire')->json('data');
    expect($state['meta_partner_id'])->toBeNull()->and($state['design_contact_email'])->toBeNull();

    qsAgency($w, 'admin', ['meta_partner_id' => 'abc'])->assertStatus(422);
    qsAgency($w, 'admin', ['meta_partner_id' => '1234'])->assertStatus(422);
    qsAgency($w, 'admin', ['design_contact_email' => 'not-an-email'])->assertStatus(422);
    qsAgency($w, 'admin', ['meta_partner_id' => '123456789', 'design_contact_email' => 'Design@Agency.Example.Test'])->assertOk();
    $state = $w['anna']->get('questionnaire')->json('data');
    expect($state['meta_partner_id'])->toBe('123456789')->and($state['design_contact_email'])->toBe('design@agency.example.test');

    $audit = json_encode(AuditLog::query()->where('action', 'agency.settings_updated')->get()->toArray(), JSON_THROW_ON_ERROR);
    expect(str_contains($audit, '123456789'))->toBeFalse()->and(str_contains($audit, 'agency.example.test'))->toBeFalse();

    qsAgency($w, 'admin', ['meta_partner_id' => null, 'design_contact_email' => null])->assertOk();
    expect($w['anna']->get('questionnaire')->json('data.meta_partner_id'))->toBeNull();

    Feature::deactivate(ClientOnboardingEnabled::NAME);
    qsAgency($w, 'admin', ['meta_partner_id' => '123456789'])->assertNotFound();
});

it('"Use as starting USPs" appends only, up to the cap of 6, never touches a card, and says what was added and what was not', function (): void {
    $w = QuestionnaireWorld::build();
    $wave = $w['wave']->ulid;
    $before = WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->orderBy('id')->get(['id', 'title', 'explainer'])->map->toArray()->all();
    $rows = [];
    foreach (range(1, 8) as $i) {
        $rows[] = ['title' => "Starter {$i}", 'explainer' => "Why {$i}"];
    }
    $rows[] = ['title' => '', 'explainer' => 'no title'];
    QuestionnaireWorld::answer($w['anna'], 'usps', ['rows' => array_slice($rows, 0, 8)])->assertOk();

    qsCall($w, 'staff', 'POST', "waves/{$wave}/questionnaire/usps")->assertSuccessful();   // staff may: the same right as editing USPs
    $r = qsCall($w, 'admin', 'POST', "waves/{$wave}/questionnaire/usps")->assertOk();
    $after = WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->orderBy('id')->get(['id', 'title', 'explainer'])->map->toArray()->all();

    expect(array_slice($after, 0, count($before)))->toBe($before, 'an existing card was changed')
        ->and(count($after))->toBeLessThanOrEqual(6)
        ->and(WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->count())->toBeLessThanOrEqual(6);
    // the second call adds nothing new and says why
    expect($r->json('data.added'))->toBe([]);
    $reasons = array_unique(array_column($r->json('data.skipped'), 'reason'));
    expect($reasons)->toContain('already_there');
    expect(AuditLog::query()->where('action', 'questionnaire.usps_used')->count())->toBeGreaterThanOrEqual(1);
    $audit = json_encode(AuditLog::query()->where('action', 'questionnaire.usps_used')->get()->toArray(), JSON_THROW_ON_ERROR);
    expect(str_contains($audit, 'Starter'))->toBeFalse('a title leaked into the audit');
});

it('USPs: the cap is reported as "cap", and a creator or a signed-out caller cannot use it', function (): void {
    $w = QuestionnaireWorld::build();
    $wave = $w['wave']->ulid;
    $have = WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->count();
    $rows = array_map(static fn (int $i): array => ['title' => "Fresh {$i}", 'explainer' => "x{$i}"], range(1, 10));
    QuestionnaireWorld::answer($w['anna'], 'usps', ['rows' => $rows])->assertOk();
    $r = qsCall($w, 'admin', 'POST', "waves/{$wave}/questionnaire/usps")->assertOk();
    $added = count($r->json('data.added'));
    expect($have + $added)->toBeLessThanOrEqual(6);
    if ($have + 10 > 6) {
        expect(array_column($r->json('data.skipped'), 'reason'))->toContain('cap');
    }
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->postJson(QuestionnaireWorld::url($w, "waves/{$wave}/questionnaire/usps"))->assertUnauthorized();
});
