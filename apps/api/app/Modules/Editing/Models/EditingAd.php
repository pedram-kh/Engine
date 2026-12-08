<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Editing\Services\EditingAds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.2: one finished ad of an editing job: one per hook of the job's script version (plan §1.2). Made lazily on the first read of the
 * job's ads ({@see EditingAds::sync()}), exactly once (the job lock and the unique `(job_id, hook_key)`).
 * `hook_key` is the hook's ref inside the frozen version. A hook gone from the job's version RETIRES its ad (versions kept, hidden); a hook
 * that comes back un-retires it. A hook whose words changed keeps its ad and is marked `changed_since_upload` when a version exists.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $job_id
 * @property string $hook_key
 * @property int $position
 * @property string|null $code
 * @property string $spec_hash
 * @property bool $changed_since_upload
 * @property string $state
 * @property int|null $current_version_id
 * @property Carbon|null $retired_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class EditingAd extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string EMPTY = 'empty';

    public const string UPLOADED = 'uploaded';

    public const string IN_REVIEW = 'in_review';

    public const string CHANGES_REQUESTED = 'changes_requested';

    public const string APPROVED = 'approved';

    public const string RETIRED = 'retired';

    /** @var list<string> the states an ad can be in while it is part of the job (not retired) */
    public const array LIVE = [self::EMPTY, self::UPLOADED, self::IN_REVIEW, self::CHANGES_REQUESTED, self::APPROVED];

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'job_id', 'hook_key', 'position', 'code', 'spec_hash', 'changed_since_upload', 'state', 'current_version_id', 'retired_at',
    ];

    protected function casts(): array
    {
        return ['position' => 'integer', 'changed_since_upload' => 'boolean', 'retired_at' => 'datetime'];
    }
}
