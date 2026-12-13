<?php

declare(strict_types=1);

namespace App\Modules\Ai\Provider;

/** What came back. `outcome`: `complete`, `refused` (the model would not), `cut` (it ran out of room, so the text is not whole). */
final readonly class AiAnswer
{
    public const COMPLETE = 'complete';

    public const REFUSED = 'refused';

    public const CUT = 'cut';

    public function __construct(
        public string $outcome,
        public string $text,
        public int $inputTokens,
        public int $outputTokens,
    ) {}
}
