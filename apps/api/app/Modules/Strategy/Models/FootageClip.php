<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PL-6.3: one upload attempt of one slot and, when it completed, the file. The object key holds ulids only (never a file name and
 * never `creators/{ulid}/`, so no erasure path can reach it: footage is KEPT). `container` comes from the bytes (the sniff), never
 * from the name or the declared type. `original_filename` is the creator's own words and is scrubbed on erasure.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $slot_id
 * @property string $status
 * @property string $object_key
 * @property string|null $s3_upload_id
 * @property int $part_size
 * @property int $declared_bytes
 * @property int|null $actual_bytes
 * @property string|null $container
 * @property string|null $declared_mime
 * @property string|null $original_filename
 * @property int|null $file_last_modified
 * @property int|null $uploaded_by_user_id
 * @property Carbon $started_at
 * @property Carbon $last_activity_at
 * @property Carbon|null $completed_at
 * @property Carbon $expires_at
 * @property Carbon|null $purge_after
 * @property Carbon|null $object_deleted_at
 * @property string|null $refilm_note
 * @property Carbon|null $refilm_asked_at
 */
final class FootageClip extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string UPLOADING = 'uploading';

    public const string COMPLETING = 'completing';

    public const string UPLOADED = 'uploaded';

    public const string SUPERSEDED = 'superseded';

    public const string ABORTED = 'aborted';

    public const array OPEN = [self::UPLOADING, self::COMPLETING];

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'slot_id', 'status', 'object_key', 's3_upload_id', 'part_size', 'declared_bytes', 'actual_bytes', 'container',
        'declared_mime', 'original_filename', 'file_last_modified', 'uploaded_by_user_id', 'started_at', 'last_activity_at', 'completed_at',
        'expires_at', 'purge_after', 'object_deleted_at', 'refilm_note', 'refilm_asked_at',
    ];

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** @return BelongsTo<FootageSlot, $this> */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(FootageSlot::class, 'slot_id');
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime', 'last_activity_at' => 'datetime', 'completed_at' => 'datetime', 'expires_at' => 'datetime',
            'purge_after' => 'datetime', 'object_deleted_at' => 'datetime', 'refilm_asked_at' => 'datetime',
        ];
    }
}
