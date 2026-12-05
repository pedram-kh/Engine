<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Send questionnaire" (PL-6X.1 ruling 5): ONE portal mail to the brand's listed people. An invitation only: it names the questionnaire
 * as the first step and links to the brand's plain portal address. NO question, NO answer, NO personal link, NO token, NO name of a person.
 * Sent straight (not queued), like the other portal mails, so a client's address never sits in `jobs`.
 */
final class ClientQuestionnaireMail extends PortalMailable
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
        return new Envelope(subject: (string) __('portal.questionnaire.invite.subject', ['brand' => $this->brandName], $this->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.portal.questionnaire', with: [
            'agencyName' => $this->agencyName,
            'brandName' => $this->brandName,
            'portalUrl' => $this->portalUrl,
            'lang' => $this->locale,
        ]);
    }
}
