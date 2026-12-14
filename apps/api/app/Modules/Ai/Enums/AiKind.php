<?php

declare(strict_types=1);

namespace App\Modules\Ai\Enums;

use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\StrategyLimits;

/**
 * What a run writes drafts of. PL-9.1: the USPs of a wave, and the messaging matrix of one market. PL-9.2: the concepts of one market, one script
 * for a creator's place, and one script in one other language.
 */
enum AiKind: string
{
    case Usps = 'usps';
    case Matrix = 'matrix';
    case Concepts = 'concepts';
    case Scripts = 'scripts';
    case Translation = 'translation';

    /**
     * The text fields of a draft and the most characters each may have, the same as when a person types it. `#` stands for the number of a hook or
     * a line (a new script) or for its ulid (a translation). A field that holds a list of texts: for each of them.
     *
     * @return array<string, int>
     */
    public function lengths(): array
    {
        return match ($this) {
            self::Usps => [
                'title' => StrategyLimits::USP_TITLE, 'explainer' => StrategyLimits::USP_EXPLAINER,
                'creative_angle' => StrategyLimits::USP_CREATIVE_ANGLE, 'copy_seed' => StrategyLimits::USP_COPY_SEED,
            ],
            self::Matrix => ['message_line' => StrategyLimits::MATRIX_LINE, 'rationale' => StrategyLimits::MATRIX_LINE],
            self::Concepts => [
                'title' => StrategyLimits::CONCEPT_TITLE, 'product' => StrategyLimits::CONCEPT_PRODUCT, 'angle' => StrategyLimits::CONCEPT_ANGLE,
                'primary_message' => StrategyLimits::CONCEPT_PRIMARY_MESSAGE, 'hypothesis' => StrategyLimits::CONCEPT_HYPOTHESIS,
                'hook' => StrategyLimits::CONCEPT_HOOK, 'format_visual' => StrategyLimits::CONCEPT_FORMAT_VISUAL,
                'key_points' => StrategyLimits::CONCEPT_KEY_POINT, 'payoff' => StrategyLimits::CONCEPT_PAYOFF, 'cta' => StrategyLimits::CONCEPT_CTA,
            ],
            self::Scripts => [
                'hook_#_audio' => StrategyLimits::HOOK_AUDIO, 'hook_#_overlay' => StrategyLimits::HOOK_OVERLAY, 'hook_#_visual' => StrategyLimits::HOOK_VISUAL,
                'line_#_text' => StrategyLimits::LINE_TEXT, 'line_#_visual' => StrategyLimits::LINE_VISUAL,
            ],
            self::Translation => [
                'hook_#_audio' => StrategyLimits::HOOK_AUDIO, 'hook_#_overlay' => StrategyLimits::HOOK_OVERLAY, 'line_#_text' => StrategyLimits::LINE_TEXT,
            ],
        };
    }

    /** The most characters of one field of a draft; null when it holds no text (a level, a shot type). */
    public function lengthOf(string $field): ?int
    {
        return $this->lengths()[(string) preg_replace('/^(hook|line)_[0-9A-Za-z]+_/', '$1_#_', $field)] ?? null;
    }

    /**
     * The length rule of each text field, for the validator. Only for the kinds whose fields have fixed names.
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

    /** Scripts and their languages have a switch of their own besides `ai_enabled`: with it off there is no script to draft. */
    public function isOn(): bool
    {
        return AiEnabled::active() && (! in_array($this, [self::Scripts, self::Translation], true) || CreatorsScriptsEnabled::active());
    }
}
