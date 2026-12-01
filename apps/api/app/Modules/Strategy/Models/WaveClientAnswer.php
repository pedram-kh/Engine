<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property int|null $market_id
 * @property string $subject_kind
 * @property int|null $concept_id
 * @property int|null $wave_creator_id
 * @property int|null $script_id
 * @property string|null $section_key
 * @property int|null $concept_version_id
 * @property int|null $script_version_id
 * @property string|null $content_hash
 * @property string $status
 * @property string $by_kind
 * @property int|null $client_person_id
 * @property int|null $recorded_by_user_id
 * @property string|null $behalf_reason
 * @property string|null $behalf_client_name
 * @property int|null $reason_comment_id
 * @property string|null $request_id
 * @property Carbon $answered_at
 * @property-read User|null $recordedBy
 *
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

    /** @return BelongsTo<User, $this> */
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
