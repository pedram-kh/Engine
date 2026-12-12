<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Editing\Services\EditingDrawing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.3 (plan §1.5): a comment pinned to one VERSION of an ad, at `at_ms` milliseconds into it, with plain text (1 to 2000 characters)
 * and an optional drawing stored as SHAPES relative to the video picture ({@see EditingDrawing}). A removed
 * comment keeps its row with no text and no drawing. `done_at` is the job editor's own tick (a checklist, not needed to resubmit).
 * `round_id` is the job's latest round when the comment was made (NULL in the first review).
 *
 * The author is an agency user or, from PL-8, a client person (`author_kind`); PL-7 writes `agency` only. A deleted author leaves the row
 * with no person ("a former team member", ruling R2). The text and the drawing are never in an audit row, a bell, a mail or a log.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $job_id
 * @property int $ad_id
 * @property int $ad_version_id
 * @property int|null $round_id
 * @property int|null $parent_id the comment this row replies to (PL-7.3 walk C1, one level); NULL for a time-pinned comment
 * @property string $author_kind
 * @property int|null $author_user_id
 * @property int|null $author_client_person_id
 * @property int $at_ms
 * @property string|null $body
 * @property array<string, mixed>|null $drawing
 * @property Carbon|null $done_at
 * @property int|null $done_by_user_id
 * @property string $request_id
 * @property Carbon|null $edited_at
 * @property Carbon|null $deleted_at
 * @property string $audience `internal` or `client` (PL-8, plan §3.3)
 * @property int|null $client_submission_id the brand's Submit that took this client comment (NULL: a client draft, or internal)
 * @property int|null $batch_item_id the sent item a client-audience comment is on (NULL for internal)
 * @property int|null $held_submission_id the client submission this internal comment waits for (R.6.2): the editor reads it only after "Send to editor"
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class EditingComment extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string BY_AGENCY = 'agency';

    public const string BY_CLIENT = 'client';

    /** PL-8 (plan §3.3): the conversation of the agency and the editor (every PL-7 comment). */
    public const string INTERNAL = 'internal';

    /** PL-8 (plan §3.3): the conversation with the brand, on one sent item. Who reads it: {@see EditingCommentScope}. */
    public const string CLIENT = 'client';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'job_id', 'ad_id', 'ad_version_id', 'round_id', 'parent_id', 'author_kind', 'author_user_id', 'author_client_person_id', 'at_ms', 'body',
        'drawing', 'done_at', 'done_by_user_id', 'request_id', 'edited_at', 'deleted_at', 'audience', 'client_submission_id', 'batch_item_id',
        'held_submission_id',
    ];

    protected function casts(): array
    {
        return ['at_ms' => 'integer', 'drawing' => 'array', 'done_at' => 'datetime', 'edited_at' => 'datetime', 'deleted_at' => 'datetime'];
    }
}
