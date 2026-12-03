<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PL-6.2: the two mails of the hand-off, "brief received" and "overdue". Nothing else in the hand-off sends mail (the reminders have
 * no mail path in code). The mail names the campaign and links to the brief; it carries no script text, no date, no note, no reason,
 * and no word about a contract.
 */
final class HandoffBriefMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public const string RECEIVED = 'brief_sent';

    public const string OVERDUE = 'ack_overdue';

    public function __construct(
        public readonly string $kind,
        public readonly string $creatorName,
        public readonly string $campaignName,
        public readonly string $assignmentUlid,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('handoff.'.$this->kind.'.subject', ['campaign' => $this->campaignName]));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.handoff.brief',
            with: [
                'kind' => $this->kind,
                'creatorName' => $this->creatorName,
                'campaignName' => $this->campaignName,
                'briefUrl' => rtrim((string) config('app.frontend_main_url', 'http://127.0.0.1:5173'), '/').'/creator/assignments/'.$this->assignmentUlid.'/brief',
            ],
        );
    }
}
