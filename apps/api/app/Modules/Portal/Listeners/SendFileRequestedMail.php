<?php

declare(strict_types=1);

namespace App\Modules\Portal\Listeners;

use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\FileRequested;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Mail\ClientFileRequestMail;
use App\Modules\Portal\Mail\PortalMailer;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\PortalLocale;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * PL-6X.2: one "a file is needed" mail to every invited or active person of the brand, AFTER the commit that made the request, at each person's own
 * language. Reads the request and each person again by id; a request that is no longer open, a person who is gone or erased, an archived brand and a
 * missing portal address send nothing. Never lets a failure reach the agency user's request; logs a class name only.
 */
final class SendFileRequestedMail
{
    public function handle(FileRequested $event): void
    {
        try {
            $request = FileRequest::query()->withoutGlobalScopes()->find($event->fileRequestId);
            if ($request === null || $request->status !== FileRequest::OPEN || ! ClientOnboardingEnabled::active()) {
                return;
            }
            $brand = Brand::withTrashed()->find($request->brand_id);
            $portal = BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $request->brand_id)->first();
            $url = $portal === null ? null : BrandPortalAddress::url($portal->public_key);
            if ($url === null) {
                Log::warning('portal.file_request.no_address', ['brand_id' => $request->brand_id]);
            }
            if ($brand === null || $brand->trashed() || $url === null) {
                return;
            }
        } catch (Throwable $e) {
            Log::warning('portal.file_request.failed', ['exception' => $e::class]);

            return;
        }

        $people = ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)
            ->whereIn('status', [ClientPerson::STATUS_INVITED, ClientPerson::STATUS_ACTIVE])->whereNull('erased_at')->orderBy('id')->get();
        foreach ($people as $person) {
            try {
                PortalMailer::send($person->getAttributeValue('email'), new ClientFileRequestMail(
                    brandName: $brand->name,
                    portalUrl: $url,
                    locale: PortalLocale::for($person, $brand),
                ));
            } catch (Throwable $e) {
                Log::warning('portal.file_request.failed', ['exception' => $e::class]);
            }
        }
    }
}
