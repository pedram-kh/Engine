<?php

declare(strict_types=1);

namespace App\Modules\Creators\Http\Resources;

use App\Modules\Campaigns\Http\Resources\CreatorCampaignAttachmentResource;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Models\CampaignAttachment;
use App\Modules\Strategy\Support\WaveCreatorWording;
use App\Modules\Strategy\Support\WaveWording;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The creator's JOB DETAIL page (Jobs Board chunk 3, AH-056, D3/D4).
 *
 * Extends the card rather than restating it, so the two shapes cannot drift on
 * their shared fields, and adds exactly what the detail page renders:
 *
 *   - `description`           — the job copy. This is the CAMPAIGN's
 *                               description (the field AH-053 D8 relabelled and
 *                               AH-054 made a listing-floor requirement), NOT
 *                               the brand's. The brand's description is
 *                               agency-internal and never crosses.
 *   - `listing_languages`     — the 24-EU-validated production languages.
 *   - `listing_regions`       — ISO-3166-1 alpha-2 operating markets.
 *   - `listing_examples_url`  — the agency's reference-work link. Rendered as
 *                               an external anchor with `rel="noopener"` by the
 *                               SPA; emitted raw here.
 *   - `brand.website_url`     — the third and LAST brand field to cross to a
 *                               creator audience (D3: the client's "link to the
 *                               brand's website" ask, detail page only). Adding
 *                               a fourth is a decision, not a patch.
 *   - `assignment_ulid`       — the D7 bridge (chunk 4, AH-058): the caller's
 *                               OWN assignment on this campaign, annotated by
 *                               the controller in one correlated subquery.
 *                               ALWAYS present, null when the pair has no
 *                               assignment — a key that appeared only for
 *                               accepted applicants would make the exact-keyset
 *                               assertion data-dependent, and the page's
 *                               accepted notice renders with or without the
 *                               link. Never inferred from
 *                               `application_status === 'accepted'`: the
 *                               application and the assignment are separate
 *                               rows and can disagree.
 *   - `is_region_locked`      — AH-118: the caller may see this job but not
 *                               apply (region switch on, creator outside the
 *                               listed regions or with no country). Detail only
 *                               (Q10); the card never carries it.
 *   - `is_brand_locked`       — AH-120: the caller may see this job but not
 *                               apply (brand exclusivity). Detail only (Q6);
 *                               `brand_lock_reason` is `brand_exclusive` | null and
 *                               never names the blocking brand or campaign.
 *   - `attachments`           — Campaign attachments from the Files library,
 *                               chunk B (AH-092, D4). The controller loads the
 *                               relation pre-filtered through
 *                               `CampaignAttachment::scopeCreatorVisible()`
 *                               (flag ON + live file), AFTER its own
 *                               `JobsBoardVisibility` gate has already run —
 *                               this key only ever renders what already
 *                               cleared both doors. Always an array, `[]`
 *                               when nothing is attached or nothing is
 *                               flagged visible.
 *
 * `assignment_state` (AH-059, D5) is NOT in that list, because it is not a detail
 * addition: it lives on the shared card block, so both shapes carry it. The
 * asymmetry with `assignment_ulid` is deliberate and documented on
 * {@see CreatorJobCardResource::callerAssignmentState()} — the card renders the
 * STATE, the detail additionally offers the LINK.
 *
 * Everything the card withholds, the detail withholds too. The exact-keyset
 * assertion in the feature test covers BOTH shapes.
 *
 * @mixin Campaign
 */
final class CreatorJobDetailResource extends CreatorJobCardResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $campaign = $this->resource;
        assert($campaign instanceof Campaign);

        $brand = $this->brandSubset($campaign);

        if ($brand !== null) {
            $brand['website_url'] = $campaign->brand?->website_url;
        }

        return [
            'id' => $campaign->ulid,
            'type' => 'creator_job',
            'attributes' => [
                ...$this->cardAttributes($campaign),
                'description' => $campaign->description,
                'listing_languages' => $campaign->listing_languages,
                'listing_regions' => $campaign->listing_regions,
                'listing_examples_url' => $campaign->listing_examples_url,
                // AH-118 — ALWAYS present (false while the flag or switch is off),
                // so the exact keyset does not depend on data.
                'is_region_locked' => (bool) $campaign->getAttribute('caller_region_locked'),
                // AH-118 — why: `country_missing` | `outside_regions` | null. Always present.
                'region_lock_reason' => $this->regionLockReason($campaign),
                // AH-120 — ALWAYS present (false while the flag is off or nothing
                // blocks), so the exact keyset does not depend on data. Detail only
                // (Q6). The reason is generic: it never names the brand or campaign.
                'is_brand_locked' => (bool) $campaign->getAttribute('caller_brand_locked'),
                'brand_lock_reason' => $campaign->getAttribute('caller_brand_locked') === true ? 'brand_exclusive' : null,
                'assignment_ulid' => $this->callerAssignmentUlid($campaign),
                ...($this->waveNotSelected($campaign) ? ['wave_not_selected' => true] : []),
                ...$this->waveWording($campaign),
                'attachments' => CreatorCampaignAttachmentResource::collection($this->creatorVisibleAttachments($campaign))->resolve($request),
                'brand' => $brand,
            ],
        ];
    }

    private function regionLockReason(Campaign $campaign): ?string
    {
        $reason = $campaign->getAttribute('caller_region_lock_reason');

        return is_string($reason) ? $reason : null;
    }

    /**
     * PL-6.1: on a for-a-wave campaign (flag on), an assignment that ended as "not selected". The key exists only then, so every other
     * job page keeps exactly the keys it had; the page says "You were not selected for this campaign" instead of "This job has ended".
     */
    private function waveNotSelected(Campaign $campaign): bool
    {
        $ulid = $this->callerAssignmentUlid($campaign);
        if ($ulid === null || ! WaveWording::applies($campaign)) {
            return false;
        }
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('ulid', $ulid)->first();

        return $assignment !== null && WaveCreatorWording::status($assignment) === WaveCreatorWording::NOT_SELECTED;
    }

    /**
     * PL-6.2 C2: on a for-a-wave campaign (flag on) for a creator who HAS an assignment: the wave words, so a creator who applied and was
     * then invited reads "You're invited as a candidate" (not "your application was accepted"). Absent otherwise: every other job page
     * keeps exactly the keys it had.
     *
     * @return array<string, mixed>
     */
    private function waveWording(Campaign $campaign): array
    {
        $ulid = $this->callerAssignmentUlid($campaign);
        if ($ulid === null || ! WaveWording::applies($campaign)) {
            return [];
        }
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('ulid', $ulid)->first();

        return $assignment === null ? [] : WaveCreatorWording::attributesFor($campaign, $assignment);
    }

    private function callerAssignmentUlid(Campaign $campaign): ?string
    {
        $ulid = $campaign->getAttribute('caller_assignment_ulid');

        return is_string($ulid) ? $ulid : null;
    }

    /**
     * Deliberately reads ONLY the eager-loaded, pre-filtered relation — never
     * `$campaign->attachments` directly, which would trigger a fresh,
     * UNFILTERED lazy-load bypassing `creatorVisible()` if this resource is
     * ever reached without the controller's own filtered `->load()` call.
     * Failing to `[]` when unloaded is the fail-closed posture (D4 review
     * priority #1): a missing eager-load must never silently leak every
     * attachment instead of none.
     *
     * @return Collection<int, CampaignAttachment>
     */
    private function creatorVisibleAttachments(Campaign $campaign): Collection
    {
        return $campaign->relationLoaded('attachments') ? $campaign->attachments : collect();
    }
}
