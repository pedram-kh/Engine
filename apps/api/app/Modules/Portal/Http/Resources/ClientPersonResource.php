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

        $out = [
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
        // PL-6X.2: only when the controller loaded the relation (flag on): a person another client person added, and who (an id only; null =
        // "a former client contact"). With the flag off the relation is never loaded and the payload is byte-for-byte what it was.
        if ($p->relationLoaded('inviterRow')) {
            $row = $p->inviterRow;
            if ($row !== null) {   // only a client-added person carries the keys: for everyone else the payload stays byte-for-byte what it was, flag on or off
                $out['attributes']['added_by_client'] = true;
                $out['attributes']['invited_by'] = $row->relationLoaded('invitedBy') ? $row->invitedBy?->ulid : null;
            }
        }

        return $out;
    }
}
