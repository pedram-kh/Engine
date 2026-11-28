<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * A reference image of a frozen version (PL-3.3). `storage_key` and `thumb_key` are the SAME objects as the live image row's
 * (never unique here): an object is deleted only when no live row and no version row points at it. Never exposed.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property int $script_id
 * @property int $version_id
 * @property string $owner_kind
 * @property string $owner_ref
 * @property int $position
 * @property string $storage_key
 * @property string|null $thumb_key
 * @property string $original_filename
 * @property string|null $mime_type
 * @property int|null $size_bytes
 */
final class WaveScriptVersionImage extends Model
{
    use BelongsToAgency;
    use HasUlid;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'agency_id', 'wave_id', 'script_id', 'version_id', 'owner_kind', 'owner_ref', 'position', 'storage_key', 'thumb_key',
        'original_filename', 'mime_type', 'size_bytes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer', 'size_bytes' => 'integer'];
    }
}
