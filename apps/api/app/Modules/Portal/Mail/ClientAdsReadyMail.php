<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use App\Modules\Editing\Services\ClientAdNotifier;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PL-8 Part 2 (plan §9): "<Agency> has sent ads for your review" (first sending) or "Updated ads are ready for your review" (send
 * again), to every person of the brand whose access is not removed. FIXED text with the agency's name, the batch's name (made mail-safe,
 * {@see ClientAdNotifier::mailSafe()}), the number of ads and the plain portal link to the Ads tab. Never the batch's note (Q4), a
 * thumbnail, a link to a file, a person's name or a token. Sent straight (not queued), so the address never sits in `jobs`.
 */
final class ClientAdsReadyMail extends PortalMailable
{
    public function __construct(
        public readonly string $agencyName,
        public readonly string $batchName,
        public readonly int $count,
        public readonly string $portalUrl,
        public readonly bool $again,
        string $locale,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        $key = $this->again ? 'client_ads.ads_updated.subject' : 'client_ads.ads_ready.subject';

        return new Envelope(subject: (string) __($key, ['agency' => $this->agencyName], $this->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.portal.ads-ready', with: [
            'agencyName' => $this->agencyName,
            'batchName' => $this->batchName,
            'count' => $this->count,
            'portalUrl' => $this->portalUrl,
            'again' => $this->again,
            'lang' => $this->locale,
        ]);
    }
}
