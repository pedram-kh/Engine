<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use RuntimeException;

/** The model's answer is not a draft we can use. `rule` is a word for the log and the tests; the answer itself is never in here. */
final class BadAnswer extends RuntimeException
{
    public function __construct(public readonly string $rule)
    {
        parent::__construct('bad_answer');
    }
}
