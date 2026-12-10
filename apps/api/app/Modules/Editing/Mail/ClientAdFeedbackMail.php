<?php

declare(strict_types=1);

namespace App\Modules\Editing\Mail;

use App\Modules\Editing\Services\ClientAdNotifier;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PL-8 Part 2 (plan §9): "<Brand> sent feedback on <batch name>: <a> approved, <c> changes", to an agency user (the sender, the wave's
 * creator, the admins and managers), at most one per recipient and batch in 30 minutes ({@see ClientAdNotifier}). Scalars only; the
 * brand and batch names made mail-safe. It NEVER carries a client's note, comment or name (an e-mail can be forwarded outside the
 * agency). NOT queued: it is sent after the commit, so no address is written to `jobs`.
 */
final class ClientAdFeedbackMail extends Mailable
{
    public function __construct(
        public readonly string $recipientName,
        public readonly string $brandName,
        public readonly string $batchName,
        public readonly int $approved,
        public readonly int $changes,
        public readonly string $actionUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('client_ads.feedback.subject', ['brand' => $this->brandName, 'batch' => $this->batchName]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.editing.client-feedback', with: [
            'recipientName' => $this->recipientName,
            'brandName' => $this->brandName,
            'batchName' => $this->batchName,
            'approved' => $this->approved,
            'changes' => $this->changes,
            'actionUrl' => $this->actionUrl,
        ]);
    }
}
