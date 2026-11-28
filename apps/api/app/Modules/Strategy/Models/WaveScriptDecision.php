<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Database\Factories\WaveScriptDecisionFactory;
use App\Modules\Strategy\Enums\ScriptStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One recorded decision of a client on ONE VERSION of a script (PL-3.3). Append-only. `status` is `approved` or
 * `changes_requested` (a {@see ScriptStatus} value). `client_name` is a third party typed by an agency user; `note` (approval) and
 * `comment` (changes requested) are free text that lives HERE and never in audit; both are scrubbed to NULL when the script's
 * creator is erased.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property int $script_id
 * @property int $version_id
 * @property string $status
 * @property string $client_name
 * @property string|null $note
 * @property string|null $comment
 * @property string $source
 * @property int|null $recorded_by_user_id
 * @property Carbon $recorded_at
 * @property-read User|null $recordedBy
 */
final class WaveScriptDecision extends Model
{
    use BelongsToAgency;

    /** @use HasFactory<WaveScriptDecisionFactory> */
    use HasFactory;

    use HasUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['agency_id', 'wave_id', 'script_id', 'version_id', 'status', 'client_name', 'note', 'comment', 'source', 'recorded_by_user_id', 'recorded_at'];

    /** @return BelongsTo<WaveScriptVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WaveScriptVersion::class, 'version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    protected static function newFactory(): WaveScriptDecisionFactory
    {
        return WaveScriptDecisionFactory::new();
    }
}
