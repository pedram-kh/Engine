<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * PL-5.1: the frozen copy of a concept as it was sent (see `ConceptVersions`). Never edited.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property int $market_id
 * @property int $concept_id
 * @property int $number
 * @property array<string, mixed> $content
 * @property string $content_hash
 * @property string $made_reason
 * @property int|null $made_by_user_id
 * @property Carbon $made_at
 */
final class WaveConceptVersion extends Model
{
    use BelongsToAgency;
    use HasUlid;

    protected $guarded = [];

    /** @return BelongsTo<WaveConcept, $this> */
    public function concept(): BelongsTo
    {
        return $this->belongsTo(WaveConcept::class, 'concept_id');
    }

    /** @return HasMany<WaveConceptVersionImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(WaveConceptVersionImage::class, 'version_id')->orderBy('position')->orderBy('id');
    }

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('A concept copy is frozen: it can never be edited.');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => 'array', 'made_at' => 'datetime'];
    }
}
