<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-6X.1: one "extra file" of a creator for one script (a photo, a voice note or a video: the things that help the editor and do not
 * belong in a hook, a line or a B-roll shot). Same shape and same storage seam as a footage clip, but not tied to a slot. `container`
 * and `kind` come from the BYTES. `original_filename` and `note` are the creator's own words and are scrubbed on erasure; the object
 * is KEPT (its key holds ulids only, never `creators/{ulid}/`).
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $submission_id
 * @property int $script_id
 * @property string $status uploading, completing, ready or aborted
 * @property string|null $kind photo, audio or video
 * @property string|null $container
 * @property string|null $declared_mime
 * @property string|null $original_filename
 * @property string|null $note
 * @property string $object_key
 * @property string|null $s3_upload_id
 * @property int $part_size
 * @property int $declared_bytes
 * @property int|null $actual_bytes
 * @property int|null $uploaded_by_user_id
 * @property Carbon $started_at
 * @property Carbon $last_activity_at
 * @property Carbon|null $completed_at
 * @property Carbon $expires_at
 * @property Carbon|null $removed_at
 * @property Carbon|null $object_deleted_at
 */
final class FootageExtra extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string UPLOADING = 'uploading';

    public const string COMPLETING = 'completing';

    public const string READY = 'ready';

    public const string ABORTED = 'aborted';

    /** What counts toward the 30 per script. */
    public const array LIVE = [self::UPLOADING, self::COMPLETING, self::READY];

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'submission_id', 'script_id', 'status', 'kind', 'container', 'declared_mime', 'original_filename', 'note', 'object_key',
        's3_upload_id', 'part_size', 'declared_bytes', 'actual_bytes', 'uploaded_by_user_id', 'started_at', 'last_activity_at', 'completed_at',
        'expires_at', 'removed_at', 'object_deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime', 'last_activity_at' => 'datetime', 'completed_at' => 'datetime', 'expires_at' => 'datetime',
            'removed_at' => 'datetime', 'object_deleted_at' => 'datetime',
        ];
    }
}
