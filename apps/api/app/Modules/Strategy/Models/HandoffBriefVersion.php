<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * PL-6.2: what one send (or one "Send update") contained. Immutable once written (like WaveScriptVersion): the notes are a snapshot,
 * the scripts are ids of frozen script versions.
 *
 * @property int $id
 * @property int $brief_id
 * @property int $number
 * @property string $kind
 * @property string|null $creator_notes
 * @property Carbon $sent_at
 * @property int|null $sent_by_user_id
 */
final class HandoffBriefVersion extends Model
{
    public const string KIND_SEND = 'send';

    public const string KIND_UPDATE = 'update';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['brief_id', 'number', 'kind', 'creator_notes', 'sent_at', 'sent_by_user_id'];

    /** @return BelongsTo<HandoffBrief, $this> */
    public function brief(): BelongsTo
    {
        return $this->belongsTo(HandoffBrief::class, 'brief_id');
    }

    /** @return HasMany<HandoffBriefVersionScript, $this> */
    public function scripts(): HasMany
    {
        return $this->hasMany(HandoffBriefVersionScript::class, 'version_id')->orderBy('position');
    }

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
