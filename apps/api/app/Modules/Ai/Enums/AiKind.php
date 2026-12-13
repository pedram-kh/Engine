<?php

declare(strict_types=1);

namespace App\Modules\Ai\Enums;

use App\Modules\Strategy\StrategyLimits;

/** What a run writes drafts of. PL-9.1: the USPs of a wave, and the messaging matrix of one market. */
enum AiKind: string
{
    case Usps = 'usps';
    case Matrix = 'matrix';

    /** @return array<string, int> text field => the most characters it may have, the same as when a person types it */
    public function lengths(): array
    {
        return match ($this) {
            self::Usps => [
                'title' => StrategyLimits::USP_TITLE, 'explainer' => StrategyLimits::USP_EXPLAINER,
                'creative_angle' => StrategyLimits::USP_CREATIVE_ANGLE, 'copy_seed' => StrategyLimits::USP_COPY_SEED,
            ],
            self::Matrix => ['message_line' => StrategyLimits::MATRIX_LINE, 'rationale' => StrategyLimits::MATRIX_LINE],
        };
    }

    /**
     * The length rule of each text field, for the validator.
     *
     * @param  list<string>  $except
     * @return array<string, list<string>>
     */
    public function maxRules(array $except = []): array
    {
        $rules = [];
        foreach ($this->lengths() as $field => $max) {
            $rules[$field] = in_array($field, $except, true) ? [] : ['max:'.$max];
        }

        return $rules;
    }
}
