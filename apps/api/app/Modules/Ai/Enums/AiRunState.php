<?php

declare(strict_types=1);

namespace App\Modules\Ai\Enums;

/** `refused`: a limit or the model itself said no. `failed`: it went wrong. Both leave the run's line and nothing else. */
enum AiRunState: string
{
    case Asked = 'asked';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
    case Refused = 'refused';

    /** @return list<string> */
    public static function going(): array
    {
        return [self::Asked->value, self::Running->value];
    }

    public function isGoing(): bool
    {
        return $this === self::Asked || $this === self::Running;
    }
}
