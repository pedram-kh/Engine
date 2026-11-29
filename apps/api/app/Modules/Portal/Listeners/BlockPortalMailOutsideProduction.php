<?php

declare(strict_types=1);

namespace App\Modules\Portal\Listeners;

use App\Modules\Portal\Mail\PortalMailable;
use App\Modules\Portal\Mail\PortalMailer;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;

/**
 * The hard guard of PL-4.1 ruling 10. Outside production a client-portal message may only leave through the local mail
 * catcher (or the in-memory `array` mailer in tests). Anything else is cancelled before it reaches a transport: Laravel
 * does not send a message when a `MessageSending` listener returns false.
 *
 * Fails closed: a portal message with no mailer header is cancelled too. Logs the fact only (never an address, subject or body).
 */
final class BlockPortalMailOutsideProduction
{
    public function handle(MessageSending $event): ?bool
    {
        $headers = $event->message->getHeaders();
        if (! $headers->has(PortalMailable::HEADER)) {
            return null; // not client-portal mail: not this guard's business
        }
        if (PortalMailer::isProduction()) {
            return null;
        }

        $mailer = $headers->has(PortalMailable::HEADER_MAILER) ? $headers->get(PortalMailable::HEADER_MAILER)?->getBodyAsString() : '';
        if (in_array($mailer, PortalMailer::NON_PRODUCTION_MAILERS, true)) {
            return null;
        }

        Log::warning('portal.mail.blocked_outside_production', ['mailer' => $mailer === '' ? 'none' : 'other']);

        return false;
    }
}
