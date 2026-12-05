<?php

declare(strict_types=1);

use App\Modules\Portal\Mail\ClientCodeMail;
use App\Modules\Portal\Mail\PortalMailer;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

uses(TestCase::class);

/*
 * PL-6X.1 ruling 12 (Pedram, 2026-12-05). The PL-4 rule "non-production mail only to the catcher" is REMOVED: portal mail follows
 * the configured mailer in every environment. What replaces the old guard is this: every test, walk and CI configuration of this
 * repository names a catcher or a fake mailer itself, so a developer's own mail credentials can never be reached by default.
 * Replaces PortalMailGuardTest (deleted).
 */

function pmcRepoRoot(): string
{
    return dirname(base_path(), 2);
}

it('portal mail uses the configured default mailer in every environment', function (): void {
    config(['mail.default' => 'array']);
    foreach (['local', 'testing', 'staging', 'production'] as $env) {
        app()['env'] = $env;
        expect(PortalMailer::mailerName())->toBe('array');
    }
    config(['mail.default' => 'smtp']);
    expect(PortalMailer::mailerName())->toBe('smtp');
});

it('does not cancel portal mail outside production any more, whatever mailer it goes through', function (): void {
    config(['mail.mailers.other' => ['transport' => 'array'], 'mail.default' => 'other']);
    Mail::purge('other');
    app()['env'] = 'staging';

    PortalMailer::send('person@example.test', new ClientCodeMail('Brand', '123456', 10, 'en'));

    $transport = Mail::mailer('other')->getSymfonyTransport();
    expect($transport instanceof TransportInterface)->toBeTrue()
        ->and(count($transport->messages()->all()))->toBe(1); // @phpstan-ignore method.notFound
});

it('has no listener left that cancels a message and no catcher mailer or catcher key', function (): void {
    expect(Event::getListeners(MessageSending::class))->toBe([])
        ->and(array_key_exists('portal_catcher', (require base_path('config/mail.php'))['mailers']))->toBeFalse()
        ->and(config('portal.mail'))->not->toHaveKey('catcher_host');
});

it('the default mailer of the product is `log`: no transport, nothing leaves the machine unless it is configured', function (): void {
    expect(file_get_contents(base_path('config/mail.php')))->toContain("env('MAIL_MAILER', 'log')");
});

it('every test, walk and CI configuration names a catcher or a fake mailer itself', function (): void {
    $root = pmcRepoRoot();
    // Unit and feature tests.
    expect(file_get_contents(base_path('phpunit.xml')))->toContain('name="MAIL_MAILER" value="array"');
    expect(file_get_contents(base_path('tests/Support/LockProof.php')))->toContain("'MAIL_MAILER' => 'array'");

    // Every Playwright configuration that starts the API says which mailer. `smtp` is allowed only with the host 127.0.0.1.
    $configs = array_merge(glob($root.'/apps/*/playwright*.config.ts') ?: [], glob($root.'/apps/*/playwright.config.ts') ?: []);
    $configs = array_values(array_unique($configs));
    expect(count($configs))->toBeGreaterThanOrEqual(8);
    foreach ($configs as $file) {
        $src = (string) file_get_contents($file);
        if (! str_contains($src, 'artisan serve')) {
            continue;
        }
        $set = preg_match("/MAIL_MAILER:\s*'(array|log|smtp)'/", $src, $m);
        expect($set)->toBe(1, basename($file).' does not set MAIL_MAILER');
        if (($m[1] ?? null) === 'smtp') {
            expect(str_contains($src, "MAIL_HOST: '127.0.0.1'"))->toBeTrue(basename($file).' smtp must point at 127.0.0.1');
        }
    }

    // Every CI job that sets a mailer: array, or smtp with the Mailpit service on 127.0.0.1.
    $ci = (string) file_get_contents($root.'/.github/workflows/ci.yml');
    preg_match_all('/^\s*MAIL_MAILER:\s*(\S+)/m', $ci, $all);
    expect($all[1])->not->toBeEmpty();
    foreach ($all[1] as $value) {
        expect(in_array($value, ['array', 'log', 'smtp'], true))->toBeTrue();
    }
    expect(preg_match_all('/MAIL_MAILER:\s*smtp/', $ci))->toBe(preg_match_all('/MAIL_HOST:\s*127\.0\.0\.1/', $ci));
});
