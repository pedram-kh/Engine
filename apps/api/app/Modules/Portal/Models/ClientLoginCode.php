<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One live one-time code of a client person (PL-4.1): a keyed hash, never the code. A new code replaces (voids) the
 * previous one. Not tenant-scoped: it is read on the signed-out path, always by person id.
 *
 * @property int $id
 * @property int $client_person_id
 * @property string $code_hmac
 * @property int $attempts
 * @property Carbon $expires_at
 */
final class ClientLoginCode extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'client_login_codes';

    protected $fillable = [
        'agency_id', 'brand_id', 'client_person_id', 'code_hmac', 'attempts', 'expires_at', 'consumed_at', 'voided_at',
    ];

    protected $hidden = ['code_hmac'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime', 'voided_at' => 'datetime'];
    }
}
