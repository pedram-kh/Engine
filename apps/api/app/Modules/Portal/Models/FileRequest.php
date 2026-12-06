<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property string $title
 * @property string $status
 * @property int|null $requested_by_user_id
 * @property int|null $withdrawn_by_user_id
 * @property Carbon|null $withdrawn_at
 * @property Carbon|null $fulfilled_at
 * @property Carbon $created_at
 *
 * PL-6X.2: a file the agency asks the brand's people for. Open until a file answers it or the agency withdraws it; it never reopens (ruling 11).
 */
final class FileRequest extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const OPEN = 'open';

    public const FULFILLED = 'fulfilled';

    public const WITHDRAWN = 'withdrawn';

    protected $table = 'file_requests';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['withdrawn_at' => 'datetime', 'fulfilled_at' => 'datetime'];
    }
}
