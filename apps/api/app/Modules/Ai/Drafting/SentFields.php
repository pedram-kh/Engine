<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Enums\AiKind;
use LogicException;

/**
 * EVERYTHING that may leave for the AI provider, by kind of draft (PL-9.1 and 9.2, plan §6; inventory §4). It is a list of what may go, not of what
 * may not: a field that is not here cannot be sent, because {@see self::only()} refuses it. `SentFieldsTest` holds the same list by hand and
 * fails when one of the two changes alone.
 *
 * Never here, on purpose: the contact, sign-off and finance people, ad account ids, access links, targets and spend, client comments, internal
 * notes, decisions, a creator's name, handle or profile, agency people, a persona's invented name or its code (a code in the data came back in a text: fix F6), anything about a video.
 */
final class SentFields
{
    /** The questions of the brand's questionnaire a USP draft may use. `products` sends the names only, never the links. */
    public const USP_QUESTIONS = [
        'audience_primary', 'audience_secondary', 'pain_point', 'emotional_driver', 'why_choose', 'brand_feel', 'provocative', 'red_lines',
        'products', 'core_benefit', 'usps', 'pricing', 'offers', 'objections', 'proof_claims', 'legal_constraints',
    ];

    public const USPS = ['title', 'explainer', 'creative_angle', 'copy_seed'];

    /** Not `hypothesis`: why the agency thinks it could work is for the agency, not for a script (the thought behind ruling Q11). */
    public const CONCEPT = ['title', 'funnel_stage', 'angle', 'primary_message', 'hook', 'format_visual', 'key_points', 'payoff', 'cta'];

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
            AiKind::Concepts => [
                ...array_map(static fn (string $f): string => 'usps.'.$f, self::USPS),
                ...array_map(static fn (string $f): string => 'personas.'.$f, self::PERSONAS),
                // The level and the message of a cell. Its `rationale` is the agency's internal reason and stays here.
                'matrix.level', 'matrix.message_line',
                'concepts.title',
                'questionnaire.products', 'questionnaire.offers', 'questionnaire.red_lines', 'questionnaire.legal_constraints',
            ],
            // Nothing of the matrix (ruling Q11): a script brief never uses a cell's internal reason. Nothing of the creator, not even a name.
            AiKind::Scripts => [
                'product.line',
                ...array_map(static fn (string $f): string => 'concept.'.$f, self::CONCEPT),
                ...array_map(static fn (string $f): string => 'personas.'.$f, self::PERSONAS),
                ...array_map(static fn (string $f): string => 'usps.'.$f, self::USPS),
                'script.angle', 'script.setting', 'script.duration_seconds',
                // What stands in the script already, so that the new parts fit it (ruling D1 of 2026-12-14).
                'script.hook_audio', 'script.hook_overlay', 'script.hook_visual', 'script.line_text', 'script.line_visual',
                'questionnaire.red_lines', 'questionnaire.legal_constraints',
            ],
            // The one thing about the creator that goes out: whether a woman or a man speaks, as the person who asked said it (ruling T1).
            AiKind::Translation => [
                'product.line', 'speaker.gender', 'script.language', 'script.hook_audio', 'script.hook_overlay', 'script.line_text', 'questionnaire.products',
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
