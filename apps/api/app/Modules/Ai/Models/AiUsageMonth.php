<?php

declare(strict_types=1);

namespace App\Modules\Ai\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What AI runs set aside and spent in one month (UTC), for the platform (`agency_id` NULL) or one agency. The row a run locks (PL-9.1).
 * Written only by the ledger. Platform data, not agency-scoped. Millionths of a US dollar.
 *
 * @property int $id
 * @property string $month
 * @property int|null $agency_id
 * @property int $reserved_micros
 * @property int $spent_micros
 */
final class AiUsageMonth extends Model
{
    protected $table = 'ai_usage_months';

    /** @var list<string> */
    protected $fillable = ['month', 'agency_id', 'reserved_micros', 'spent_micros'];

    public function used(): int
    {
        return $this->reserved_micros + $this->spent_micros;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reserved_micros' => 'integer', 'spent_micros' => 'integer'];
    }
}
