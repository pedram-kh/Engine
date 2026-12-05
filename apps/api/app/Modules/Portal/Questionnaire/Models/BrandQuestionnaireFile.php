<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $agency_id
 * @property int $questionnaire_id
 * @property string $question_key
 * @property int $brand_file_id
 * @property int|null $added_by_client_person_id
 *
 * PL-6X.1: which Client file answers which question.
 */
final class BrandQuestionnaireFile extends Model
{
    use BelongsToAgency;

    public const UPDATED_AT = null;

    protected $table = 'brand_questionnaire_files';

    protected $guarded = [];
}
