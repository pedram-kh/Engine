<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Enums;

use App\Modules\Strategy\Services\ScriptStatusService;

/**
 * The review status of a script (PL-3.3, C1). Stored in `wave_scripts.status`; written ONLY by
 * {@see ScriptStatusService} (an architecture test pins that). Editing never changes it: only a
 * move, a send or a recorded decision does.
 */
enum ScriptStatus: string
{
    case Draft = 'draft';
    case InternalReview = 'internal_review';
    case ClientReview = 'client_review';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';

    /** The two statuses a person may ask for with `POST .../status` (the others come from a send or a decision). */
    public function isManualTarget(): bool
    {
        return $this === self::Draft || $this === self::InternalReview;
    }
}
