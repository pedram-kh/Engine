<?php

declare(strict_types=1);

namespace App\Modules\Ai\Provider;

/** A model's list price in millionths of a US dollar per million tokens (2.00 USD is 2 000 000). */
final readonly class AiPrice
{
    public function __construct(public int $inputPerMillion, public int $outputPerMillion) {}

    /** In micros, rounded up. */
    public function cost(int $inputTokens, int $outputTokens): int
    {
        return (int) ceil(($inputTokens * $this->inputPerMillion + $outputTokens * $this->outputPerMillion) / 1_000_000);
    }
}
