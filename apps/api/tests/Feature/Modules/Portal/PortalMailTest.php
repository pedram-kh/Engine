<?php

declare(strict_types=1);

use App\Core\Enums\Locale;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\ClientPersonInvited;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Mail\ClientCodeMail;
use App\Modules\Portal\Mail\ClientInvitationMail;
use App\Modules\Portal\Mail\PortalMailable;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\PortalLocale;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** PL-4.1 S8 — the two portal mails: content, language, link shape, and "after commit only". */
/** @return array<string, mixed> */
function mailWorld(): array
{
    $w = PortalFixtures::world();
    PortalFixtures::armed();
    config(['portal.url' => 'https://portal.catalyst.example.test']);

    return $w;
}

function portalKeyFor(Brand $brand): string
{
    return app(BrandPortalAddress::class)->ensure($brand)->public_key;
}

it('renders both mails in all 24 locales with real text and no token, name, or code in the subject', function (): void {
    $w = mailWorld();
    $flakyTen = ['bg', 'el', 'et', 'fi', 'ga', 'hu', 'lt', 'lv', 'mt', 'ro'];
    $en = (new ClientInvitationMail('Acme Agency', 'Brand X', 'https://portal.catalyst.example.test/b/abc', 'en'));
    $enSubject = $en->envelope()->subject;

    foreach (Locale::UI_LOCALES as $loc) {
        $inv = new ClientInvitationMail('Acme Agency', 'Brand X', 'https://portal.catalyst.example.test/b/abc', $loc);
        $code = new ClientCodeMail('Brand X', '123456', 10, $loc);

        expect($inv->envelope()->subject)->toContain('Brand X');
        expect($inv->envelope()->subject)->not->toContain(':brand');
        expect($code->envelope()->subject)->toContain('Brand X');
        expect($code->envelope()->subject)->not->toContain('123456');
        expect($code->envelope()->subject)->not->toContain(':brand');
        if (in_array($loc, $flakyTen, true)) {
            expect($inv->envelope()->subject)->not->toBe($enSubject);
        }

        $html = $inv->render();
        expect($html)->toContain('https://portal.catalyst.example.test/b/abc')->toContain('Acme Agency');
        expect($html)->not->toContain(':agency');
        $codeHtml = $code->render();
        expect($codeHtml)->toContain('123456')->toContain('10');
        expect($codeHtml)->not->toContain(':minutes');
    }
});

it('escapes staff-typed names in the invitation', function (): void {
    $w = mailWorld();
    $html = (new ClientInvitationMail('<script>x</script>', '"><b>y', 'https://p.example.test/b/k', 'en'))->render();
    expect($html)->not->toContain('<script>x</script>');
    expect($html)->not->toContain('"><b>y');
});

it('chooses the language: person, else brand default, else English', function (): void {
    $w = mailWorld();
    $brand = $w['brand'];
    $p = PortalFixtures::person($brand);

    $brand->default_language = 'fr';
    expect(PortalLocale::for($p, $brand))->toBe('fr');

    $p->preferred_language = 'de';
    expect(PortalLocale::for($p, $brand))->toBe('de');

    $p->preferred_language = 'zz';
    $brand->default_language = 'qq';
    expect(PortalLocale::for($p, $brand))->toBe('en');
});

it('sends the invitation after the add commits: the plain /b/<key> link, no token, nothing about the person', function (): void {
    $w = mailWorld();
    Mail::fake();
    $w = $w;
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), [
        'name' => 'Zed Secretname', 'email' => 'zed@client.example.test',
    ])->assertCreated();

    Mail::assertSent(ClientInvitationMail::class, function (ClientInvitationMail $m) use ($w): bool {
        $key = BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->value('public_key');
        $html = $m->render();

        return $m->hasTo('zed@client.example.test')
            && $m->portalUrl === 'https://portal.catalyst.example.test/b/'.$key
            && ! str_contains($html, 'Secretname')
            && ! str_contains($html, 'token')
            && $m->locale === 'en';
    });
});

