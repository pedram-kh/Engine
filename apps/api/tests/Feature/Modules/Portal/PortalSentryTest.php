<?php

declare(strict_types=1);

use App\Core\Observability\SentryUserContext;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Sentry\Event;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-4.1 S9 — a client person is never a Sentry user, and nothing about them rides in an event. */
it('gives a signed-in client person no Sentry user and no user_type tag', function (): void {
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Ana Client', 'email' => 'ana@client.example.test'])->assertCreated();
    Auth::guard('web')->logout();
    $c = new PortalClient(PortalFixtures::current());
    $c->signIn(PortalClient::keyOf($w['brand']), 'ana@client.example.test')->assertOk();
    Auth::guard('web_portal')->loginUsingId(ClientPerson::query()->withoutGlobalScopes()->value('id'));
    expect(Auth::guard('web_portal')->hasUser())->toBeTrue();

    $event = SentryUserContext::apply(Event::createEvent());

    expect($event->getUser())->toBeNull();
    expect($event->getTags())->not->toHaveKey('user_type');
});
