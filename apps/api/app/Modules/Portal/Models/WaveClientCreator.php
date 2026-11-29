<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The agency puts one creator forward to the brand's people (PL-4.2). `ulid` is the creator's key IN THE PORTAL, never an agency id.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property int $market_id
 * @property int $wave_creator_id
 * @property int $creator_id
 * @property Carbon $put_forward_at
 */
final class WaveClientCreator extends Model
{
    use BelongsToAgency;
    use HasUlid;

    protected $table = 'wave_client_creators';

    /** @var list<string> */
    protected $fillable = ['agency_id', 'brand_id', 'wave_id', 'market_id', 'wave_creator_id', 'creator_id', 'put_forward_by_user_id', 'put_forward_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['put_forward_at' => 'datetime'];
    }
}
