<?php

declare(strict_types=1);

namespace App\Modules\Ai\Enums;

/** Only `proposed` waits for a person; every other state is final. `expired`: nobody decided for 90 days and the text was deleted. */
enum AiDraftState: string
{
    case Proposed = 'proposed';
    case Accepted = 'accepted';
    case AcceptedEdited = 'accepted_edited';
    case ThrownAway = 'thrown_away';
    case Replaced = 'replaced';
    case Expired = 'expired';
}
