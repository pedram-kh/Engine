<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-8 (plan §3.1): the brand's DRAFT decision on one sent item, before Submit. At most one per item. "Not reviewed" is no row; clearing
 * deletes the row. Any person of the brand may set, change or clear it (R3); the row keeps the last person. Never shown to the agency.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $item_id
 * @property string $decision
 * @property string|null $note
 * @property int|null $client_person_id
 * @property Carbon $decided_at
 * @property int $revision
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class ClientAdDraft extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string APPROVED = 'approved';

    public const string CHANGES_REQUESTED = 'changes_requested';

    /** @var list<string> */
    protected $fillable = ['agency_id', 'item_id', 'decision', 'note', 'client_person_id', 'decided_at', 'revision'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'revision' => 'integer'];
    }
}
