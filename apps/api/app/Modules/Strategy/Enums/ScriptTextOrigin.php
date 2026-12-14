<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Enums;

/**
 * Where a text of a script came from (PL-9.2): a person typed it, or it is an AI draft a person accepted and nobody changed since. The first
 * change by hand makes it a person's.
 */
enum ScriptTextOrigin: string
{
    case Manual = 'manual';
    case Ai = 'ai';
}
