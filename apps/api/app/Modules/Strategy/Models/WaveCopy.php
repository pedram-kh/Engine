<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The progress of the image copy of a wave that was started from an earlier one (PL-3.3, option A). One row per new wave.
 * `state`: queued, running, done (every image copied), partial (some images could not be copied; Retry re-queues only those).
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property string $state
 * @property int $images_total
 * @property int $images_done
 * @property int $images_failed
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
final class WaveCopy extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string QUEUED = 'queued';

    public const string RUNNING = 'running';

    public const string DONE = 'done';

    public const string PARTIAL = 'partial';

    protected $table = 'wave_copies';

    /** @var list<string> */
    protected $fillable = ['agency_id', 'wave_id', 'state', 'images_total', 'images_done', 'images_failed', 'started_at', 'finished_at'];

    /** @return HasMany<WaveCopyImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(WaveCopyImage::class, 'copy_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
