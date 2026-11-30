<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "You can now see {brand} on Catalyst" (PL-4.1, ruling 2). The brand's plain portal link and nothing else: NO token, NO
 * sign-in button, no name of the person, no name of a staff member. The agency and brand names are the only text staff typed,
 * and Blade escapes them. NOT queued: it is sent straight after the commit, like the code mail and the notify mail, so the client's address never sits in `jobs` or `failed_jobs` (PL-4.2 ruling).
 */
final class ClientInvitationMail extends PortalMailable
{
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
