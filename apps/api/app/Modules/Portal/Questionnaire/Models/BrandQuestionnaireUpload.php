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
 * @property int $questionnaire_id
 * @property string $question_key
 * @property int|null $client_person_id
 * @property string $status
 * @property string $kind
 * @property string|null $declared_mime
 * @property string $original_filename
 * @property string $object_key
 * @property string|null $s3_upload_id
 * @property int $part_size
 * @property int $declared_bytes
 * @property Carbon $started_at
 * @property Carbon $last_activity_at
 * @property Carbon $expires_at
 *
 * PL-6X.1: a Client file a person is sending in parts. The row is the only memory of the multipart upload (so an abandoned one is swept).
 */
final class BrandQuestionnaireUpload extends Model
{
    use BelongsToAgency;
    use HasUlid;

    public const UPLOADING = 'uploading';

    public const COMPLETING = 'completing';

    public const DONE = 'done';

    public const ABORTED = 'aborted';

    protected $table = 'brand_questionnaire_uploads';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'last_activity_at' => 'datetime', 'expires_at' => 'datetime', 'declared_bytes' => 'integer', 'part_size' => 'integer'];
    }
}
