<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Services;

use RuntimeException;

/** PL-7.1 Part R: a removal the server refuses, with its code, plain title and HTTP status. */
final class MemberRemovalRefused extends RuntimeException
{
    public const string NOT_A_MEMBER = 'member.not_found';

    public const string LAST_ADMIN = 'member.last_admin';

    public function __construct(public readonly string $refusal, string $title, public readonly int $status)
    {
        parent::__construct($title);
    }
}
