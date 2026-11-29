<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The one-time code (PL-4.1, ruling 3). The code is in the BODY, never the subject (subjects show on lock screens). It is
 * NOT queued: a queued mailable is stored in the queue table (and in `failed_jobs` on failure) with its code, and a code must
 * not rest anywhere but the sender's own request. It is sent in the request that issued it, after commit (a difference from
 * the plan, which said queued).
 */
final class ClientCodeMail extends PortalMailable
{
    public function __construct(
        private readonly string $brandName,
        private readonly string $code,
        private readonly int $minutes,
        string $locale,
    ) {
        $this->locale($locale);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['brandName' => $this->brandName, 'code' => '[hidden]'];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('portal.code.subject', ['brand' => $this->brandName], $this->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.portal.code', with: [
            'code' => $this->code,
            'minutes' => $this->minutes,
            'lang' => $this->locale,
        ]);
    }
}
