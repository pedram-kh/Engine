<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Agencies\Models\Agency;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * PL-6.2 Q5: the three dates of a brief, and where they start.
 *
 * The AGENCY holds the rule (settings JSON, three integers, shipped as 2, 18, 16): acknowledge within N working days after the send
 * day; film by N days before go-live; upload by N days before go-live. A working day is Monday to Friday (no holidays: there is no
 * holiday data in the product); the "days before go-live" are calendar days and may land on a weekend (the agency can edit them).
 * Pure functions: no clock, no database except reading the agency's settings.
 */
final class HandoffDates
{
    public const string ACK_KEY = 'handoff_ack_working_days';

    public const string FILM_KEY = 'handoff_film_days_before';

    public const string UPLOAD_KEY = 'handoff_upload_days_before';

    /** @var list<string> */
    public const array RULE_KEYS = [self::ACK_KEY, self::FILM_KEY, self::UPLOAD_KEY];

    public const int DEFAULT_ACK = 2;

    public const int DEFAULT_FILM = 18;

    public const int DEFAULT_UPLOAD = 16;

    /** @return array{handoff_ack_working_days: int, handoff_film_days_before: int, handoff_upload_days_before: int} */
    public static function ruleOf(Agency $agency): array
    {
        $settings = is_array($agency->settings) ? $agency->settings : [];

        return [
            self::ACK_KEY => self::intOr($settings[self::ACK_KEY] ?? null, self::DEFAULT_ACK),
            self::FILM_KEY => self::intOr($settings[self::FILM_KEY] ?? null, self::DEFAULT_FILM),
            self::UPLOAD_KEY => self::intOr($settings[self::UPLOAD_KEY] ?? null, self::DEFAULT_UPLOAD),
        ];
    }

    /** N working days after `$from` (Monday to Friday; Saturday and Sunday are skipped). N = 0 returns the day itself. */
    public static function addWorkingDays(CarbonInterface $from, int $days): CarbonImmutable
    {
        $day = CarbonImmutable::parse($from->toDateString())->startOfDay();
        $left = max(0, $days);
        while ($left > 0) {
            $day = $day->addDay();
            if (! $day->isWeekend()) {
                $left--;
            }
        }

        return $day;
    }

    /**
     * The dates the agency rule gives for a wave going live on `$goLive`, sent on `$sendDay`.
     *
     * @return array{ack: CarbonImmutable, film: CarbonImmutable, upload: CarbonImmutable}
     */
    public static function fromRule(Agency $agency, CarbonInterface $goLive, CarbonInterface $sendDay): array
    {
        $rule = self::ruleOf($agency);
        $live = CarbonImmutable::parse($goLive->toDateString())->startOfDay();

        return [
            'ack' => self::addWorkingDays($sendDay, $rule[self::ACK_KEY]),
            'film' => $live->subDays($rule[self::FILM_KEY]),
            'upload' => $live->subDays($rule[self::UPLOAD_KEY]),
        ];
    }

    private static function intOr(mixed $value, int $default): int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : $default;
    }
}
