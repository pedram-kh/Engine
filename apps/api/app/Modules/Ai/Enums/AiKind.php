<?php

declare(strict_types=1);

namespace App\Modules\Ai\Enums;

/** What a run writes drafts of. PL-9.1: the USPs of a wave, and the messaging matrix of one market. */
enum AiKind: string
{
    case Usps = 'usps';
    case Matrix = 'matrix';
}
