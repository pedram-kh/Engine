<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One press of "Notify client" (PL-4.2, ruling 11): who pressed, when, and counts. No address, no name.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property int $wave_id
 * @property int|null $sent_by_user_id
 * @property int $recipients
 * @property int $skipped
 * @property Carbon $sent_at
 */
final class ClientNotification extends Model
{
    use BelongsToAgency;

    public $timestamps = false;

    protected $table = 'client_notifications';

    /** @var list<string> */
    protected $fillable = ['agency_id', 'brand_id', 'wave_id', 'sent_by_user_id', 'recipients', 'skipped', 'sent_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
