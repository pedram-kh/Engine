<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * PL-6X.1: the batching mark of the notification an agency user gets when a questionnaire is submitted or changed: at most one per user and
 * brand in 30 minutes. Not tenant-scoped (it is read by the notifier for a named user and brand).
 */
final class BrandQuestionnaireMark extends Model
{
    protected $table = 'brand_questionnaire_marks';

    protected $guarded = [];
}
