<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Services\AiRefused;
use App\Modules\Brands\Models\Brand;
use App\Modules\Strategy\Services\StrategyText;

/**
 * WHAT the script is about, in one short line (PL-9.2, ruling T2): it goes with every script draft and every translation, because a script often
 * never names the product and a model then guesses what it is. What the person who asks typed wins; then the product of the concept; then the
 * brand's product when its questionnaire names exactly one. Otherwise nobody guesses: the run is refused and the person types it.
 */
final class ProductLine
{
    /** @throws AiRefused */
    public static function for(Brand $brand, Asked $asked): string
    {
        $line = StrategyText::clean($asked->product) ?? StrategyText::clean($asked->concept?->product) ?? self::ofBrand($brand)['line'];

        return $line ?? throw AiRefused::productNeeded();
    }

    /** @return array{line: string|null, names: list<string>} what the screen fills in for the person, and the names to pick from */
    public static function ofBrand(Brand $brand): array
    {
        $names = UspDrafts::answers($brand, ['products'])['products'] ?? [];
        $names = is_array($names) ? array_values(array_filter($names, 'is_string')) : [];

        return ['line' => count($names) === 1 ? $names[0] : null, 'names' => $names];
    }
}
