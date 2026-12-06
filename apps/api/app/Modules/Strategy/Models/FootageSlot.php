<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PL-6.3: one place for one clip: a hook, a script line or a B-roll shot of the brief version the creator was sent. `ref` is the
 * stable id of the block (the live hook, line or B-roll ulid; for a B-roll frozen before refs existed: `{line ref}#{position code}`).
 * `said_text` is the creator's own optional words ("what I actually said") and is scrubbed when she is erased; `refilm_note` is the
 * agency's and is kept. A retired slot (its block left the brief on an update) keeps its clip and is hidden from both screens.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $submission_id
 * @property int $script_id
 * @property string $kind
 * @property string $ref
 * @property string $lane
 * @property string|null $code
 * @property int $position
 * @property string $spec_hash
 * @property string $state
 * @property int|null $current_clip_id
 * @property string|null $said_text
 * @property string|null $refilm_note
 * @property int|null $refilm_by_user_id
 * @property Carbon|null $refilm_at
 * @property int|null $approved_by_user_id
 * @property Carbon|null $approved_at
 * @property bool $changed_since_upload
 * @property Carbon|null $retired_at
 */
final class FootageSlot extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string HOOK = 'hook';

    public const string LINE = 'line';

    public const string BROLL = 'broll';

    /** PL-6X.1 A1: a hook or a line block holds one `video` row and one `voice` row; B-roll holds only `video`. */
    public const string VIDEO = 'video';

    public const string VOICE = 'voice';

    public const string EMPTY = 'empty';

    public const string UPLOADED = 'uploaded';

    public const string APPROVED = 'approved';

    public const string REFILM_ASKED = 'refilm_asked';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'submission_id', 'script_id', 'kind', 'ref', 'lane', 'code', 'position', 'spec_hash', 'state', 'current_clip_id', 'said_text',
        'refilm_note', 'refilm_by_user_id', 'refilm_at', 'approved_by_user_id', 'approved_at', 'changed_since_upload', 'retired_at',
    ];

    /** Hooks and lines must have a clip before Submit footage; B-roll may be left empty (with a warning). */
    public function isRequired(): bool
    {
        return $this->kind !== self::BROLL;
    }

    /** The block this row belongs to (the same for its video and its voice row). */
    public function blockKey(): string
    {
        return $this->script_id.'|'.$this->kind.'|'.$this->ref;
    }

    /** @return BelongsTo<FootageSubmission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(FootageSubmission::class, 'submission_id');
    }

    /** @return BelongsTo<FootageClip, $this> */
    public function currentClip(): BelongsTo
    {
        return $this->belongsTo(FootageClip::class, 'current_clip_id');
    }

    protected function casts(): array
    {
        return ['refilm_at' => 'datetime', 'approved_at' => 'datetime', 'retired_at' => 'datetime', 'changed_since_upload' => 'boolean'];
    }
}
