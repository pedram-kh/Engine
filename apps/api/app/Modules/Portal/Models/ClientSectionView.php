<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The seen record (PL-4.2, ruling 12): one row per client person and section of a wave and market. No IP, no browser, no content.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property int|null $market_id
 * @property int $client_person_id
 * @property string $section
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property int $views
 */
final class ClientSectionView extends Model
{
    use BelongsToAgency;

    public $timestamps = false;

    protected $table = 'client_section_views';

    /** @var list<string> */
    protected $fillable = ['agency_id', 'brand_id', 'wave_id', 'market_id', 'client_person_id', 'section', 'first_seen_at', 'last_seen_at', 'views'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }
}
