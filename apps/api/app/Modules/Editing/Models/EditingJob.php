<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.1: one editing job: one creator's one script of a wave (plan §1.1, P2). Born when the creator's whole footage is approved
 * (plan §1.3), never deleted. Staging walk, part 4 (2026-12-21): born HELD, for no editor to see, until the agency releases it to the pool or
 * assigns an editor: held = `held_at` set and `released_at` NULL (a job from before that has neither). `editor_user_id` NULL and not held = in
 * the pool. `script_version_id` is the frozen version the brief carries now.
 * `notes` is the strategist's free text: never in an audit row, a mail, a bell text or a log. `revision` grows with every change of the
 * job (assign, claim, release, due date, notes), so a write that read an older job is refused (`editing.stale`).
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property int $brief_id
 * @property int $script_id
 * @property int $script_version_id
 * @property int $creator_id
 * @property int|null $editor_user_id
 * @property int|null $assigned_by_user_id
 * @property string|null $assignment_source
 * @property Carbon|null $assigned_at
 * @property Carbon|null $started_at
 * @property string $state
 * @property Carbon|null $due_on
 * @property string|null $notes
 * @property int|null $notes_updated_by_user_id
 * @property Carbon|null $notes_updated_at
 * @property int $round
 * @property Carbon|null $script_changed_at
 * @property Carbon|null $script_removed_at
 * @property Carbon|null $held_at
 * @property Carbon|null $released_at
 * @property int|null $released_by_user_id
 * @property int $revision
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class EditingJob extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string READY = 'ready';

    public const string ON_HOLD = 'on_hold';

    public const string EDITING = 'editing';

    public const string IN_REVIEW = 'in_review';

    public const string CHANGES_REQUESTED = 'changes_requested';

    public const string APPROVED = 'approved';

    public const string SOURCE_ASSIGNED = 'assigned';

    public const string SOURCE_CLAIMED = 'claimed';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'wave_id', 'brief_id', 'script_id', 'script_version_id', 'creator_id', 'editor_user_id', 'assigned_by_user_id',
        'assignment_source', 'assigned_at', 'started_at', 'state', 'due_on', 'notes', 'notes_updated_by_user_id', 'notes_updated_at', 'round',
        'script_changed_at', 'script_removed_at', 'held_at', 'released_at', 'released_by_user_id', 'revision',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime', 'started_at' => 'datetime', 'due_on' => 'date', 'notes_updated_at' => 'datetime',
            'script_changed_at' => 'datetime', 'script_removed_at' => 'datetime', 'held_at' => 'datetime', 'released_at' => 'datetime', 'round' => 'integer', 'revision' => 'integer',
        ];
    }
}
