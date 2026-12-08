<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Mail;

use App\Modules\Agencies\Services\MemberRemoval;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PL-7.1 Part R (ruling R-5): "Your access to <agency> has ended." The one mail a member gets when a platform admin removes them from an
 * agency ({@see MemberRemoval}). Queued after the removal commits, in the member's own mail language.
 *
 * NO REASON, BY DESIGN: the reason is stored once, in the audit entry, and shown only in the admin panel (R-6). This mail carries the
 * member's name and the agency's name only.
 */
final class AccessEndedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $agencyName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('membership.access_ended.subject', ['agency' => $this->agencyName]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.agencies.access-ended',
            with: [
                'name' => $this->recipientName,
                'agencyName' => $this->agencyName,
            ],
        );
    }
}
