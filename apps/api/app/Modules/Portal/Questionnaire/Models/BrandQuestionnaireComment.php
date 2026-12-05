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
 * @property int $questionnaire_id
 * @property string $question_key
 * @property int|null $parent_id
 * @property string $author_kind
 * @property int|null $client_person_id
 * @property int|null $author_user_id
 * @property string|null $body
 * @property Carbon|null $edited_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $text_removed_at
 * @property Carbon|null $resolved_at
 * @property string|null $resolved_by_kind
 * @property string|null $request_id
 *
 * PL-6X.1: a comment on one question (sibling of the PL-5 wave comments, which are not altered). Read and written only by `QuestionnaireComments`.
 */
final class BrandQuestionnaireComment extends Model
{
    use BelongsToAgency;
    use HasUlid;

    /** The audit log keeps the subject's type in a 64-character column; the full class name of this model is 65. */
    public const MORPH = 'questionnaire_comment';

    protected $table = 'brand_questionnaire_comments';

    protected $guarded = [];

    public function getMorphClass(): string
    {
        return self::MORPH;
    }

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime', 'text_removed_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
