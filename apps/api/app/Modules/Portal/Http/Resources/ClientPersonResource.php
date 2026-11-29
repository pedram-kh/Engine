<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Resources;

use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ClientPerson */
final class ClientPersonResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ClientPerson $p */
        $p = $this->resource;

        return [
            'id' => $p->ulid,
            'type' => 'client_people',
            'attributes' => [
                'name' => $p->getAttributeValue('name'),
                'email' => $p->getAttributeValue('email'),
                'status' => $p->status,
                'invited_at' => $p->invited_at?->toIso8601String(),
                'activated_at' => $p->activated_at?->toIso8601String(),
                'last_sign_in_at' => $p->last_sign_in_at?->toIso8601String(),
                'removed_at' => $p->removed_at?->toIso8601String(),
            ],
        ];
    }
}
