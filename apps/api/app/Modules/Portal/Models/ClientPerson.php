<?php

declare(strict_types=1);

namespace App\Modules\Portal\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Brands\Models\Brand;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A client person of ONE brand (PL-4.1). Not a user, not a creator: its own table, its own guard (`web_portal`), its own
 * cookie and session table. The same email on two brands is two people. There is no password: the only way in is an
 * email and a one-time code.
 *
 * Authenticatable on purpose (so the `web_portal` guard can hold it) but with no password and no remember token.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $brand_id
 * @property string $name
 * @property string $email
 * @property string $email_normalized
 * @property string $status
 * @property Carbon|null $invited_at
 * @property Carbon|null $activated_at
 * @property Carbon|null $removed_at
 * @property Carbon|null $last_sign_in_at
 */
final class ClientPerson extends Model implements Authenticatable
{
    use BelongsToAgency;
    use HasUlid;

    public const STATUS_INVITED = 'invited';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REMOVED = 'removed';

    protected $table = 'client_people';

    protected $fillable = [
        'agency_id', 'brand_id', 'name', 'email', 'email_normalized', 'status', 'preferred_language',
        'invited_at', 'activated_at', 'removed_at', 'last_sign_in_at',
        'added_by_user_id', 'removed_by_user_id',
    ];

    /** @var list<string> Never serialised, even by accident. */
    protected $hidden = ['email', 'email_normalized', 'name'];

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return HasOne<ClientPersonInviter, $this> PL-6X.2: present only for a person another client person added ("Added by client") */
    public function inviterRow(): HasOne
    {
        return $this->hasOne(ClientPersonInviter::class, 'client_person_id');
    }

    /** @return HasMany<ClientDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(ClientDevice::class, 'client_person_id');
    }

    public function isRemoved(): bool
    {
        return $this->status === self::STATUS_REMOVED;
    }

    // Authenticatable: identified by id; no password; no remember token.
    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return '';
    }

    protected function casts(): array
    {
        return [
            'invited_at' => 'datetime',
            'activated_at' => 'datetime',
            'removed_at' => 'datetime',
            'last_sign_in_at' => 'datetime',
            'erased_at' => 'datetime',
        ];
    }
}
