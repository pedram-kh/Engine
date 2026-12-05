<?php

declare(strict_types=1);

namespace App\Modules\Portal\Listeners;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Mail\ClientQuestionnaireMail;
use App\Modules\Portal\Mail\PortalMailer;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\PortalLocale;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the "Send questionnaire" mail AFTER the commit (PL-6X.1 ruling 5): one portal mail per listed person, straight (not queued), at
 * each person's own language. Reads each person again by id and skips anyone removed or erased meanwhile. A mail failure is logged with a
 * class name only and never fails the staff member's request. The link is the brand's plain portal address; nothing personal is in it.
 */
final class SendQuestionnaireInvitations
{
    /** @param  list<int>  $personIds */
    public function handle(int $questionnaireId, array $personIds): void
    {
        try {
            $q = BrandQuestionnaire::query()->withoutGlobalScopes()->find($questionnaireId);
            if ($q === null || ! PortalEnabled::active()) {
                return;
            }
            $brand = Brand::withTrashed()->find($q->brand_id);
            $agency = Agency::query()->find($q->agency_id);
            $portal = BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $q->brand_id)->first();
            $url = $portal === null ? null : BrandPortalAddress::url($portal->public_key);
            if ($url === null) {
                Log::warning('portal.questionnaire.no_address', ['brand_id' => $q->brand_id]);
            }
            if ($brand === null || $brand->trashed() || $agency === null || $url === null) {
                return;
            }
        } catch (Throwable $e) {
            Log::warning('portal.questionnaire.failed', ['exception' => $e::class]);

            return;
        }

        foreach ($personIds as $id) {
            try {
                $person = ClientPerson::query()->withoutGlobalScopes()->find($id);
                if ($person === null || $person->isRemoved() || $person->erased_at !== null || $person->brand_id !== $brand->id) {
                    continue;
                }
                PortalMailer::send($person->getAttributeValue('email'), new ClientQuestionnaireMail(
                    agencyName: $agency->name,
                    brandName: $brand->name,
                    portalUrl: $url,
                    locale: PortalLocale::for($person, $brand),
                ));
            } catch (Throwable $e) {
                Log::warning('portal.questionnaire.failed', ['exception' => $e::class]);
            }
        }
    }
}
