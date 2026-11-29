<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A remembered browser of a client person (PL-4.1), which is also their sign-in history. Ids and dates only: no IP, no
 * user agent. `session_id` points at the person's `portal_sessions` row.
 *
 * @property int $id
 * @property string $ulid
 * @property int $client_person_id
 * @property string|null $session_id
 * @property Carbon|null $last_seen_at
 */
final class ClientDevice extends Model
{
    use HasUlid;

    public const UPDATED_AT = null;

    protected $table = 'client_devices';

    protected $fillable = [
        'agency_id', 'brand_id', 'client_person_id', 'session_id', 'method', 'last_seen_at', 'expires_at', 'revoked_at', 'revoke_reason',
    ];

    protected $hidden = ['session_id'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
