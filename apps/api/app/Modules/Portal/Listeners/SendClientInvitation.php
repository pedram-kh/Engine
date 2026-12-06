<?php

declare(strict_types=1);

namespace App\Modules\Portal\Listeners;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\ClientPersonInvited;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Mail\ClientInvitationMail;
use App\Modules\Portal\Mail\PortalMailer;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\PortalLocale;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the invitation AFTER the commit that added, re-sent or restored a person (the event is dispatched in
 * `DB::afterCommit`, so a rolled-back add sends nothing). Reads the person by id, sends nothing for a person who is gone,
 * removed or on an archived brand, and never lets a mail failure fail the staff member's request. Logs only a class name.
 */
final class SendClientInvitation
{
    public function handle(ClientPersonInvited $event): void
    {
        try {
            $person = ClientPerson::query()->withoutGlobalScopes()->find($event->clientPersonId);
            if ($person === null || $person->isRemoved() || ! PortalEnabled::active()) {
                return;
            }
            $brand = Brand::withTrashed()->find($person->brand_id);
            $agency = Agency::query()->find($person->agency_id);
            $portal = BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $person->brand_id)->first();
            $url = $portal === null ? null : BrandPortalAddress::url($portal->public_key);
            if ($url === null && $brand !== null && $agency !== null) {
                // PL-6.2 F10: no portal address is configured on this server (`portal.url`, from FRONTEND_PORTAL_URL). The mail has
                // no link to carry, so it is not sent; say so in the log, once per invitation, instead of nothing at all.
                Log::warning('portal.invitation.no_address', ['brand_id' => $person->brand_id]);
            }
            if ($brand === null || $brand->trashed() || $agency === null || $url === null) {
                return;
            }

            // PL-6X.2: with the flag on the mail has the new design (a kind, and the first step while the questionnaire waits); with it off it is today's.
            $designed = ClientOnboardingEnabled::active();
            PortalMailer::send($person->getAttributeValue('email'), new ClientInvitationMail(
                agencyName: $agency->name,
                brandName: $brand->name,
                portalUrl: $url,
                locale: PortalLocale::for($person, $brand),
                kind: $designed ? ($event->byClient ? 'colleague' : 'agency') : null,
                firstStep: $designed && BrandQuestionnaire::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->whereNotNull('sent_at')->whereNull('submitted_at')->exists(),
            ));
        } catch (Throwable $e) {
            Log::warning('portal.invitation.failed', ['exception' => $e::class]);
        }
    }
}
