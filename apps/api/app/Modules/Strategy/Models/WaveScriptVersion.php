<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Strategy\Database\Factories\WaveScriptVersionFactory;
use App\Modules\Strategy\Services\ScriptVersionContent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One frozen snapshot of a script, made when it is SENT for client review (PL-3.3). Numbered 1, 2, ... per script. NEVER edited
 * after it is created: saving the model again throws (a source test also pins that no code updates the table). `content` is the
 * snapshot (see {@see ScriptVersionContent}); images are rows of `wave_script_version_images`
 * pointing at the SAME stored objects as the live image rows.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $wave_id
 * @property int $market_id
 * @property int $script_id
 * @property int $number
 * @property int $script_revision
 * @property int $creator_id
 * @property array<string, mixed> $content
 * @property int|null $sent_by_user_id
 * @property Carbon $sent_at
 */
final class WaveScriptVersion extends Model
{
    use BelongsToAgency;

    /** @use HasFactory<WaveScriptVersionFactory> */
    use HasFactory;

    use HasUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['agency_id', 'wave_id', 'market_id', 'script_id', 'number', 'script_revision', 'creator_id', 'content', 'sent_by_user_id', 'sent_at'];

    /** @return BelongsTo<WaveScript, $this> */
    public function script(): BelongsTo
    {
        return $this->belongsTo(WaveScript::class, 'script_id');
    }

    /** @return HasMany<WaveScriptDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(WaveScriptDecision::class, 'version_id')->orderBy('id');
    }

    /** @return HasMany<WaveScriptVersionImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(WaveScriptVersionImage::class, 'version_id')->orderBy('position')->orderBy('id');
    }

    protected static function booted(): void
    {
        // A version can never be edited by anyone (ruling 6). Creating and deleting (with the script) are the only writes.
        self::updating(static function (): never {
            throw new LogicException('A script version is frozen: it can never be edited.');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => 'array', 'sent_at' => 'datetime'];
    }

    protected static function newFactory(): WaveScriptVersionFactory
    {
        return WaveScriptVersionFactory::new();
    }
}
