<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-6.1 R-B: one row per assignment a wave application created silently. Hidden from the creator while `revealed_at` is
 * null. No tenancy trait: it is read by creators (cross-tenant by nature) and written only by the services below.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $assignment_id
 * @property int $creator_id
 * @property bool $hidden
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $revealed_at
 * @property string|null $reveal_reason
 */
final class AssignmentCandidateMarker extends Model
{
    public const string REASON_BRIEF_SENT = 'brief_sent';

    public const string REASON_NOT_SELECTED = 'not_selected';

    public $timestamps = false;

    protected $table = 'assignment_candidate_markers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['hidden' => 'boolean', 'revealed_at' => 'datetime', 'confirmed_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
