<?php

declare(strict_types=1);

namespace App\Modules\Ai\Models;

use App\Modules\Ai\Enums\AiLimitScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One spending limit that holds now (PL-9.1, ruling Q2). Platform data: set by a platform admin, never by an agency, so it is NOT
 * agency-scoped although a row can be about one agency. Amounts are millionths of a US dollar.
 *
 * @property int $id
 * @property AiLimitScope $scope
 * @property int|null $agency_id
 * @property int $amount_micros
 * @property int|null $set_by_user_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AiLimit extends Model
{
    protected $table = 'ai_limits';

    /** @var list<string> */
    protected $fillable = ['scope', 'agency_id', 'amount_micros', 'set_by_user_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['scope' => AiLimitScope::class, 'amount_micros' => 'integer'];
    }
}
