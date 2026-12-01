<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * PL-5.1: who is answering or commenting. A person of the brand (`client`, by id: the Strategy module never loads a Portal model) or an
 * agency user. An agency user who records an answer FOR the client carries a required reason and an optional typed name (ruling 8): the
 * answer is stored as `agency_on_behalf`, never as a client's own. There is no way to build a `client` actor from a user.
 */
final class ClientActor
{
    public const string CLIENT = 'client';

    public const string AGENCY = 'agency';

    /** Stored when the agency screen of before Stage 2 records an answer without a reason (the web is not asked for one yet). */
    public const string LEGACY_REASON = 'Recorded from the agency screen; no reason was asked at the time.';

    private function __construct(
        public readonly string $kind,
        public readonly ?int $personId,
        public readonly ?User $user,
        public readonly ?string $reason,
        public readonly ?string $name,
        public readonly ?Authenticatable $model = null,
    ) {}

    public static function client(int $personId, ?Authenticatable $model = null): self
    {
        return new self(self::CLIENT, $personId, null, null, null, $model);
    }

    public static function agency(User $user, ?string $reason = null, ?string $name = null): self
    {
        return new self(self::AGENCY, null, $user, $reason, $name);
    }

    /** Audit actor: the person (typed `client_person`) or the user. @return array{0: ?Authenticatable, 1: string} */
    public function auditActor(): array
    {
        return $this->isClient() ? [$this->model, 'client_person'] : [$this->user, 'user'];
    }

    public function isClient(): bool
    {
        return $this->kind === self::CLIENT;
    }
}
