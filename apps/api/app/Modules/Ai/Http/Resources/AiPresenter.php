<?php

declare(strict_types=1);

namespace App\Modules\Ai\Http\Resources;

use App\Modules\Ai\Drafting\DraftKind;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Services\AiMoney;

/** What the agency's screens get (PL-9.1 and 9.2). Never the provider's name, a cost, or the list of fields sent: those are the log's. */
final class AiPresenter
{
    /** @return array<string, mixed> */
    public static function run(AiRun $run): array
    {
        return [
            'id' => $run->ulid,
            'kind' => $run->kind->value,
            'state' => $run->state->value,
            'reason' => $run->failure_code,
            'asked_by' => $run->askedBy?->name,
            'asked_at' => $run->asked_at->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'with_file' => $run->brand_file_id !== null,
            // A script: the concept it was written from (null: deleted since). A translation: the two letters of its language.
            'concept' => $run->concept?->ulid,
            'language' => $run->language,
        ];
    }

    /**
     * @param  list<string>  $taken  the fields that have no free place any more ({@see DraftKind::taken()}); only a draft that waits can have them
     * @return array<string, mixed>
     */
    public static function draft(AiDraft $draft, array $taken = []): array
    {
        return [
            'id' => $draft->ulid,
            'kind' => $draft->kind->value,
            'state' => $draft->state->value,
            'position' => $draft->position,
            'persona' => $draft->persona?->ulid,
            'usp' => $draft->usp?->ulid,
            'content' => $draft->content,
            'edited' => $draft->edited_at !== null,
            // The fields that are longer than the field they are for: it cannot be accepted until a person shortened them (ruling R2).
            'too_long' => $draft->tooLong(),
            // The fields that name a USP or a persona by a code ("U2"): the same rule (fix F6 of the PL-9.1 walk).
            'has_code' => $draft->internalCodes(),
            // Somebody wrote there since, or the hook or line is gone: it cannot be accepted until these fields are emptied.
            'place_taken' => $taken,
            // Only a translation: to look at, not refused (rulings T1, T3 and T4).
            'number_missing' => $draft->numbersMissing(),
            'check_on_screen' => $draft->onScreenToCheck(),
            'speaker_not_said' => $draft->speakerNotSaid(),
            // Only a translation asked for again (ruling D2): the fields where accepting replaces AI text that nobody touched.
            'replaces' => $draft->replacesAiText(),
            'became' => ($draft->becameUsp ?? $draft->becameCell ?? $draft->becameConcept ?? $draft->becameScript)?->ulid,
        ];
    }

    /**
     * @param  array{limit_set: bool, agency_used: int, agency_limit: int|null, percent: int, used_up: bool}  $overview
     * @return array<string, mixed>
     */
    public static function budget(array $overview, bool $withAmounts): array
    {
        return [
            'limit_set' => $overview['limit_set'],
            'nearly_used' => $overview['limit_set'] && $overview['percent'] >= 80 && ! $overview['used_up'],
            'used_up' => $overview['used_up'],
            // Admins and managers see the agency's own amounts; staff see only the two words above.
            'used_cents' => $withAmounts ? AiMoney::toCents($overview['agency_used']) : null,
            'limit_cents' => $withAmounts && $overview['agency_limit'] !== null ? intdiv($overview['agency_limit'], AiMoney::MICROS_PER_CENT) : null,
        ];
    }
}
