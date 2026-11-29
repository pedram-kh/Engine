<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;

/**
 * Base of every mail to a client person. It carries two headers and nothing else the guard needs:
 *
 *   X-Catalyst-Portal         marks the message as client-portal mail, so the sending listener can recognise it;
 *   X-Catalyst-Portal-Mailer  the mailer {@see PortalMailer} chose, so the listener can refuse any other.
 *
 * A subclass that is sent any other way (straight through `Mail::to()`) has no second header and is cancelled outside
 * production. Nothing here holds a name, an address or a code.
 */
abstract class PortalMailable extends Mailable
{
    public const HEADER = 'X-Catalyst-Portal';

    public const HEADER_MAILER = 'X-Catalyst-Portal-Mailer';

    /** Set by {@see PortalMailer} before the mail is sent or queued. Empty means "not sent through the portal mailer". */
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
