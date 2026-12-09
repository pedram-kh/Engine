<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.3 (plan §1.5): one decision on one ad, APPEND-ONLY: `approved`, or `changes_requested` with an optional note. It names the
 * version the reviewer saw (`ad_version_id`). `round_id` is the job's latest round when the decision was made (NULL in the first
 * review); a decision that opened a round names that round. `note` is the reviewer's free text: never in an audit row, a bell, a mail
 * or a log.
 *
 * The decider is an agency user or, from PL-8, a client person (`decided_by_kind`); PL-7 writes `agency` only. A deleted decider leaves
 * the row with no person ("a former team member", ruling R2).
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $job_id
 * @property int $ad_id
 * @property int $ad_version_id
 * @property int|null $round_id
 * @property string $decision
 * @property string|null $note
 * @property string $decided_by_kind
 * @property int|null $decided_by_user_id
 * @property int|null $decided_by_client_person_id
 * @property int|null $client_submission_id the brand's Submit that wrote this client decision (PL-8; NULL for an agency decision)
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class EditingAdDecision extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string APPROVED = 'approved';

    public const string CHANGES_REQUESTED = 'changes_requested';

    public const string BY_AGENCY = 'agency';

    public const string BY_CLIENT = 'client';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'job_id', 'ad_id', 'ad_version_id', 'round_id', 'decision', 'note', 'decided_by_kind', 'decided_by_user_id', 'decided_by_client_person_id',
        'client_submission_id',
    ];
}
