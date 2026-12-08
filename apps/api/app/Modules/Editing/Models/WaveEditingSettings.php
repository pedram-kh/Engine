<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.1: the editing spec of one wave (plan §1.1, P6): formats from a fixed list, a length range in seconds, three short texts, and the
 * number of days before go-live that edits are due. Saved with a revision (a save that read an older spec is refused).
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property list<string> $aspect_ratios
 * @property int|null $min_seconds
 * @property int|null $max_seconds
 * @property string|null $subtitles
 * @property string|null $placement
 * @property string|null $end_card
 * @property int $edits_due_days_before_go_live
 * @property int|null $updated_by_user_id
 * @property int $revision
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class WaveEditingSettings extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const array ASPECT_RATIOS = ['9:16', '4:5', '1:1', '16:9'];

    public const int DEFAULT_DUE_DAYS = 10;

    protected $table = 'wave_editing_settings';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'wave_id', 'aspect_ratios', 'min_seconds', 'max_seconds', 'subtitles', 'placement', 'end_card',
        'edits_due_days_before_go_live', 'updated_by_user_id', 'revision',
    ];

    protected function casts(): array
    {
        return ['aspect_ratios' => 'array', 'min_seconds' => 'integer', 'max_seconds' => 'integer', 'edits_due_days_before_go_live' => 'integer', 'revision' => 'integer'];
    }
}
