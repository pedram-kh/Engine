<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-7.1: one message of a job's questions thread (plan §1.1, P10): flat, plain text. A removed message keeps its row with `body`
 * NULL ("message removed"). An author who is deleted is NULL and shown as "a former team member" (ruling R2); the text stays.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $job_id
 * @property int|null $author_user_id
 * @property string|null $body
 * @property string $request_id
 * @property Carbon|null $edited_at
 * @property Carbon|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class EditingJobMessage extends Model
{
    use BelongsToAgency;
    use HasUlid;

    /** @var list<string> */
    protected $fillable = ['agency_id', 'job_id', 'author_user_id', 'body', 'request_id', 'edited_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime'];
    }
}
