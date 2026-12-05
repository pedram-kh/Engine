<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Http\Controllers;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Http\Requests\UpdateAgencySettingsRequest;
use App\Modules\Agencies\Http\Resources\AgencySettingsResource;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Handoff\HandoffDates;
use Illuminate\Http\Request;

final class AgencySettingsController
{
    /**
     * GET /api/v1/agencies/{agency}/settings
     *
     * Returns the agency's configurable settings (currency + language).
     * All roles can view settings.
     */
    public function show(Request $request, Agency $agency): AgencySettingsResource
    {
        return new AgencySettingsResource($agency);
    }

    /**
     * PATCH /api/v1/agencies/{agency}/settings
     *
     * Updates agency settings. agency_admin only.
     */
    public function update(UpdateAgencySettingsRequest $request, Agency $agency): AgencySettingsResource
    {
        $this->authorizeAdmin($request, $agency);

        $validated = $request->validated();

        $before = $this->settingsSnapshot($agency) + $this->handoffSnapshot($agency, $validated) + $this->clientSnapshot($agency, $validated);

        // default_currency / default_language are top-level columns;
        // blacklist_notification_policy (Sprint 7) lives INSIDE the settings
        // jsonb, so it is merged rather than mass-assigned as a column.
        $columnUpdates = array_intersect_key($validated, array_flip(['default_currency', 'default_language']));
        if ($columnUpdates !== []) {
            $agency->fill($columnUpdates);
        }

        if (array_key_exists('blacklist_notification_policy', $validated)) {
            $settings = $agency->settings ?? [];
            $settings['blacklist_notification_policy'] = (bool) $validated['blacklist_notification_policy'];
            $agency->settings = $settings;
        }

        // PL-6.2 (Q5): the agency rule for a brief's dates lives in the settings JSON. Without the hand-off flag these keys do not exist.
        $handoffKeys = array_intersect_key($validated, array_flip(HandoffDates::RULE_KEYS));
        if ($handoffKeys !== []) {
            if (! HandoffEnabled::active()) {
                abort(404);
            }
            $settings = $agency->settings ?? [];
            foreach ($handoffKeys as $key => $value) {
                $settings[$key] = (int) $value;
            }
            $agency->settings = $settings;
        }

        // PL-6X.1 ruling 10: two keys in the settings JSON, only with the client onboarding flag on. A value is never audited (the design
        // contact is an e-mail address): the snapshot says only whether each is set.
        $clientKeys = array_intersect_key($validated, array_flip(['meta_partner_id', 'design_contact_email']));
        if ($clientKeys !== []) {
            if (! ClientOnboardingEnabled::active()) {
                abort(404);
            }
            $settings = $agency->settings ?? [];
            foreach ($clientKeys as $key => $value) {
                $value = is_string($value) ? trim($value) : $value;
                if ($value === null || $value === '') {
                    unset($settings[$key]);
                } else {
                    $settings[$key] = $key === 'design_contact_email' ? mb_strtolower((string) $value) : (string) $value;
                }
            }
            $agency->settings = $settings;
        }

        $agency->save();

        $after = $this->settingsSnapshot($agency) + $this->handoffSnapshot($agency, $validated) + $this->clientSnapshot($agency, $validated);

        Audit::log(
            action: AuditAction::AgencySettingsUpdated,
            subject: $agency,
            before: $before,
            after: $after,
            agencyId: $agency->id,
        );

        return new AgencySettingsResource($agency->fresh() ?? $agency);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * PL-6.2: the three rule keys, in the audit snapshot ONLY when this request carried one (so a request that does not touch them,
     * and every request without the flag, writes the same snapshot as before).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, int>
     */
    private function handoffSnapshot(Agency $agency, array $validated): array
    {
        if (array_intersect_key($validated, array_flip(HandoffDates::RULE_KEYS)) === []) {
            return [];
        }

        return HandoffDates::ruleOf($agency);
    }

    /**
     * PL-6X.1: whether each client-facing key is set, only when this request carried one. Booleans: never the value.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, bool>
     */
    private function clientSnapshot(Agency $agency, array $validated): array
    {
        if (array_intersect_key($validated, array_flip(['meta_partner_id', 'design_contact_email'])) === []) {
            return [];
        }

        return [
            'client_meta_partner_id_set' => ($agency->settings['meta_partner_id'] ?? null) !== null,
            'client_design_contact_set' => ($agency->settings['design_contact_email'] ?? null) !== null,
        ];
    }

    private function settingsSnapshot(Agency $agency): array
    {
        return [
            'default_currency' => $agency->default_currency,
            'default_language' => $agency->default_language,
            'blacklist_notification_policy' => (bool) ($agency->settings['blacklist_notification_policy'] ?? false),
        ];
    }

    private function authorizeAdmin(Request $request, Agency $agency): void
    {
        /** @var User $user */
        $user = $request->user();

        $membership = AgencyMembership::withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $agency->id)
            ->where('user_id', $user->id)
            ->whereNotNull('accepted_at')
            ->whereNull('deleted_at')
            ->first();

        if ($membership === null || $membership->role !== AgencyRole::AgencyAdmin) {
            abort(403, 'Only agency admins can update agency settings.');
        }
    }
}
