<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "Your client has been active on a wave" (PL-5.1 S10, ruling 14): to an agency user, at most one per recipient and wave in 30 minutes.
 * Scalars only. It names the brand and the wave and links to the wave's strategy; it NEVER carries what a client wrote (an e-mail can
 * be forwarded outside the agency). Localized at queue time to the recipient's language.
 */
final class ClientActivityMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $brandName,
        public string $waveName,
        public string $actionUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: trans('client_activity.subject', ['brand' => $this->brandName, 'wave' => $this->waveName]),
            tags: ['strategy', 'client-activity'],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.strategy.client-activity',
            with: [
                'recipientName' => $this->recipientName,
                'brandName' => $this->brandName,
                'waveName' => $this->waveName,
                'actionUrl' => $this->actionUrl,
                'appName' => config('app.name'),
            ],
        );
    }
}
