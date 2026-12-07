<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $agency_id
 * @property int $brand_id
 * @property int $brand_file_id
 * @property int|null $uploaded_by_client_person_id
 * @property int|null $file_request_id
 * @property string|null $note
 *
 * PL-6X.2: this Client file was sent by the brand's own people (and which request it answers). Survives Delete person, which nulls the uploader.
 */
final class BrandClientFile extends Model
{
    use BelongsToAgency;

    public const UPDATED_AT = null;

    protected $table = 'brand_client_files';

    protected $guarded = [];
}
