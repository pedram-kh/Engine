<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property int $client_person_id
 * @property int|null $invited_by_client_person_id
 *
 * PL-6X.2: a row exists only for a person that ANOTHER client person added ("Added by client"). The invitee's row goes with the invitee;
 * the inviter column is set null when the inviter is deleted ("a former client contact").
 */
final class ClientPersonInviter extends Model
{
    use BelongsToAgency;

    public const UPDATED_AT = null;

    protected $table = 'client_person_inviters';

    protected $guarded = [];

    /** @return BelongsTo<ClientPerson, $this> null (the inviter was deleted) reads as "a former client contact" */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(ClientPerson::class, 'invited_by_client_person_id');
    }
}
