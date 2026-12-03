<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PL-6.2 Q5: the wave's hand-off dates and its one "Notes for creators" block. Created lazily by the first save under the flag, so
 * a wave without the flag never has a row (and never reads one). An empty `ack_by_on` means "the agency rule, applied on send day".
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property Carbon|null $ack_by_on
 * @property Carbon|null $film_by_on
 * @property Carbon|null $upload_by_on
 * @property string|null $creator_notes
 * @property int|null $updated_by_user_id
 */
final class WaveHandoffSetting extends Model
{
    use BelongsToAgency;
    use HasUlid;

    /** @var list<string> */
    protected $fillable = ['agency_id', 'wave_id', 'ack_by_on', 'film_by_on', 'upload_by_on', 'creator_notes', 'updated_by_user_id'];

    /** @return BelongsTo<Wave, $this> */
    public function wave(): BelongsTo
    {
        return $this->belongsTo(Wave::class);
    }

    protected function casts(): array
    {
        return ['ack_by_on' => 'date:Y-m-d', 'film_by_on' => 'date:Y-m-d', 'upload_by_on' => 'date:Y-m-d'];
    }
}
