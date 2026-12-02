<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * PL-6.1 ruling 9: the optional personal note of a "not selected" (plain text, 500 characters). Shown in the app only; never in mail,
 * push or the audit log; erased with the creator. A row exists only when a note was written.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property int $assignment_id
 * @property int $creator_id
 * @property string|null $note
 * @property string|null $batch_ulid
 * @property int $created_by_user_id
 */
final class AssignmentNotSelectedNotice extends Model
{
    public $timestamps = false;

    protected $table = 'assignment_not_selected_notices';

    protected $guarded = [];
}
