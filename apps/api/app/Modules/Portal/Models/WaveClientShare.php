<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One section of one wave (and market) shared with the brand's people (PL-4.2). A row is "on"; off has no row.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property string $section
 * @property int|null $market_id
 * @property int|null $shared_by_user_id
 * @property Carbon $shared_at
 */
final class WaveClientShare extends Model
{
    use BelongsToAgency;

    protected $table = 'wave_client_shares';

    /** @var list<string> */
    protected $fillable = ['agency_id', 'brand_id', 'wave_id', 'section', 'market_id', 'shared_by_user_id', 'shared_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['shared_at' => 'datetime'];
    }
}
