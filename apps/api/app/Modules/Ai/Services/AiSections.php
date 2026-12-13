<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Drafting\DraftKind;
use App\Modules\Ai\Drafting\MatrixDrafts;
use App\Modules\Ai\Drafting\UspDrafts;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;

/** The section a kind of draft belongs to: which class handles it, whether the client approved it, whether the client sees it. */
final class AiSections
{
    public function __construct(private readonly UspDrafts $usps, private readonly MatrixDrafts $matrix) {}

    public function handler(AiKind $kind): DraftKind
    {
        return match ($kind) {
            AiKind::Usps => $this->usps,
            AiKind::Matrix => $this->matrix,
        };
    }

    /** The CURRENT answer of the client (or of the agency on its behalf) to this section is "approved". */
    public static function approved(Wave $wave, AiKind $kind, ?int $marketId): bool
    {
        return ClientAnswers::currentSectionAnswer($wave->id, $kind->value, $marketId)?->status === 'approved';
    }

    /** True when the section is shared: what is accepted is on the client's screen at once. */
    public static function clientSees(Wave $wave, AiKind $kind, ?WaveMarket $market): bool
    {
        return WaveClientShare::query()->where('wave_id', $wave->id)->where('section', $kind->value)
            ->when($market === null, static fn ($q) => $q->whereNull('market_id'), static fn ($q) => $q->where('market_id', $market?->id))
            ->exists();
    }
}
