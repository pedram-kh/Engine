<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Enums\AiKind;
use LogicException;

/**
 * EVERYTHING that may leave for the AI provider, by kind of draft (PL-9.1, plan §6; inventory §4). It is a list of what may go, not of what
 * may not: a field that is not here cannot be sent, because {@see self::only()} refuses it. `SentFieldsTest` holds the same list by hand and
 * fails when one of the two changes alone.
 *
 * Never here, on purpose: the contact, sign-off and finance people, ad account ids, access links, targets and spend, client comments, internal
 * notes, decisions, creators, agency people, a persona's invented name or its code (a code in the data came back in a text: fix F6), anything about a video.
 */
final class SentFields
{
    /** The questions of the brand's questionnaire a USP draft may use. `products` sends the names only, never the links. */
    public const USP_QUESTIONS = [
        'audience_primary', 'audience_secondary', 'pain_point', 'emotional_driver', 'why_choose', 'brand_feel', 'provocative', 'red_lines',
        'products', 'core_benefit', 'usps', 'pricing', 'offers', 'objections', 'proof_claims', 'legal_constraints',
    ];

    public const USPS = ['title', 'explainer', 'creative_angle', 'copy_seed'];

    public const PERSONAS = ['title', 'summary', 'core_job', 'need', 'drivers', 'goals', 'self_talk', 'barriers'];

    /** @return list<string> */
    public static function for(AiKind $kind): array
    {
        return match ($kind) {
            AiKind::Usps => [
                'brand.name', 'brand.description', 'brand.industry',
                ...array_map(static fn (string $q): string => 'questionnaire.'.$q, self::USP_QUESTIONS),
                // What the wave already has, so that a draft does not repeat it (ruling R1 of 2026-12-14).
                ...array_map(static fn (string $f): string => 'usps.'.$f, self::USPS),
                'file.pdf',
            ],
            AiKind::Matrix => [
                ...array_map(static fn (string $f): string => 'usps.'.$f, self::USPS),
                ...array_map(static fn (string $f): string => 'personas.'.$f, self::PERSONAS),
                'questionnaire.red_lines',
            ],
        };
    }

    /**
     * The log's line: field => number of characters sent (bytes for the file). Throws when a field is not on the list: a mistake in our code,
     * found before anything is sent.
     *
     * @param  array<string, int>  $sizes
     * @return array<string, int>
     */
    public static function only(AiKind $kind, array $sizes): array
    {
        $unlisted = array_diff(array_keys($sizes), self::for($kind));
        if ($unlisted !== []) {
            throw new LogicException('Not on the list of fields that may be sent: '.implode(', ', $unlisted));
        }

        return array_filter($sizes, static fn (int $n): bool => $n > 0);
    }
}
