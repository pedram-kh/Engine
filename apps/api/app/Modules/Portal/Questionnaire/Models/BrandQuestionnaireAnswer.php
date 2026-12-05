<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $agency_id
 * @property int $questionnaire_id
 * @property string $question_key
 * @property mixed $value
 * @property int $revision
 * @property int|null $answered_by_client_person_id
 * @property Carbon|null $answered_at
 *
 * PL-6X.1: one answer to one question, with its revision (the autosave compare-and-set) and who wrote it. The text is never audited or logged.
 */
final class BrandQuestionnaireAnswer extends Model
{
    use BelongsToAgency;

    protected $table = 'brand_questionnaire_answers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'array', 'revision' => 'integer', 'answered_at' => 'datetime'];
    }
}
