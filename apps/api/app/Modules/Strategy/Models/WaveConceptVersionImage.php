<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/** PL-5.1: a pointer from a concept copy to a stored image object (nothing is copied). */
final class WaveConceptVersionImage extends Model
{
    use BelongsToAgency;
    use HasUlid;

    protected $guarded = [];
}
