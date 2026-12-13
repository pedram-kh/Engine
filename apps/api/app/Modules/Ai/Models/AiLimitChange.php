<?php

declare(strict_types=1);

namespace App\Modules\Ai\Models;

use App\Core\Concerns\HasUlid;
use App\Modules\Ai\Enums\AiLimitScope;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change of a spending limit (PL-9.1). Rows are only ever added. Platform data, not agency-scoped (see {@see AiLimit}).
 *
 * @property int $id
 * @property string $ulid
 * @property AiLimitScope $scope
 * @property int|null $agency_id
 * @property int|null $old_micros
 * @property int|null $new_micros
 * @property string $reason
 * @property int|null $changed_by_user_id
 * @property Carbon $created_at
 * @property-read User|null $changedBy
 */
final class AiLimitChange extends Model
{
    use HasUlid;

    public const UPDATED_AT = null;

    protected $table = 'ai_limit_changes';

    /** @var list<string> */
    protected $fillable = ['scope', 'agency_id', 'old_micros', 'new_micros', 'reason', 'changed_by_user_id'];

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['scope' => AiLimitScope::class, 'old_micros' => 'integer', 'new_micros' => 'integer', 'created_at' => 'datetime'];
    }
}
