<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Up to which agency reply a client person has read (staging walk C1, C14): one row per person and thing. Ids and codes only.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property int $client_person_id
 * @property string $subject
 * @property string $subject_key
 * @property int $last_reply_id
 * @property Carbon $read_at
 */
final class ClientReplyRead extends Model
{
    use BelongsToAgency;

    /** A question of the brand's questionnaire; the key is the question's code. */
    public const string QUESTION = 'question';

    /** A sent ad; the key is the batch item's ulid. */
    public const string AD_ITEM = 'ad_item';

    public $timestamps = false;

    protected $table = 'client_reply_reads';

    /** @var list<string> */
    protected $fillable = ['agency_id', 'brand_id', 'client_person_id', 'subject', 'subject_key', 'last_reply_id', 'read_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'last_reply_id' => 'integer'];
    }
}
