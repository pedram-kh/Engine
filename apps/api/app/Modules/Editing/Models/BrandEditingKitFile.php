<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.1 (moved from PL-7.2 by the Stage 1 prompt): one file of a brand's editing kit (plan §1.2, P7). Any type up to 500 MB, sent in
 * parts like a client file; the row is the upload while `uploading`/`completing` and the file once `ready`. We never open these files:
 * served only as a download. The object key holds ulids only. A removed file is soft-deleted (`deleted_at`) and its object deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property string $kind
 * @property string $status
 * @property string $original_filename
 * @property string|null $declared_mime
 * @property string $object_key
 * @property string|null $s3_upload_id
 * @property int $part_size
 * @property int $declared_bytes
 * @property int|null $size_bytes
 * @property int|null $uploaded_by_user_id
 * @property Carbon $started_at
 * @property Carbon $last_activity_at
 * @property Carbon $expires_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $object_deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class BrandEditingKitFile extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string UPLOADING = 'uploading';

    public const string COMPLETING = 'completing';

    public const string READY = 'ready';

    public const string ABORTED = 'aborted';

    public const array KINDS = ['music', 'logo', 'font', 'end_card', 'other'];

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'brand_id', 'kind', 'status', 'original_filename', 'declared_mime', 'object_key', 's3_upload_id', 'part_size',
        'declared_bytes', 'size_bytes', 'uploaded_by_user_id', 'started_at', 'last_activity_at', 'expires_at', 'completed_at', 'deleted_at',
        'object_deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime', 'last_activity_at' => 'datetime', 'expires_at' => 'datetime', 'completed_at' => 'datetime',
            'deleted_at' => 'datetime', 'object_deleted_at' => 'datetime', 'declared_bytes' => 'integer', 'size_bytes' => 'integer', 'part_size' => 'integer',
        ];
    }
}
