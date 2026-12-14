<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Core\Enums\Locale;

/**
 * The languages a script may be translated into by the AI (PL-9.2, ruling Q14): the 23 of the app besides English, and Norwegian. Irish and Maltese
 * with a warning. A market can have another language (Serbian, Turkish …): that one is written by hand.
 */
final class Languages
{
    public const NORWEGIAN = 'no';

    /** The screen says that these two are weak. */
    public const WEAK = ['ga', 'mt'];

    public static function offers(string $code): bool
    {
        return self::name($code) !== null;
    }

    /** The English name the model gets. We store two letters and no form; for Norwegian the far more common one is asked for. */
    public static function name(string $code): ?string
    {
        if ($code === self::NORWEGIAN) {
            return 'Norwegian (Bokmål)';
        }

        return $code === Locale::English->value ? null : Locale::tryFrom($code)?->name;
    }
}
