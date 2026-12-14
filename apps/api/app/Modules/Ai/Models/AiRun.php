<?php

declare(strict_types=1);

namespace App\Modules\Ai\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveConcept;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One run: somebody pressed "AI draft" (PL-9.1). The log of ruling Q8: which fields were sent and their sizes, the model, the cost, the
 * time, the result and who asked. NEVER the text that was sent.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property int|null $market_id
 * @property int|null $wave_creator_id
 * @property int|null $script_id
 * @property int|null $concept_id
 * @property string|null $language
 * @property string|null $place the place in ids, see Place::key()
 * @property AiKind $kind
 * @property AiRunState $state
 * @property string|null $failure_code
 * @property int|null $asked_by_user_id
 * @property Carbon $asked_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property string $provider
 * @property string|null $model
 * @property int $instructions_version
 * @property array<string, int>|null $sent_fields
 * @property int|null $brand_file_id
 * @property string|null $basis_hash
 * @property int $attempts
 * @property int $input_tokens
 * @property int $output_tokens
 * @property string|null $usage_month
 * @property int $set_aside_micros
 * @property int $cost_micros
 * @property-read User|null $askedBy
 * @property-read WaveConcept|null $concept
 */
final class AiRun extends Model
{
    use BelongsToAgency;
    use HasUlid;

    protected $table = 'ai_runs';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'brand_id', 'wave_id', 'market_id', 'wave_creator_id', 'script_id', 'concept_id', 'language', 'kind', 'state', 'failure_code', 'asked_by_user_id', 'asked_at', 'started_at',
        'finished_at', 'provider', 'model', 'instructions_version', 'sent_fields', 'brand_file_id', 'basis_hash', 'place', 'attempts', 'input_tokens',
        'output_tokens', 'usage_month', 'set_aside_micros', 'cost_micros',
    ];

    /** @return BelongsTo<User, $this> */
    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by_user_id');
    }

    /** @return BelongsTo<WaveConcept, $this> what a script was written from */
    public function concept(): BelongsTo
    {
        return $this->belongsTo(WaveConcept::class, 'concept_id');
    }

    /** @return list<int> the USPs a person accepted out of this run */
    public function acceptedUsps(): array
    {
        return array_values($this->drafts()->whereNotNull('became_usp_id')->get()->map(static fn (AiDraft $d): int => (int) $d->became_usp_id)->all());
    }

    /** @return HasMany<AiDraft, $this> */
    public function drafts(): HasMany
    {
        return $this->hasMany(AiDraft::class, 'run_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => AiKind::class, 'state' => AiRunState::class, 'asked_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime',
            'sent_fields' => 'array', 'instructions_version' => 'integer', 'attempts' => 'integer', 'input_tokens' => 'integer',
            'output_tokens' => 'integer', 'set_aside_micros' => 'integer', 'cost_micros' => 'integer',
        ];
    }
}
