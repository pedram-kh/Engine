<?php

declare(strict_types=1);

namespace App\Modules\Portal\Mail;

use App\Modules\Portal\Listeners\BlockPortalMailOutsideProduction;
use Illuminate\Support\Facades\Mail;

/**
 * The one door for mail to a client person (PL-4.1 ruling 10).
 *
 *  - In every environment that is not `production`, the mailer is `portal_catcher` (the local mail catcher). Nothing else.
 *  - In production, the configured default mailer. This class does not read or set any production mail setting.
 *  - {@see BlockPortalMailOutsideProduction} cancels a portal message outside production that
 *    did not come through here, so a second, careless way of sending cannot reach a real inbox.
 */
final class PortalMailer
{
    /** The mailers a client-portal message may use outside production. `array` holds the message in memory (tests only). */
    public const NON_PRODUCTION_MAILERS = ['portal_catcher', 'array'];

    public const CATCHER = 'portal_catcher';

    public static function isProduction(): bool
    {
        return app()->environment('production');
    }

    /** The mailer name for this environment. */
    public static function mailerName(): string
    {
        return self::isProduction() ? (string) config('mail.default') : self::CATCHER;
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
