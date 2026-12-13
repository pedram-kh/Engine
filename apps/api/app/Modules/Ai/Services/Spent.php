<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

/** What a run cost so far, and whether a request is on its way (then nobody knows what it will cost). Lives only in memory. */
final class Spent
{
    public int $micros = 0;

    public bool $calling = false;
}
