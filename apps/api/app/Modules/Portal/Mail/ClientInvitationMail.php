<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "You can now see {brand} on Catalyst" (PL-4.1, ruling 2). The brand's plain portal link and nothing else: NO token, NO
 * sign-in button, no name of the person, no name of a staff member. The agency and brand names are the only text staff typed,
 * and Blade escapes them. Queued like every other mailable (the payload holds names and the link, no code).
 */
final class ClientInvitationMail extends PortalMailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $agencyName,
        public readonly string $brandName,
        public readonly string $portalUrl,
        string $locale,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('portal.invitation.subject', ['brand' => $this->brandName], $this->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.portal.invitation', with: [
            'agencyName' => $this->agencyName,
            'brandName' => $this->brandName,
            'portalUrl' => $this->portalUrl,
            'lang' => $this->locale,
        ]);
    }
}
