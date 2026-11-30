<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Mail\ClientWorkReadyMail;
use App\Modules\Portal\Services\ClientNotifyService;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-4.2 S9: Notify client (ruling 11). */
function notifyUrl(array $w, ?string $wave = null): string
{
    return "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/".($wave ?? $w['wave']->ulid).'/client-notify';
}

/** @return TestResponse<Response> */
function press(User $user, string $method, string $url): TestResponse
{
    app('auth')->forgetGuards();
    PortalFixtures::current()->flushSession();

    return StrategyFixtures::call($user, $method, $url);
}

function notifyWorld(): array
{
    RateLimiter::clear('portal:notify:wave:1');
    $w = PortalWorld::build(false);
    DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::BEN)->update(['preferred_language' => 'sk']);

    return $w;
}

it('sends one fixed email to each person with access (invited and active), never to removed people or another brand, only when pressed, after the commit', function (): void {
    Mail::fake();
    $w = notifyWorld();
    $removed = DB::table('client_people')->insertGetId(['ulid' => (string) Str::ulid(), 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'name' => 'Gone', 'email' => 'gone@client.example.test', 'email_normalized' => 'gone@client.example.test', 'status' => 'removed', 'created_at' => now(), 'updated_at' => now()]);
    expect($removed)->toBeGreaterThan(0)->and(Mail::sent(ClientWorkReadyMail::class))->toHaveCount(0); // nothing is sent by seeding, signing in or reading

    press($w['manager'], 'POST', notifyUrl($w))->assertOk()->assertJsonPath('data.recipients', 2);

    Mail::assertSent(ClientWorkReadyMail::class, 2);
    Mail::assertNotQueued(ClientWorkReadyMail::class);
    Mail::assertSent(ClientWorkReadyMail::class, fn ($m) => $m->hasTo(Pl42WalkSeeder::ANNA));
    Mail::assertSent(ClientWorkReadyMail::class, fn ($m) => $m->hasTo(Pl42WalkSeeder::BEN));
    Mail::assertNotSent(ClientWorkReadyMail::class, fn ($m) => $m->hasTo('gone@client.example.test') || $m->hasTo(Pl42WalkSeeder::DORA) || $m->hasTo(Pl42WalkSeeder::INES));

    $row = (array) DB::table('client_notifications')->sole();
    expect($row['recipients'])->toBe(2)->and($row['skipped'])->toBe(0)->and(array_keys($row))->toBe(['id', 'agency_id', 'brand_id', 'wave_id', 'sent_by_user_id', 'recipients', 'skipped', 'sent_at']);
    $audit = AuditLog::query()->withoutGlobalScopes()->where('action', 'client.notified')->get();
    expect($audit)->toHaveCount(1)->and($audit->sole()->after)->toBe(['wave' => $w['wave']->ulid, 'recipients' => 2]);
});

it('is one fixed message: the brand link and nothing about the work, in the language of the person', function (): void {
    Mail::fake();
    $w = notifyWorld();
    press($w['admin'], 'POST', notifyUrl($w))->assertOk();

    $marker = ['Scripts Wave 1', 'One Order', 'Fair Price', 'Lucia', 'Martin', 'CANARY', 'code', 'token', 'sign-in'];
    $bodies = [];
    foreach ([Pl42WalkSeeder::ANNA, Pl42WalkSeeder::BEN] as $email) {
        $sent = Mail::sent(ClientWorkReadyMail::class, fn ($m) => $m->hasTo($email))->first();
        $html = $sent->render();
        $bodies[$email] = [$sent->envelope()->subject, $html];
        foreach (['Scripts Wave 1', 'One Order', 'Fair Price', 'Lucia', 'Martin', 'CANARY'] as $m) {
            expect($html.$sent->envelope()->subject)->not->toContain($m);
        }
        expect($html)->toContain('/'.$w['key'])->and($html)->not->toContain('?');
    }
    expect($bodies[Pl42WalkSeeder::ANNA][0])->toContain('Bolt Food')->and($bodies[Pl42WalkSeeder::ANNA][0])->toContain('Catalyst')
        ->and($bodies[Pl42WalkSeeder::BEN][0])->toContain('Na Catalyste')->and($marker)->not->toBeEmpty(); // Ben reads Slovak
});

