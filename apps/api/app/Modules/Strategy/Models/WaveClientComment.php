<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PL-5.1: a comment between the brand's people and the agency, anchored to one thing and to the copy or version it was written on.
 * NOT an internal note (`wave_strategy_notes`): a separate table and a separate class, so a note can never reach a client payload.
 * Read and written only by `ClientComments`.
 */
final class WaveClientComment extends Model
{
    use BelongsToAgency;
    use HasUlid;

    protected $guarded = [];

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
