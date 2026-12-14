<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Enums;

/** Where a concept came from: a person wrote it, or it was an AI draft a person accepted (PL-9.2). It never changes afterwards. */
enum ConceptOrigin: string
{
    case Manual = 'manual';
    case Ai = 'ai';
}
