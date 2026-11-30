<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Mail\ClientWorkReadyMail;
use App\Modules\Portal\Mail\PortalMailer;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientNotification;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * "Notify client" (PL-4.2 ruling 11). Only when a person presses it: one fixed email to every person of the brand whose access is not
 * removed (Invited and Active). The mail names no item and holds no content; it is sent AFTER the commit, straight away and never queued,
 * so the address never rests in `jobs` or `failed_jobs`. Rate-limited per wave (one press per ten minutes) and per brand (twelve a day).
 * A failed send is counted and logged by class name only; it never fails the request and never reveals an address.
 */
final class ClientNotifyService
{
    public const int WAVE_WINDOW_SECONDS = 600;

    public const int BRAND_PER_DAY = 12;

    /** @return array{recipients: int, sent_at: string} */
    public function notify(Agency $agency, Brand $brand, Wave $wave, User $actor): array
    {
        $waveKey = 'portal:notify:wave:'.$wave->id;
        $brandKey = 'portal:notify:brand:'.$brand->id;

        $result = DB::transaction(function () use ($agency, $brand, $wave, $actor, $waveKey, $brandKey): array {
            // The wave row is the lock: two presses at the same moment are two requests in a line.
            Wave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            if (! WaveClientShare::query()->where('wave_id', $wave->id)->exists()) {
                throw ClientSharingViolation::nothingShared();
            }
            $ids = ClientPerson::query()->where('brand_id', $brand->id)->whereIn('status', [ClientPerson::STATUS_INVITED, ClientPerson::STATUS_ACTIVE])->orderBy('id')->get(['id'])->map(static fn (ClientPerson $p): int => $p->id)->values()->all();
            if ($ids === []) {
                throw ClientSharingViolation::noRecipients();
            }
            if (RateLimiter::tooManyAttempts($waveKey, 1) || RateLimiter::tooManyAttempts($brandKey, self::BRAND_PER_DAY)) {
                throw ClientSharingViolation::tooOften();
            }
            RateLimiter::hit($waveKey, self::WAVE_WINDOW_SECONDS);
            RateLimiter::hit($brandKey, 86400);

            $row = ClientNotification::query()->create([
                'agency_id' => $agency->id, 'brand_id' => $brand->id, 'wave_id' => $wave->id, 'sent_by_user_id' => $actor->id,
                'recipients' => count($ids), 'skipped' => 0, 'sent_at' => now(),
            ]);
            Audit::log(
                action: AuditAction::ClientNotified,
                actor: $actor,
                subject: $wave,
                after: ['wave' => $wave->ulid, 'recipients' => count($ids)],
            );
            DB::afterCommit(fn () => $this->send($agency, $brand, $row->id, $ids));

            return ['recipients' => count($ids), 'sent_at' => $row->sent_at->toIso8601String()];
        });

        return $result;
    }

    /** @param array<int, int> $ids */
    private function send(Agency $agency, Brand $brand, int $rowId, array $ids): void
    {
        $skipped = 0;
        $portal = BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->first();
        $url = $portal === null ? null : BrandPortalAddress::url($portal->public_key);
        foreach ($ids as $id) {
            try {
                $person = ClientPerson::query()->withoutGlobalScopes()->find($id);
                if ($person === null || $person->isRemoved() || $url === null) {
                    $skipped++;

                    continue;
                }
                PortalMailer::send($person->getAttributeValue('email'), new ClientWorkReadyMail($agency->name, $brand->name, $url, PortalLocale::for($person, $brand)));
            } catch (Throwable $e) {
                $skipped++;
                Log::warning('portal.notify.failed', ['exception' => $e::class]);
            }
        }
        if ($skipped > 0) {
            ClientNotification::query()->withoutGlobalScopes()->whereKey($rowId)->update(['skipped' => $skipped]);
        }
    }
}
