<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

/**
 * Amounts of the AI module: MILLIONTHS OF A US DOLLAR inside, whole cents on the wire. A run can cost less than a cent, so whole cents (the
 * house rule) would round it to nothing; this is the one exception (plan §5.1).
 */
final class AiMoney
{
    public const MICROS_PER_CENT = 10_000;

    public static function fromCents(int $cents): int
    {
        return $cents * self::MICROS_PER_CENT;
    }

    /** Rounded UP: what is shown as used is never less than what was used. */
    public static function toCents(int $micros): int
    {
        return intdiv($micros + self::MICROS_PER_CENT - 1, self::MICROS_PER_CENT);
    }
}
