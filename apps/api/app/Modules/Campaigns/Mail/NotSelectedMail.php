<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PL-6.1 ruling 9: "An update on {campaign}". The agency's optional note is NEVER in the mail (it is shown in the app only), and
 * neither is anything about how the creator got there: an applicant and an invited creator read the same words.
 */
final class NotSelectedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $creatorName,
        public readonly string $campaignName,
        public readonly string $assignmentUlid,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('campaigns.assignment_notifications.not_selected.email.subject', ['campaign' => $this->campaignName]));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.campaigns.not-selected',
            with: [
                'creatorName' => $this->creatorName,
                'campaignName' => $this->campaignName,
                'assignmentUrl' => rtrim((string) config('app.frontend_main_url', 'http://127.0.0.1:5173'), '/').'/creator/assignments/'.$this->assignmentUlid,
            ],
        );
    }
}
