<?php

declare(strict_types=1);

namespace App\Modules\Ai\Http\Resources;

use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Services\AiMoney;

/** What the agency's screens get (PL-9.1). Never the provider's name, a cost, or the list of fields sent: those are the log's. */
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
        ];
    }

    /** @return array<string, mixed> */
    public static function draft(AiDraft $draft): array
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
            'became' => ($draft->becameUsp ?? $draft->becameCell)?->ulid,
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
