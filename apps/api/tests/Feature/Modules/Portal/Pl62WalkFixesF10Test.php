<?php

declare(strict_types=1);

use App\Modules\Portal\Mail\ClientInvitationMail;
use App\Modules\Portal\Services\BrandPortalAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 walk fix F10: on the walk stack "Copy link" was disabled and "Send email" sent nothing. Cause found: the stack had no portal
 * address (`portal.url`, from FRONTEND_PORTAL_URL). The seed was fine (portal key and people existed); the code did the right thing for
 * an address it did not have (no link in the list, no mail) but said nothing about it. Now it logs one warning per invitation, and the
 * panel says why the button is off. These tests pin both states.
 */

it('F10: with a portal address the list carries the link and "Send email" mails it', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    config(['portal.url' => 'https://portal.catalyst.example.test']);
    Mail::fake();
    $person = PortalFixtures::person($w['brand']);
    app(BrandPortalAddress::class)->ensure($w['brand']);
    $base = PortalFixtures::url($w['agency'], $w['brand']);

    $url = $this->actingAs($w['admin'], 'web')->getJson($base)->assertOk()->json('meta');
    expect($url['portal_configured'])->toBeTrue();
    $url = $url['portal_url'];
    expect($url)->toStartWith('https://portal.catalyst.example.test/b/');

    $this->actingAs($w['admin'], 'web')->postJson("$base/people/{$person->ulid}/resend")->assertOk();
    Mail::assertSent(ClientInvitationMail::class, 1);
});

it('F10: with no portal address the link is null, no mail goes, and a warning says why', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    config(['portal.url' => '']);
    Mail::fake();
    $log = Log::spy();
    $person = PortalFixtures::person($w['brand']);
    app(BrandPortalAddress::class)->ensure($w['brand']);
    $base = PortalFixtures::url($w['agency'], $w['brand']);

    $this->actingAs($w['admin'], 'web')->getJson($base)->assertOk()->assertJsonPath('meta.portal_url', null)->assertJsonPath('meta.portal_configured', false);
    $this->actingAs($w['admin'], 'web')->postJson("$base/people/{$person->ulid}/resend")->assertOk();

    Mail::assertNothingSent();
    $log->shouldHaveReceived('warning')->withArgs(fn (string $m): bool => $m === 'portal.invitation.no_address')->once();
});
