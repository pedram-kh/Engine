<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-8 (plan §3.1): a named set of agency-approved editing jobs of ONE wave, sent to that wave's brand. `sent` (with the brand) or
 * `withdrawn` (gone from the portal at once: the next read is the portal's one fixed 404). The brand is the wave's brand, copied at send.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property string $name
 * @property string $state
 * @property bool $downloads_enabled
 * @property string|null $note
 * @property int|null $sent_by_user_id
 * @property Carbon $sent_at
 * @property int|null $withdrawn_by_user_id
 * @property Carbon|null $withdrawn_at
 * @property int $send_count
 * @property int $revision
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class ClientAdBatch extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string SENT = 'sent';

    public const string WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'brand_id', 'wave_id', 'name', 'state', 'downloads_enabled', 'note', 'sent_by_user_id', 'sent_at',
        'withdrawn_by_user_id', 'withdrawn_at', 'send_count', 'revision',
    ];

    protected function casts(): array
    {
        return [
            'downloads_enabled' => 'boolean', 'sent_at' => 'datetime', 'withdrawn_at' => 'datetime', 'send_count' => 'integer', 'revision' => 'integer',
        ];
    }
}
