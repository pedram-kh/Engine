<?php

declare(strict_types=1);

use App\Modules\Portal\Mail\PortalMailable;
use App\Modules\Portal\Mail\PortalMailer;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

uses(TestCase::class);

/*
 * PL-4.1 S1 (ruling 10): outside production, mail to a client person can only go to the local mail catcher.
 * The catcher is replaced by an in-memory transport here, so nothing leaves the process.
 */

function guardMail(): PortalMailable
{
    return new class extends PortalMailable
    {
        public function envelope(): Envelope
        {
            return new Envelope(subject: 'test');
        }

        public function content(): Content
        {
            return new Content(htmlString: '<p>x</p>');
        }
    };
}

beforeEach(function (): void {
    config([
        'mail.mailers.portal_catcher' => ['transport' => 'array'],
        'mail.mailers.array' => ['transport' => 'array'],
        'mail.mailers.other' => ['transport' => 'array'],
        'mail.from.address' => 'from@example.test',
    ]);
    Mail::purge('portal_catcher');
    Mail::purge('array');
    Mail::purge('other');
});

/** @return list<object> */
function sentOn(string $mailer): array
{
    $transport = Mail::mailer($mailer)->getSymfonyTransport();
    if (! $transport instanceof TransportInterface || ! $transport instanceof ArrayTransport) {
        throw new RuntimeException('The mailer is not the array transport.');
    }

    return array_values($transport->messages()->all());
}

it('uses the catcher in every environment that is not production, and the configured default in production', function (): void {
    foreach (['local', 'testing', 'staging', 'qa'] as $env) {
        app()['env'] = $env;
        expect(PortalMailer::mailerName())->toBe('portal_catcher');
    }
    config(['mail.default' => 'smtp']);
    app()['env'] = 'production';
    expect(PortalMailer::mailerName())->toBe('smtp');
});

it('sends through the catcher when sent the portal way', function (): void {
    app()['env'] = 'staging';
    PortalMailer::send('person@example.test', guardMail());

    expect(sentOn('portal_catcher'))->toHaveCount(1)
        ->and(sentOn('other'))->toHaveCount(0);
});

it('cancels a portal message sent straight through another mailer outside production', function (): void {
    app()['env'] = 'staging';
    Log::spy();

    Mail::mailer('other')->to('person@example.test')->send(guardMail());

    expect(sentOn('other'))->toHaveCount(0)
        ->and(sentOn('portal_catcher'))->toHaveCount(0);
});

it('cancels a portal message that claims a mailer that is not the catcher', function (): void {
    app()['env'] = 'local';
    $mail = guardMail();
    $mail->portalMailer = 'smtp';

    Mail::mailer('other')->to('person@example.test')->send($mail);

    expect(sentOn('other'))->toHaveCount(0);
});

it('does not touch other mail outside production', function (): void {
    app()['env'] = 'staging';
    $plain = new class extends Mailable
    {
        public function envelope(): Envelope
        {
            return new Envelope(subject: 'not portal');
        }

        public function content(): Content
        {
            return new Content(htmlString: '<p>x</p>');
        }
    };

    Mail::mailer('other')->to('someone@example.test')->send($plain);

    expect(sentOn('other'))->toHaveCount(1);
});

it('in production the guard lets a portal message through the configured mailer', function (): void {
    app()['env'] = 'production';
    config(['mail.default' => 'other']);

    PortalMailer::send('person@example.test', guardMail());

    expect(sentOn('other'))->toHaveCount(1);
});

it('the catcher mailer is defined, is smtp, and its host and port come from configuration', function (): void {
    $defined = require base_path('config/mail.php');
    $catcher = $defined['mailers']['portal_catcher'];

    expect($catcher['transport'])->toBe('smtp')
        ->and($catcher['host'])->toBeString()->and($catcher['port'])->toBeInt()
        ->and($catcher['username'])->toBeNull()->and($catcher['password'])->toBeNull()
        ->and(file_get_contents(base_path('config/mail.php')))->toContain("env('PORTAL_MAIL_CATCHER_HOST'");
});

it('carries no address, subject or body in the log when it blocks', function (): void {
    app()['env'] = 'staging';
    $logged = [];
    Log::shouldReceive('warning')->andReturnUsing(function (string $m, array $ctx = []) use (&$logged): void {
        $logged[] = [$m, $ctx];
    });

    Mail::mailer('other')->to('secret.person@example.test')->send(guardMail());

    expect($logged)->toBe([['portal.mail.blocked_outside_production', ['mailer' => 'none']]]);
});
