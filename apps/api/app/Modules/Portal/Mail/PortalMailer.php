<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use Illuminate\Support\Facades\Mail;

/**
 * The one door for mail to a client person (PL-4.1 ruling 10, CHANGED by Pedram on 2026-12-05, PL-6X.1 ruling 12).
 *
 * Portal mail follows the configured default mailer in EVERY environment, like every other mail type of the product. There is
 * no catcher rule and no guard any more: a machine configured with real mail credentials sends portal mail for real. Tests,
 * walks and CI choose a catcher or a fake mailer by configuration (`MAIL_MAILER`), see `PortalMailerConfigTest`.
 */
final class PortalMailer
{
    /** The mailer name: always the configured default. */
    public static function mailerName(): string
    {
        return (string) config('mail.default');
    }

    /** Send now (the caller decides when: after commit). The address is the stored address of the person. */
    public static function send(string $to, PortalMailable $mail): void
    {
        $name = self::mailerName();
        $mail->portalMailer = $name;
        $mail->from(self::fromAddress(), self::fromName());
        self::applyReplyTo($mail);
        Mail::mailer($name)->to($to)->send($mail);
    }

    /** Queue for the worker (a queued mailable keeps its mailer name). */
    public static function queue(string $to, PortalMailable $mail): void
    {
        $name = self::mailerName();
        $mail->portalMailer = $name;
        $mail->from(self::fromAddress(), self::fromName());
        self::applyReplyTo($mail);
        Mail::mailer($name)->to($to)->queue($mail);
    }

    private static function fromAddress(): string
    {
        return (string) (config('portal.mail.from_address') ?: config('mail.from.address'));
    }

    private static function fromName(): string
    {
        return (string) (config('portal.mail.from_name') ?: config('mail.from.name'));
    }

    private static function applyReplyTo(PortalMailable $mail): void
    {
        $reply = config('portal.mail.reply_to');
        if (is_string($reply) && $reply !== '') {
            $mail->replyTo($reply);
        }
    }
}
