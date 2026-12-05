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
}
