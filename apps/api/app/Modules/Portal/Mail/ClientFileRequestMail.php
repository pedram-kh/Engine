<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PL-6X.2 (ruling 10): "a file is needed". FIXED text and one button to the brand's plain portal address. It does NOT name the file, the title or
 * the agency's wording, no person's name, no token. Sent straight (not queued) like the other portal mails, so the address never sits in `jobs`.
 */
final class ClientFileRequestMail extends PortalMailable
{
    public function __construct(
        public readonly string $brandName,
        public readonly string $portalUrl,
        string $locale,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('portal.file_request.subject', ['brand' => $this->brandName], $this->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.portal.file-request', with: [
            'brandName' => $this->brandName,
            'portalUrl' => $this->portalUrl,
            'lang' => $this->locale,
        ]);
    }
}
