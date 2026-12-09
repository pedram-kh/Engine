<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;

/**
 * PL-8 (plan §3.3): who is reading editing comments. Three kinds, each with the rule of {@see EditingCommentScope}:
 *  - `agency`: an admin, manager or staff member of the agency;
 *  - `editor`: an editor of the agency (the job check stays with the PL-7 services);
 *  - `client`: a person of one brand of the agency, signed in to the portal.
 */
final class Viewer
{
    public const string AGENCY = 'agency';

    public const string EDITOR = 'editor';

    public const string CLIENT = 'client';

    private function __construct(
        public readonly string $kind,
        public readonly int $agencyId,
        public readonly ?int $userId,
        public readonly ?int $personId,
        public readonly ?int $brandId,
    ) {}

    /** An agency user of the request's agency: an editor when their role there is editor, else the agency team. */
    public static function forUser(User $user, int $agencyId): self
    {
        return EditingAccess::isEditor($user) ? self::editor($agencyId, $user->id) : self::agency($agencyId, $user->id);
    }

    public static function agency(int $agencyId, int $userId): self
    {
        return new self(self::AGENCY, $agencyId, $userId, null, null);
    }

    public static function editor(int $agencyId, int $userId): self
    {
        return new self(self::EDITOR, $agencyId, $userId, null, null);
    }

    public static function client(ClientPerson $person): self
    {
        return new self(self::CLIENT, (int) $person->agency_id, null, $person->id, (int) $person->brand_id);
    }

    public function isEditor(): bool
    {
        return $this->kind === self::EDITOR;
    }

    public function isClient(): bool
    {
        return $this->kind === self::CLIENT;
    }
}
