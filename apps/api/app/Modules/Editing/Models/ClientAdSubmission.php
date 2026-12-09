<?php

declare(strict_types=1);

namespace App\Modules\Editing\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-8 (plan §3.1): one Submit of the brand's feedback on one sending of a batch (one per sending). Written by Submit and marked by "Send
 * to editor" (both PL-8 Stage 1 Part 2). The person is NULL once deleted ("a former client contact", RQ14).
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $batch_id
 * @property int $send_number
 * @property int|null $client_person_id
 * @property Carbon $submitted_at
 * @property int $approved_count
 * @property int $changes_count
 * @property int $comment_count
 * @property string|null $request_id
 * @property Carbon|null $forwarded_at
 * @property int|null $forwarded_by_user_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class ClientAdSubmission extends Model
{
    use BelongsToAgency;
    use HasUlid;

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'batch_id', 'send_number', 'client_person_id', 'submitted_at', 'approved_count', 'changes_count', 'comment_count',
        'request_id', 'forwarded_at', 'forwarded_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'send_number' => 'integer', 'submitted_at' => 'datetime', 'approved_count' => 'integer', 'changes_count' => 'integer',
            'comment_count' => 'integer', 'forwarded_at' => 'datetime',
        ];
    }
}
