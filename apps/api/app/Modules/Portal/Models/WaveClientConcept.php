<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The agency puts one concept forward to the brand's people (PL-4.2, ruling 5: a tick per concept).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property int $market_id
 * @property int $concept_id
 * @property Carbon $put_forward_at
 */
final class WaveClientConcept extends Model
{
    use BelongsToAgency;

    protected $table = 'wave_client_concepts';

    /** @var list<string> */
    protected $fillable = ['agency_id', 'brand_id', 'wave_id', 'market_id', 'concept_id', 'put_forward_by_user_id', 'put_forward_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['put_forward_at' => 'datetime'];
    }
}
