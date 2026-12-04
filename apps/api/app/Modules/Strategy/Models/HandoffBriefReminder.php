<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PL-6.2: a reminder or an alert that was sent. The unique key `(brief_id, kind, due_on)` is the claim: the sweeper inserts first,
 * and only the process whose insert took effect sends. So no reminder is sent twice, on one server or on two.
 *
 * @property int $id
 * @property int $brief_id
 * @property string $kind
 * @property Carbon $due_on
 * @property Carbon $sent_at
 */
final class HandoffBriefReminder extends Model
{
    public const string ACK_BEFORE = 'ack_before';

    public const string FILM_BEFORE = 'film_before';

    public const string UPLOAD_BEFORE = 'upload_before';

    public const string ACK_OVERDUE = 'ack_overdue';

    public const string AGENCY_ACK_OVERDUE = 'agency_ack_overdue';

    /** PL-6.3: the film-by or upload-by date has ended and the footage is not submitted. */
    public const string FILM_PASSED = 'film_passed';

    public const string UPLOAD_PASSED = 'upload_passed';

    public const string AGENCY_UPLOAD_PASSED = 'agency_upload_passed';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['brief_id', 'kind', 'due_on', 'sent_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'sent_at' => 'datetime'];
    }
}
