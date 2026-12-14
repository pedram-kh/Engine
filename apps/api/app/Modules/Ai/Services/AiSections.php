<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Drafting\ConceptDrafts;
use App\Modules\Ai\Drafting\DraftKind;
use App\Modules\Ai\Drafting\Languages;
use App\Modules\Ai\Drafting\MatrixDrafts;
use App\Modules\Ai\Drafting\Place;
use App\Modules\Ai\Drafting\ScriptDrafts;
use App\Modules\Ai\Drafting\TranslationDrafts;
use App\Modules\Ai\Drafting\UspDrafts;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Waves\Models\Wave;

/** The section a kind of draft belongs to: which class handles it, whether it takes a draft now, whether the client sees it. */
final class AiSections
{
    public function __construct(
        private readonly UspDrafts $usps,
        private readonly MatrixDrafts $matrix,
        private readonly ConceptDrafts $concepts,
        private readonly ScriptDrafts $scripts,
        private readonly TranslationDrafts $translations,
    ) {}

    public function handler(AiKind $kind): DraftKind
    {
        return match ($kind) {
            AiKind::Usps => $this->usps,
            AiKind::Matrix => $this->matrix,
            AiKind::Concepts => $this->concepts,
            AiKind::Scripts => $this->scripts,
            AiKind::Translation => $this->translations,
        };
    }

    /**
     * Why no draft can be asked for or accepted here now, or null. Read when it is asked, by the job, when the answer is saved and when a draft is
     * accepted: each time under the wave lock or just before it.
     */
    public static function closed(Wave $wave, AiKind $kind, Place $place): ?AiRefused
    {
        if (in_array($kind, [AiKind::Scripts, AiKind::Translation], true)) {
            // A new script needs the creator's place; everything else the script itself, live and still a draft (plan §5.3).
            return match (true) {
                $kind === AiKind::Translation && $place->script === null, $place->script === null && $place->slot === null, $place->script?->archived_at !== null => AiRefused::scriptGone(),
                $place->script !== null && $place->script->status !== ScriptStatus::Draft => AiRefused::scriptNotDraft(),
                $kind === AiKind::Translation && ! Languages::offers((string) $place->language) => AiRefused::languageNotOffered(),
                default => null,
            };
        }

        return self::approved($wave, $kind, $place) ? AiRefused::sectionApproved() : null;
    }

    /**
     * The CURRENT answer of the client (or of the agency on its behalf) to this section is "approved". Concepts are answered one by one, and a draft
     * only adds one: their section has no answer.
     */
    public static function approved(Wave $wave, AiKind $kind, Place $place): bool
    {
        return in_array($kind, [AiKind::Usps, AiKind::Matrix], true)
            && ClientAnswers::currentSectionAnswer($wave->id, $kind->value, $place->market?->id)?->status === 'approved';
    }

    /**
     * True when the section is shared: what is accepted is on the client's screen at once. Never for a concept or a script: the client reads the
     * copy somebody sent ({@see ConceptVersions}, {@see ScriptVersionService}).
     */
    public static function clientSees(Wave $wave, AiKind $kind, Place $place): bool
    {
        $market = $place->market?->id;

        return in_array($kind, [AiKind::Usps, AiKind::Matrix], true)
            && WaveClientShare::query()->where('wave_id', $wave->id)->where('section', $kind->value)
                ->when($market === null, static fn ($q) => $q->whereNull('market_id'), static fn ($q) => $q->where('market_id', $market))
                ->exists();
    }
}
