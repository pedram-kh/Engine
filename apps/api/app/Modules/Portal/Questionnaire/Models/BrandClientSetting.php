<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property string|null $booking_url
 * @property string|null $meta_partner_id
 * @property string|null $design_contact_email
 * @property int|null $updated_by_user_id
 *
 * PL-6X.1: per-brand settings of the client side (the booking link). Not on `brands`.
 */
final class BrandClientSetting extends Model
{
    use BelongsToAgency;

    protected $table = 'brand_client_settings';

    protected $guarded = [];
}