it('is for admin and manager only, behind the four flags, the brand and the wave, and only for a wave with something shared and someone to tell', function (): void {
    Mail::fake();
    $w = notifyWorld();
    press($w['staff'], 'POST', notifyUrl($w))->assertForbidden();
    press($w['otherAdmin'], 'POST', notifyUrl($w))->assertNotFound();
    press($w['admin'], 'POST', notifyUrl($w, '01ARZ3NDEKTSV4RRFFQ69G5FAV'))->assertNotFound();
    Feature::deactivate('portal_enabled');
    press($w['admin'], 'POST', notifyUrl($w))->assertNotFound();
    Feature::activate('portal_enabled');

    $copy = Wave::factory()->forBrand($w['agency']->id, $w['brand']->id)->create(['name' => 'Nothing shared']);
    press($w['admin'], 'POST', notifyUrl($w, $copy->ulid))->assertStatus(422)->assertJsonPath('errors.0.code', 'portal.nothing_shared');

    DB::table('client_people')->where('brand_id', $w['brand']->id)->update(['status' => 'removed']);
    press($w['admin'], 'POST', notifyUrl($w))->assertStatus(422)->assertJsonPath('errors.0.code', 'portal.no_recipients');
    Mail::assertNothingSent();
    expect(DB::table('client_notifications')->count())->toBe(0);
});

it('is rate-limited: one press per wave per ten minutes', function (): void {
    Mail::fake();
    $w = notifyWorld();
    press($w['admin'], 'POST', notifyUrl($w))->assertOk();
    press($w['admin'], 'POST', notifyUrl($w))->assertStatus(429)->assertJsonPath('errors.0.code', 'portal.notify_too_often');
    press($w['manager'], 'POST', notifyUrl($w))->assertStatus(429);
    Mail::assertSent(ClientWorkReadyMail::class, 2);
    expect(DB::table('client_notifications')->count())->toBe(1);
});

it('leaves no address in the jobs or failed_jobs tables, with the database queue, when sending works and when it fails', function (): void {
    $w = notifyWorld();
    config(['queue.default' => 'database']); // after the world: the fixtures switch the queue off
    $addresses = static fn (string $table): int => DB::table($table)->where('payload', 'like', '%client.example.test%')->count();
    $before = [DB::table('jobs')->count(), $addresses('jobs')];
    press($w['admin'], 'POST', notifyUrl($w))->assertOk();
    expect([DB::table('jobs')->count(), $addresses('jobs')])->toBe($before)->and(DB::table('failed_jobs')->count())->toBe(0);

    // A mail system that fails: the request still answers, the failure is counted, and nothing is stored with an address.
    RateLimiter::clear('portal:notify:wave:'.$w['wave']->id);
    Mail::swap(Mockery::mock(MailManager::class, fn ($m) => $m->shouldReceive('mailer')->andThrow(new RuntimeException('boom '.Pl42WalkSeeder::ANNA))));
    $log = Log::spy();
    press($w['admin'], 'POST', notifyUrl($w))->assertOk();
    expect([DB::table('jobs')->count(), $addresses('jobs')])->toBe($before)->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(DB::table('client_notifications')->orderByDesc('id')->value('skipped'))->toBe(2);
    $log->shouldHaveReceived('warning')->withArgs(fn ($m, $ctx) => $m === 'portal.notify.failed' && $ctx === ['exception' => RuntimeException::class])->twice();
});

it('sends nothing when an outer transaction rolls back after the press', function (): void {
    Mail::fake();
    $w = notifyWorld();
    try {
        DB::transaction(function () use ($w): void {
            app(ClientNotifyService::class)->notify($w['agency'], $w['brand'], $w['wave'], $w['admin']);
            throw new RuntimeException('roll back');
        });
    } catch (RuntimeException) {
    }
    Mail::assertNothingSent();
    expect(DB::table('client_notifications')->count())->toBe(0);
});
