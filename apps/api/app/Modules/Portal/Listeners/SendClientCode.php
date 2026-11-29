<?php

declare(strict_types=1);

namespace App\Modules\Portal\Listeners;

use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\ClientCodeIssued;
use App\Modules\Portal\Mail\ClientCodeMail;
use App\Modules\Portal\Mail\PortalMailer;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\PortalLocale;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the sign-in code in the request that issued it, after commit (see {@see ClientCodeMail} for why it is not queued).
 * A failure is logged as a class name only (never the address, never the code) and the request still answers its neutral 202.
 */
final class SendClientCode
{
    public function handle(ClientCodeIssued $event): void
    {
        try {
            $person = ClientPerson::query()->withoutGlobalScopes()->find($event->clientPersonId);
            if ($person === null || $person->isRemoved()) {
                return;
            }
            $brand = Brand::withTrashed()->find($person->brand_id);
            if ($brand === null) {
                return;
            }

            PortalMailer::send($person->getAttributeValue('email'), new ClientCodeMail(
                brandName: $brand->name,
                code: $event->code(),
                minutes: (int) config('portal.code.ttl_minutes', 10),
                locale: PortalLocale::for($person, $brand),
            ));
        } catch (Throwable $e) {
            Log::warning('portal.code_mail.failed', ['exception' => $e::class]);
        }
    }
}
