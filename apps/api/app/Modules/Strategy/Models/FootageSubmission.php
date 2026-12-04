<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * PL-6.3: one footage submission per sent brief: where the creator is with her clips (`not_started`, `in_progress`, `submitted`,
 * `refilm_asked`, `approved`). Footage is KEPT when the creator is erased (Pedram, 2026-12-04): the row holds ids, a state and dates only.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property int $brief_id
 * @property int $assignment_id
 * @property int $creator_id
 * @property string $state
 * @property Carbon|null $first_upload_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $resubmitted_at
 * @property Carbon|null $approved_at
 * @property bool $broll_warning_acknowledged
 * @property int $refilm_round
 */
final class FootageSubmission extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string NOT_STARTED = 'not_started';

    public const string IN_PROGRESS = 'in_progress';

    public const string SUBMITTED = 'submitted';

    public const string REFILM_ASKED = 'refilm_asked';

    public const string APPROVED = 'approved';

    /** The states after the creator pressed Submit footage: she may change only what the agency asked her to re-film. */
    public const array SUBMITTED_STATES = [self::SUBMITTED, self::REFILM_ASKED, self::APPROVED];

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'wave_id', 'brief_id', 'assignment_id', 'creator_id', 'state', 'first_upload_at', 'submitted_at', 'resubmitted_at',
        'approved_at', 'broll_warning_acknowledged', 'refilm_round',
    ];

    public function isSubmitted(): bool
    {
        return in_array($this->state, self::SUBMITTED_STATES, true);
    }

    /** @return BelongsTo<HandoffBrief, $this> */
    public function brief(): BelongsTo
    {
        return $this->belongsTo(HandoffBrief::class, 'brief_id');
    }

    /** @return HasMany<FootageSlot, $this> */
    public function slots(): HasMany
    {
        return $this->hasMany(FootageSlot::class, 'submission_id');
    }

    protected function casts(): array
    {
        return [
            'first_upload_at' => 'datetime', 'submitted_at' => 'datetime', 'resubmitted_at' => 'datetime', 'approved_at' => 'datetime',
            'broll_warning_acknowledged' => 'boolean',
        ];
    }
}
