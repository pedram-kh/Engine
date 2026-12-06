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
        /** PL-6X.2, flag on only: `agency` (the agency added the person) or `colleague` (a client person did). null is today's mail, unchanged. */
        public readonly ?string $kind = null,
        /** PL-6X.2: the brand's questionnaire is sent and not yet submitted, so the mail names it as the first step. */
        public readonly bool $firstStep = false,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        $key = $this->kind === 'colleague' ? 'portal.invitation.subject_colleague' : 'portal.invitation.subject';

        return new Envelope(subject: (string) __($key, ['brand' => $this->brandName], $this->locale));
    }

    public function content(): Content
    {
        if ($this->kind !== null) {
            // PL-6X.2 design: the brand name, the first step, ONE button. No name of the inviter, none of the invitee, no personal link text.
            return new Content(markdown: 'mail.portal.invitation-v2', with: [
                'kind' => $this->kind,
                'firstStep' => $this->firstStep,
                'agencyName' => $this->agencyName,
                'brandName' => $this->brandName,
                'portalUrl' => $this->portalUrl,
                'lang' => $this->locale,
            ]);
        }

        return new Content(markdown: 'mail.portal.invitation', with: [
            'agencyName' => $this->agencyName,
            'brandName' => $this->brandName,
            'portalUrl' => $this->portalUrl,
            'lang' => $this->locale,
        ]);
    }
}
