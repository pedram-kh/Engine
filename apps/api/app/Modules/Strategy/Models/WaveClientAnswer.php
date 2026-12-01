<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * PL-5.1: one answer (approve, request changes, suggest another, undo) on a concept copy, a creator, a script version or a section.
 * Append-only: nothing updates a row (the database has no UPDATE path here and the model refuses it). Written only by
 * `ClientAnswerService`; read only through `ClientAnswers`. `by_kind` is `client` (a person of the brand) or `agency_on_behalf`
 * (an agency user, with a reason): never both (a CHECK on PostgreSQL, the service and a test everywhere).
 */
final class WaveClientAnswer extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const string BY_CLIENT = 'client';

    public const string BY_AGENCY = 'agency_on_behalf';

    public const UPDATED_AT = null;

    protected $guarded = [];

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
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

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('A client answer is append-only: it can never be edited.');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }
}
