<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.2: one version (V1, V2, ...) of one ad, and the upload that makes it (plan §1.2, P8; the footage clip pattern). The row is the
 * upload while `uploading`/`completing` and the version once `uploaded`; `number` is given at complete, so an aborted upload uses none.
 * Old versions are kept. The object key holds ulids only (`agencies/{a}/brands/{b}/waves/{w}/ads/{job}/{version}`), never a name.
 *
 * `original_filename` and `file_last_modified` come from the editor's machine; the naming puts the creator's name in them, so they are
 * scrubbed when that creator is erased (ruling R2). `reported_*` are read and sent by the editor's browser: information only, never
 * trusted for a decision. `thumb_*`: one frame the browser captured, a small JPEG checked by its bytes (ruling R3).
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $job_id
 * @property int $ad_id
 * @property int|null $number
 * @property string $status
 * @property string $object_key
 * @property string|null $s3_upload_id
 * @property int $part_size
 * @property int $declared_bytes
 * @property int|null $actual_bytes
 * @property string|null $container
 * @property string|null $declared_mime
 * @property string|null $original_filename
 * @property Carbon|null $file_last_modified
 * @property int|null $reported_width
 * @property int|null $reported_height
 * @property int|null $reported_duration_ms
 * @property string|null $spec_hash the ad's hook hash when the upload started
 * @property int|null $uploaded_by_user_id
 * @property Carbon $started_at
 * @property Carbon $last_activity_at
 * @property Carbon|null $completed_at
 * @property Carbon $expires_at
 * @property Carbon|null $purge_after
 * @property Carbon|null $object_deleted_at
 * @property string|null $thumb_status
 * @property string|null $thumb_object_key
 * @property string|null $thumb_s3_upload_id
 * @property int|null $thumb_declared_bytes
 * @property int|null $thumb_bytes
 * @property int|null $thumb_width
 * @property int|null $thumb_height
 * @property Carbon|null $thumb_completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class EditingAdVersion extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string UPLOADING = 'uploading';

    public const string COMPLETING = 'completing';

    public const string UPLOADED = 'uploaded';

    public const string ABORTED = 'aborted';

    /** @var list<string> */
    public const array OPEN = [self::UPLOADING, self::COMPLETING];

    public const string THUMB_UPLOADING = 'uploading';

    public const string THUMB_READY = 'ready';

    /** @var list<string> */
    protected $fillable = [
        'ulid', 'agency_id', 'job_id', 'ad_id', 'number', 'status', 'object_key', 's3_upload_id', 'part_size', 'declared_bytes', 'actual_bytes', 'container',
        'declared_mime', 'original_filename', 'file_last_modified', 'reported_width', 'reported_height', 'reported_duration_ms', 'spec_hash', 'uploaded_by_user_id',
        'started_at', 'last_activity_at', 'completed_at', 'expires_at', 'purge_after', 'object_deleted_at', 'thumb_status', 'thumb_object_key',
        'thumb_s3_upload_id', 'thumb_declared_bytes', 'thumb_bytes', 'thumb_width', 'thumb_height', 'thumb_completed_at',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'part_size' => 'integer', 'declared_bytes' => 'integer', 'actual_bytes' => 'integer', 'file_last_modified' => 'datetime',
            'reported_width' => 'integer', 'reported_height' => 'integer', 'reported_duration_ms' => 'integer', 'started_at' => 'datetime',
            'last_activity_at' => 'datetime', 'completed_at' => 'datetime', 'expires_at' => 'datetime', 'purge_after' => 'datetime',
            'object_deleted_at' => 'datetime', 'thumb_declared_bytes' => 'integer', 'thumb_bytes' => 'integer', 'thumb_width' => 'integer',
            'thumb_height' => 'integer', 'thumb_completed_at' => 'datetime',
        ];
    }
}
