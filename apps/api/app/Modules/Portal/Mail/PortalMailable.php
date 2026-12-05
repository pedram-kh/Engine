<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;

/**
 * Base of every mail to a client person. It carries two informational headers (no guard reads them since 2026-12-05):
 *
 *   X-Catalyst-Portal         marks the message as client-portal mail;
 *   X-Catalyst-Portal-Mailer  the mailer {@see PortalMailer} chose.
 *
 * Nothing here holds a name, an address or a code.
 */
abstract class PortalMailable extends Mailable
{
    public const HEADER = 'X-Catalyst-Portal';

    public const HEADER_MAILER = 'X-Catalyst-Portal-Mailer';

    /** Set by {@see PortalMailer} before the mail is sent or queued. Empty means "not sent through the portal mailer" (informational only: nothing cancels a message any more). */
    public string $portalMailer = '';

    public function headers(): Headers
    {
        $text = [self::HEADER => '1'];
        if ($this->portalMailer !== '') {
            $text[self::HEADER_MAILER] = $this->portalMailer;
        }

        return new Headers(text: $text);
    }
}
