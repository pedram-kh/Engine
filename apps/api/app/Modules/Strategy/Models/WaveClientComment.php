<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property int|null $market_id
 * @property string $anchor_kind
 * @property string|null $section_key
 * @property int|null $concept_id
 * @property int|null $wave_creator_id
 * @property int|null $script_id
 * @property int|null $concept_version_id
 * @property int|null $script_version_id
 * @property string|null $block_kind
 * @property string|null $block_ref
 * @property string|null $picture_kind
 * @property string|null $picture_ref
 * @property int|null $parent_id
 * @property string $author_kind
 * @property int|null $client_person_id
 * @property int|null $author_user_id
 * @property bool $is_reason
 * @property string|null $body
 * @property Carbon|null $edited_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $text_removed_at
 * @property int|null $text_removed_by_user_id
 * @property Carbon|null $resolved_at
 * @property string|null $resolved_by_kind
 * @property int|null $resolved_by_person_id
 * @property int|null $resolved_by_user_id
 * @property string|null $request_id
 * @property Carbon|null $created_at
 * @property-read User|null $author
 *
 * PL-5.1: a comment between the brand's people and the agency, anchored to one thing and to the copy or version it was written on.
 * NOT an internal note (`wave_strategy_notes`): a separate table and a separate class, so a note can never reach a client payload.
 * Read and written only by `ClientComments`.
 */
final class WaveClientComment extends Model
{
    use BelongsToAgency;
    use HasUlid;

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /**
     * Fill and save in one call (the writers are the two services; the table is written nowhere else).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function put(array $attributes): void
    {
        $this->forceFill($attributes)->save();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_reason' => 'boolean', 'edited_at' => 'datetime', 'deleted_at' => 'datetime', 'text_removed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }
}
