<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property int $definition_version
 * @property Carbon $sent_at
 * @property int|null $sent_by_user_id
 * @property Carbon|null $last_invited_at
 * @property Carbon|null $submitted_at
 * @property int|null $submitted_by_client_person_id
 * @property Carbon|null $changed_after_submit_at
 *
 * PL-6X.1: the questionnaire of ONE brand (unique per brand). Its questions are the fixed definition in code.
 */
final class BrandQuestionnaire extends Model
{
    use BelongsToAgency;
    use HasUlid;

    protected $table = 'brand_questionnaires';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'last_invited_at' => 'datetime', 'submitted_at' => 'datetime', 'changed_after_submit_at' => 'datetime'];
    }
}
