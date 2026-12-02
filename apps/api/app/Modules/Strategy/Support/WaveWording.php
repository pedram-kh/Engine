<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Support;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Strategy\Features\HandoffEnabled;

/**
 * PL-6.1: the ONE rule, in ONE place, for "this campaign gets the wave behaviour" (candidate wording, silent application
 * acceptance, no blocking before Confirmed, "not selected", no draft form). Every PL-6 branch on a path that normal
 * campaigns also use asks this and nothing else.
 *
 * The campaign type is read first (it is already on the loaded model: no query). A normal campaign returns false before
 * the flag is touched: no Pennant read, no query, no cache read (WaveWordingTest pins it).
 */
final class WaveWording
{
    public static function applies(Campaign $campaign): bool
    {
        return $campaign->isForWave() && HandoffEnabled::active();
    }
}
