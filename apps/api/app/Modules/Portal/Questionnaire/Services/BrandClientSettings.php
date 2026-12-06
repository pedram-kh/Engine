<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Questionnaire\AnswerValue;
use App\Modules\Portal\Questionnaire\Models\BrandClientSetting;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Strategy\Services\StrategyText;
use Illuminate\Support\Facades\DB;

/**
 * PL-6X.1 ruling 10: what the agency sets for ONE brand's people. Today: the booking link shown in the questionnaire (https only, 2,048
 * characters, empty clears). A new table, so no existing brand table is touched. Audit: the brand and whether a link is set, never the link.
 */
final class BrandClientSettings
{
    public const int URL_MAX = 2048;

    public function setBookingUrl(Brand $brand, User $actor, ?string $url): ?string
    {
        $clean = StrategyText::clean($url);
        if ($clean !== null) {
            try {
                $clean = AnswerValue::https($clean, self::URL_MAX);
            } catch (QuestionnaireRefused) {
                throw new QuestionnaireRefused(422, QuestionnaireRefused::BOOKING_URL_INVALID, 'Use a link that starts with https://.');
            }
        }

        return DB::transaction(function () use ($brand, $actor, $clean): ?string {
            Brand::withTrashed()->whereKey($brand->id)->lockForUpdate()->first();
            $row = BrandClientSetting::query()->where('brand_id', $brand->id)->lockForUpdate()->first();
            if ($row === null) {
                $row = BrandClientSetting::query()->create(['agency_id' => $brand->agency_id, 'brand_id' => $brand->id, 'booking_url' => $clean, 'updated_by_user_id' => $actor->id]);
            } else {
                $row->forceFill(['booking_url' => $clean, 'updated_by_user_id' => $actor->id])->save();
            }
            Audit::log(
                action: AuditAction::BrandClientSettingsUpdated,
                actor: $actor,
                subject: $row,
                agencyId: $brand->agency_id,
                metadata: ['brand' => $brand->ulid, 'booking_url_set' => $clean !== null],
            );

            return $clean;
        });
    }

    /**
     * PL-6X.1 ruling A8: this brand's own Meta partner ID and design contact e-mail. A key that is given is replaced (null or empty clears it,
     * and the agency's value shows again); a key that is not given is left as it is. Nothing typed goes into the audit row, only two booleans.
     *
     * @param  array{meta_partner_id?: string|null, design_contact_email?: string|null}  $in
     * @return array{meta_partner_id: string|null, design_contact_email: string|null}
     */
    public function setContacts(Brand $brand, User $actor, array $in): array
    {
        $changes = [];
        if (array_key_exists('meta_partner_id', $in)) {
            $changes['meta_partner_id'] = StrategyText::clean($in['meta_partner_id']);
        }
        if (array_key_exists('design_contact_email', $in)) {
            $mail = StrategyText::clean($in['design_contact_email']);
            $changes['design_contact_email'] = $mail === null ? null : mb_strtolower($mail);
        }

        return DB::transaction(function () use ($brand, $actor, $changes): array {
            Brand::withTrashed()->whereKey($brand->id)->lockForUpdate()->first();
            $row = BrandClientSetting::query()->where('brand_id', $brand->id)->lockForUpdate()->first();
            if ($row === null) {
                $row = BrandClientSetting::query()->create(['agency_id' => $brand->agency_id, 'brand_id' => $brand->id, 'updated_by_user_id' => $actor->id] + $changes);
            } else {
                $row->forceFill($changes + ['updated_by_user_id' => $actor->id])->save();
            }
            Audit::log(
                action: AuditAction::BrandClientSettingsUpdated,
                actor: $actor,
                subject: $row,
                agencyId: $brand->agency_id,
                metadata: ['brand' => $brand->ulid, 'meta_partner_id_set' => $row->meta_partner_id !== null, 'design_contact_set' => $row->design_contact_email !== null],
            );

            return ['meta_partner_id' => $row->meta_partner_id, 'design_contact_email' => $row->design_contact_email];
        });
    }
}
