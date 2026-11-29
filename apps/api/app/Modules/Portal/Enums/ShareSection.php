<?php

declare(strict_types=1);

namespace App\Modules\Portal\Enums;

/**
 * The six sections an agency can share with a brand's people (PL-4.2 ruling 2). USPs are per wave; the other five are per
 * market. The order is the order of the frame's section tabs.
 */
enum ShareSection: string
{
    case Usps = 'usps';
    case Personas = 'personas';
    case Matrix = 'matrix';
    case Concepts = 'concepts';
    case Creators = 'creators';
    case Scripts = 'scripts';

    public function perMarket(): bool
    {
        return $this !== self::Usps;
    }
}
