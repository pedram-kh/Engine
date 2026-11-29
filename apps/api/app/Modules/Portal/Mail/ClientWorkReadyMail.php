<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use App\Modules\Portal\Services\ClientNotifyService;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "There is new work for you to look at" (PL-4.2 ruling 11). ONE fixed message: the agency and brand names (typed by staff, escaped by
 * Blade) and the brand's plain portal link. No wave name, no item name, no content, no token, no button that signs in.
 *
 * NOT queued, on purpose: a queued mailable is stored with the address in the `jobs` table (and in `failed_jobs` when it fails). This
 * one is sent straight after the commit by {@see ClientNotifyService}, like the sign-in code.
 */
final class ClientWorkReadyMail extends PortalMailable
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
        return new Envelope(subject: (string) __('portal.work_ready.subject', ['brand' => $this->brandName], $this->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.portal.work-ready', with: [
            'agencyName' => $this->agencyName,
            'brandName' => $this->brandName,
            'portalUrl' => $this->portalUrl,
            'lang' => $this->locale,
        ]);
    }
}
