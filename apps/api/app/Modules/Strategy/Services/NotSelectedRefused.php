<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use RuntimeException;

/** PL-6.1: why "not selected" is refused for one creator. A code the screen turns into a sentence; never free text. */
final class NotSelectedRefused extends RuntimeException
{
    public const string PENDING_APPLICATION = 'not_selected.pending_application';

    public const string NO_ASSIGNMENT = 'not_selected.no_assignment';

    public const string WRONG_STATE = 'not_selected.wrong_state';

    public const string IN_WORK = 'not_selected.in_work';

    public const string CONTRACT_ATTACHED = 'not_selected.contract_attached';

    public const string NEEDS_CONFIRMATION = 'not_selected.needs_confirmation';

    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
