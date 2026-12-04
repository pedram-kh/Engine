<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Creators\Models\Creator;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * PL-6.2 Q6: a date ends at the END OF THE DAY in the creator's stored time zone (`users.timezone`), else UTC.
 * Found in the code (not assumed): `users.timezone` exists (a string, default 'UTC'); there is no time zone on the creator row.
 */
final class HandoffClock
{
    public static function zoneOf(Creator $creator): string
    {
        $zone = $creator->user?->timezone;

        return is_string($zone) && $zone !== '' && in_array($zone, DateTimeZone::listIdentifiers(), true) ? $zone : 'UTC';
    }

    /**
     * PL-6.2 F8 (ruling E): the zone the creator CHOSE, to be named on her brief page; null when she has none. `users.timezone` is
     * 'UTC' by column default, so a bare 'UTC' is read as "no zone stored" and the page names none (the dates still end at midnight UTC).
     */
    public static function storedZone(Creator $creator): ?string
    {
        $zone = self::zoneOf($creator);

        return $zone === 'UTC' ? null : $zone;
    }

    /** The instant the given date (Y-m-d) ends for this creator. */
    public static function endOf(string $date, Creator $creator): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::zoneOf($creator))->endOfDay();
    }

    /** The creator's current calendar day (Y-m-d) at the given instant. */
    public static function dayAt(CarbonImmutable $now, Creator $creator): string
    {
        return $now->setTimezone(self::zoneOf($creator))->toDateString();
    }
}
