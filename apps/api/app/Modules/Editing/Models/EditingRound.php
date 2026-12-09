<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.3 (plan §1.5): one revision round of one editing job. Round 0 (the first review) is not a row. A round OPENS when changes are
 * asked on any ad of the job (`changes_requested`), or when a script change gives a job past editing an ad the editor must make or redo
 * (`script_changed`, tech-debt 150). The editor fixes and RESUBMITS the job; the round is then `resubmitted` and the job is back in review.
 * One round per job at a time (a partial unique index); `editing_jobs.round` is the number of the job's latest round.
 *
 * The opener is an agency user or, from PL-8, a client person (`opened_by_kind`); PL-7 writes `agency` only.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $job_id
 * @property int $number
 * @property string $state
 * @property string $reason
 * @property string $opened_by_kind
 * @property int|null $opened_by_user_id
 * @property int|null $opened_by_client_person_id
 * @property Carbon $opened_at
 * @property int|null $resubmitted_by_user_id
 * @property Carbon|null $resubmitted_at
 * @property int|null $client_submission_id the brand's Submit a `client_feedback` round carries (PL-8)
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class EditingRound extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string OPEN = 'open';

    public const string RESUBMITTED = 'resubmitted';

    public const string REASON_CHANGES = 'changes_requested';

    public const string REASON_SCRIPT = 'script_changed';

    /** PL-8 (plan §3.5): opened by the agency's "Send to editor" for the brand's feedback; names the submission. */
    public const string REASON_CLIENT = 'client_feedback';

    public const string BY_AGENCY = 'agency';

    public const string BY_CLIENT = 'client';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'job_id', 'number', 'state', 'reason', 'opened_by_kind', 'opened_by_user_id', 'opened_by_client_person_id', 'opened_at',
        'resubmitted_by_user_id', 'resubmitted_at', 'client_submission_id',
    ];

    protected function casts(): array
    {
        return ['number' => 'integer', 'opened_at' => 'datetime', 'resubmitted_at' => 'datetime'];
    }
}
