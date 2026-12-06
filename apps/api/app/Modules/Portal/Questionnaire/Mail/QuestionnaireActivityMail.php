<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To an agency admin or manager: the brand's people submitted the onboarding questionnaire, changed it after submitting, or commented on an answer. PL-6X.1
 * ruling 4. Scalars only. It names the brand and links to the answers page; it NEVER carries an answer, a file name or a person's address
 * (an e-mail can be forwarded outside the agency). Localized to the recipient's language at queue time.
 */
final class QuestionnaireActivityMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $brandName,
        public string $kind,
        public string $actionUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: trans("portal.questionnaire.activity.{$this->kind}.subject", ['brand' => $this->brandName]),
            tags: ['portal', 'questionnaire'],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.portal.questionnaire-activity',
            with: [
                'recipientName' => $this->recipientName,
                'brandName' => $this->brandName,
                'key' => $this->kind,
                'actionUrl' => $this->actionUrl,
                'appName' => config('app.name'),
            ],
        );
    }
}
