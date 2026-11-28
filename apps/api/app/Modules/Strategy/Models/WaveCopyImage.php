<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * One concept image still to be copied to the new wave, with the identity it will have (a reserved ulid and keys, so a retry after
 * a crash is idempotent). `state`: todo, done, failed (`error_code`: source_missing, copy_failed).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $copy_id
 * @property int $wave_id
 * @property int $market_id
 * @property int $concept_id
 * @property string $target_ulid
 * @property string $target_storage_key
 * @property string|null $target_thumb_key
 * @property string $source_storage_key
 * @property string|null $source_thumb_key
 * @property string $original_filename
 * @property string|null $mime_type
 * @property int|null $size_bytes
 * @property int $position
 * @property string $state
 * @property string|null $error_code
 * @property int $attempts
 */
final class WaveCopyImage extends Model
{
    use BelongsToAgency;

    public const string TODO = 'todo';

    public const string DONE = 'done';

    public const string FAILED = 'failed';

    protected $table = 'wave_copy_images';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'copy_id', 'wave_id', 'market_id', 'concept_id', 'target_ulid', 'target_storage_key', 'target_thumb_key',
        'source_storage_key', 'source_thumb_key', 'original_filename', 'mime_type', 'size_bytes', 'position', 'state', 'error_code', 'attempts',
    ];
}
