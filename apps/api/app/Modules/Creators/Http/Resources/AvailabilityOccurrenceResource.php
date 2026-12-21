<?php

declare(strict_types=1);

namespace App\Modules\Creators\Http\Resources;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Enums\Kind;
use App\Modules\Creators\Services\Availability\AvailabilityOccurrence;
use App\Modules\Strategy\Handoff\CampaignWorkEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Creator-facing view of one expanded availability occurrence.
 *
 * Wraps an {@see AvailabilityOccurrence} — the start/end are the concrete
 * occurrence instant (for a recurring block this is the per-week instance;
 * for a one-off it is the block's own window). The source block's ULID,
 * `is_recurring`, and `recurrence_rule` ride along so the calendar editor
 * knows which block to edit and with what rule.
 *
 * INCLUDES `reason` — this is the creator's OWN view (reason is creator-only
 * per docs/03-DATA-MODEL.md `:286`). The agency view uses the separate
 * {@see AgencyAvailabilityResource}, which omits it (D-a6).
 *
 * @mixin AvailabilityOccurrence
 */
final class AvailabilityOccurrenceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $occurrence = $this->resource;
        assert($occurrence instanceof AvailabilityOccurrence);

        $block = $occurrence->block;

        $attributes = [
            'starts_at' => $occurrence->startsAt->toIso8601String(),
            'ends_at' => $occurrence->endsAt->toIso8601String(),
            'is_all_day' => $block->is_all_day,
            'block_type' => $block->block_type->value,
            'kind' => $block->kind->value,
            'reason' => $block->reason,
            'is_recurring' => $block->is_recurring,
            'recurrence_rule' => $block->recurrence_rule,
        ];

        // Staging walk B8: the entry of a sent brief covers whole days, in HER time zone, the upload-by day being the last one.
        if ($block->kind === Kind::CampaignWork) {
            $attributes = CampaignWorkEntry::span($block) + $attributes;
        }

        // PL-6.2 F1: the entry a sent brief makes names its campaign and brand to the creator it is about (her OWN view only; the agency
        // resource never reads this), and carries the assignment ulid the entry opens. Absent on every other kind: nothing new for them.
        if ($block->kind === Kind::CampaignWork && $block->assignment_id !== null) {
            $assignment = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
                ->with(['campaign' => static fn ($q) => $q->withoutGlobalScopes(), 'brand' => static fn ($q) => $q->withoutGlobalScopes()])
                ->find($block->assignment_id);
            if ($assignment !== null) {
                $attributes['campaign'] = [
                    'assignment_id' => $assignment->ulid,
                    'campaign_name' => $assignment->campaign?->name,
                    'brand_name' => $assignment->brand?->name,
                ];
            }
        }

        return ['id' => $block->ulid, 'type' => 'availability_blocks', 'attributes' => $attributes];
    }
}
