<?php

declare(strict_types=1);

namespace App\Modules\Ai\Enums;

/** Ruling Q2: the four limits a platform admin sets. The first three are per month, `run` is per press of the button. */
enum AiLimitScope: string
{
    case Platform = 'platform';
    case AgencyDefault = 'agency_default';
    case Agency = 'agency';
    case Run = 'run';
}
