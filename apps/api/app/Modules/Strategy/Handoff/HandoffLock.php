<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use App\Modules\Strategy\Services\StrategyRuleViolation;

/**
 * PL-6.2 Q1: what a SENT brief locks. Called by the one writer of client answers, INSIDE the wave lock, so a check cannot race a send.
 *
 *  - the client's answer on the CREATOR once a brief exists for the slot (sent, and also declined: the slot stays as the agency's record);
 *  - the client's answers on every SCRIPT VERSION that is part of a sent brief.
 * A NEW version of a script is a new subject: it can still be sent to the client and answered, and "Send update" then delivers it.
 *
 * The flag is read first: with it off no brief can exist and nothing is queried (a normal campaign has no wave and never gets here).
 */
final class HandoffLock
{
    public static function assertCreatorAnswerOpen(int $waveCreatorId): void
    {
        if (! HandoffEnabled::active()) {
            return;
        }
        if (HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $waveCreatorId)->exists()) {
            throw StrategyRuleViolation::answerLockedAfterSend();
        }
    }

    public static function assertScriptVersionAnswerOpen(int $scriptVersionId): void
    {
        if (! HandoffEnabled::active()) {
            return;
        }
        if (HandoffBriefVersionScript::query()->where('script_version_id', $scriptVersionId)->exists()) {
            throw StrategyRuleViolation::answerLockedAfterSend();
        }
    }
}
