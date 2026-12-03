<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * PL-6.2: one brief per wave creator. There is no status column: the state is derived (HandoffBriefState) from these columns, the
 * assignment, the client's answers and the clock, so there is no second truth to drift. `decline_reason` is the creator's own
 * words (personal free text): erased with the creator, never put in an audit row, a push or a mail.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property int $wave_creator_id
 * @property int $assignment_id
 * @property int $creator_id
 * @property int $current_version
 * @property Carbon $sent_at
 * @property int|null $sent_by_user_id
 * @property Carbon|null $viewed_at
 * @property int|null $viewed_version
 * @property Carbon|null $acknowledged_at
 * @property Carbon|null $declined_at
 * @property string|null $decline_reason
 * @property Carbon $ack_due_on
 * @property Carbon $film_due_on
 * @property Carbon $upload_due_on
 * @property Carbon|null $dates_changed_at
 */
final class HandoffBrief extends Model
{
    use BelongsToAgency;
    use HasUlid;

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'wave_id', 'wave_creator_id', 'assignment_id', 'creator_id', 'current_version', 'sent_at', 'sent_by_user_id',
        'viewed_at', 'viewed_version', 'acknowledged_at', 'declined_at', 'decline_reason', 'ack_due_on', 'film_due_on', 'upload_due_on',
        'dates_changed_at',
    ];

    /** @return BelongsTo<Wave, $this> */
    public function wave(): BelongsTo
    {
        return $this->belongsTo(Wave::class);
    }

    /** @return BelongsTo<WaveCreator, $this> */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(WaveCreator::class, 'wave_creator_id');
    }

    /** @return BelongsTo<CampaignAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CampaignAssignment::class, 'assignment_id');
    }

    /** @return BelongsTo<Creator, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Creator::class);
    }

    /** @return HasMany<HandoffBriefVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(HandoffBriefVersion::class, 'brief_id')->orderBy('number');
    }

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime', 'viewed_at' => 'datetime', 'acknowledged_at' => 'datetime', 'declined_at' => 'datetime',
            'dates_changed_at' => 'datetime', 'ack_due_on' => 'date:Y-m-d', 'film_due_on' => 'date:Y-m-d', 'upload_due_on' => 'date:Y-m-d',
        ];
    }
}
