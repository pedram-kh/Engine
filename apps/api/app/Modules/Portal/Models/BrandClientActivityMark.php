<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * PL-6X.2: the batching mark of the in-app news an agency user gets about a brand's client file uploads (one per user and brand per window).
 * Not tenant-scoped: it is read by the notifier for a named user and brand.
 */
final class BrandClientActivityMark extends Model
{
    public const KIND_FILE_UPLOADED = 'file_uploaded';

    protected $table = 'brand_client_activity_marks';

    protected $guarded = [];
}