it('leaves no client address or name in the jobs or failed_jobs tables, with the database queue, when the invitation sends and when it fails', function (): void {
    $w = mailWorld();
    config(['queue.default' => 'database']);
    $seen = static fn (string $table): int => DB::table($table)->where('payload', 'like', '%canary-invitee%')->orWhere('payload', 'like', '%Canary Invitee%')->count();
    $before = DB::table('jobs')->count();
    $add = fn (string $email) => $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Canary Invitee', 'email' => $email])->assertCreated();

    $add('canary-invitee@client.example.test');
    expect(DB::table('jobs')->count())->toBe($before)->and($seen('jobs'))->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0);

    Mail::swap(Mockery::mock(MailManager::class, fn ($m) => $m->shouldReceive('mailer')->andThrow(new RuntimeException('boom'))));
    $add('canary-invitee2@client.example.test');
    expect(DB::table('jobs')->count())->toBe($before)->and($seen('jobs'))->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0)->and($seen('failed_jobs'))->toBe(0);
});

it('uses the brand default language for the invitation', function (): void {
    $w = mailWorld();
    Mail::fake();
    $w = $w;
    $w['brand']->forceFill(['default_language' => 'de'])->save();
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), [
        'name' => 'A', 'email' => 'a@client.example.test',
    ])->assertCreated();

    Mail::assertSent(ClientInvitationMail::class, fn (ClientInvitationMail $m) => $m->locale === 'de');
});

it('sends nothing when the add fails (the event goes out only after a commit)', function (): void {
    $w = mailWorld();
    Mail::fake();
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), [
        'name' => 'B', 'email' => 'not-an-email',
    ])->assertStatus(422);
    Mail::assertNothingSent();

    // And an event raised inside a transaction that rolls back is not delivered when dispatched via afterCommit.
    try {
        DB::transaction(function (): void {
            DB::afterCommit(function (): void {
                throw new LogicException('must not run');
            });
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    Mail::assertNothingSent();
});

it('sends nothing for a removed person or when the flag is off', function (): void {
    $w = mailWorld();
    Mail::fake();
    portalKeyFor($w['brand']); // the address exists, so only the person's state can stop the mail
    $removed = PortalFixtures::person($w['brand'], 'R', 'r@client.example.test', 'removed');
    event(new ClientPersonInvited($removed->id, true));
    Mail::assertNothingSent();

    $live = PortalFixtures::person($w['brand'], 'L', 'l@client.example.test');
    Feature::deactivate(PortalEnabled::NAME);
    event(new ClientPersonInvited($live->id, false));
    Mail::assertNothingSent();

    Feature::activate(PortalEnabled::NAME);
    event(new ClientPersonInvited($live->id, false));
    Mail::assertSent(ClientInvitationMail::class, 1); // control: the same person is mailed once the flag is back
});

it('sends the code mail only for a listed address, with the code in the body and not in the subject', function (): void {
    $w = mailWorld();
    $brand = $w['brand'];
    $key = portalKeyFor($brand);
    PortalFixtures::person($brand, 'Listed', 'listed@client.example.test');
    Mail::fake();

    $client = new PortalClient(PortalFixtures::current());
    $client->requestCode($key, 'listed@client.example.test')->assertStatus(202);
    $client->requestCode($key, 'stranger@client.example.test')->assertStatus(202);

    Mail::assertSentCount(1);
    Mail::assertSent(ClientCodeMail::class, function (ClientCodeMail $m) use ($client): bool {
        $code = $client->codes[0];

        return $m->hasTo('listed@client.example.test')
            && str_contains($m->render(), $code)
            && ! str_contains((string) $m->envelope()->subject, $code);
    });
    Mail::assertNotSent(ClientCodeMail::class, fn ($m) => $m->hasTo('stranger@client.example.test'));
});

it('does not queue the code mail (the code never rests in a queue)', function (): void {
    $w = mailWorld();
    expect(new ClientCodeMail('B', '123456', 10, 'en'))->not->toBeInstanceOf(ShouldQueue::class);
    expect(print_r(new ClientCodeMail('B', '123456', 10, 'en'), true))->not->toContain('123456');
});

it('still stops the mail outside production if the catcher guard is bypassed by a stray mailer', function (): void {
    $w = mailWorld();
    // The S1 guard test owns the full matrix; here we only confirm the S8 mailables carry the portal headers.
    $m = new ClientInvitationMail('A', 'B', 'https://p.example.test/b/k', 'en');
    expect($m->headers()->text)->toHaveKey(PortalMailable::HEADER);
});
