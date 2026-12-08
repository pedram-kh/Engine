<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Exceptions;

use App\Modules\Agencies\Services\AgencyInvitationService;
use RuntimeException;

/**
 * PL-7.1 Part R (ruling 1): thrown by {@see AgencyInvitationService::accept()} when, under its locks, the invitation turns out to be
 * accepted already or the person turns out to be a live member already: the two answers the controller's pre-checks give, now also
 * for two acceptances at the same moment (never a 500). The controller answers 409 with the same codes as its pre-checks.
 */
final class InvitationAcceptRefusedException extends RuntimeException
{
    public const string ALREADY_ACCEPTED = 'invitation.already_accepted';

    public const string ALREADY_MEMBER = 'invitation.already_member';

    public function __construct(public readonly string $refusal)
    {
        parent::__construct($refusal === self::ALREADY_ACCEPTED
            ? 'This invitation has already been accepted.'
            : 'You are already a member of this agency.');
    }
}
