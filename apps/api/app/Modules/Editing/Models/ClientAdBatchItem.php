<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-8 (plan §3.1): one ad as sent in one sending of a batch. `ad_version_id` is THE VERSION SENT: written once at insert, never updated
 * (no code path updates it; `ClientAdVersionPinTest`, in tests/Feature/Modules/Editing/Pl8/ClientAdSourceGuardsTest.php, reads the sources). Every client read goes through this row, so a newer internal
 * version of the ad (`editing_ads.current_version_id`) never reaches the brand until the agency sends again.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $batch_id
 * @property int $job_id
 * @property int $ad_id
 * @property int $ad_version_id
 * @property int $send_number
 * @property Carbon|null $superseded_at
 * @property string $client_label
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class ClientAdBatchItem extends Model
{
    use BelongsToAgency;
    use HasUlid;

    /** @var list<string> */
    protected $fillable = ['agency_id', 'batch_id', 'job_id', 'ad_id', 'ad_version_id', 'send_number', 'superseded_at', 'client_label'];

    protected function casts(): array
    {
        return ['send_number' => 'integer', 'superseded_at' => 'datetime'];
    }
}
