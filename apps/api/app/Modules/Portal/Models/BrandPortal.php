<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * The random public key of a brand's portal address (PL-4.1). 16 characters from a 32-letter alphabet (80 bits),
 * stable for the life of the brand. The key alone opens nothing: it only names the sign-in page.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property string $public_key
 */
final class BrandPortal extends Model
{
    use BelongsToAgency;

    public const UPDATED_AT = null;

    protected $table = 'brand_portals';

    protected $fillable = ['agency_id', 'brand_id', 'public_key'];
}
