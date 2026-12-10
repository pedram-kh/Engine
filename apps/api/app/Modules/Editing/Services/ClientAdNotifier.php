<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Mail\ClientAdFeedbackMail;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Portal\Mail\ClientAdsReadyMail;
use App\Modules\Portal\Mail\PortalMailer;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\PortalLocale;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * PL-8 Part 2 (plan §9): every message of client ad review, in one place. Always called AFTER the commit, and every one reads its rows
 * again by id and checks `client_ad_review_enabled` again (a flag switched off in between sends nothing). A failure is logged by class
 * name only and never reaches the request that caused it.
 *
 *  - batch sent / sent again: a MAIL to every person of the brand whose access is not removed (invited or active, not erased), at the
 *    person's language. No bell (the portal has none, RQ9). Fixed text: the agency's name, the batch's name, the number of ads, the
 *    plain portal link to the Ads tab. Never the batch's note (Q4).
 *  - Submit: the agency's bell and mail to the sender, the wave's creator and the agency's admins and managers (active members); the
 *    mail at most ONCE per recipient and batch in 30 minutes (an atomic cache key; a lost key can only cause one extra mail).
 *  - a card a batch could not move: the bell to the same people, no mail.
 * No reminder mail (R8). Every mail is SENT, never queued, so no address is written to `jobs`. Data bags: ulids and counts only.
 */
final class ClientAdNotifier
{
    public const int MAIL_WINDOW_MINUTES = 30;

    public function __construct(private readonly NotificationService $notifications) {}

    /** The batch was sent (`again` false) or sent again (`again` true): one mail per person of the brand. */
    public function batchSent(int $batchId, bool $again): void
    {
        try {
            $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($batchId)->first();
            if ($batch === null || $batch->state !== ClientAdBatch::SENT || ! ClientAdReviewEnabled::active()) {
                return;
            }
            $brand = Brand::withTrashed()->withoutGlobalScopes()->whereKey($batch->brand_id)->first();
            $portal = BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $batch->brand_id)->first();
            $base = $portal === null ? null : BrandPortalAddress::url($portal->public_key);
            if ($brand === null || $brand->trashed()) {
                return;
            }
            if ($base === null) {
                // No portal address (`portal.url` unset, or the brand has no portal): no link to send. A code only, never a value.
                Log::warning('client_ads.mail_skipped', ['reason' => 'no_portal_address']);

                return;
            }
            $agency = (string) Agency::query()->withoutGlobalScopes()->whereKey($batch->agency_id)->value('name');
            $count = $again
                ? ClientAdWall::currentItems($batch)->count()
                : ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->whereNull('superseded_at')->count();
            $people = ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)
                ->whereIn('status', [ClientPerson::STATUS_INVITED, ClientPerson::STATUS_ACTIVE])->whereNull('erased_at')->orderBy('id')->get();
        } catch (Throwable $e) {
            Log::warning('client_ads.mail_failed', ['exception' => $e::class]);

            return;
        }
        foreach ($people as $person) {
            try {
                PortalMailer::send($person->getAttributeValue('email'), new ClientAdsReadyMail(
                    agencyName: self::mailSafe($agency),
                    batchName: self::mailSafe($batch->name),
                    count: $count,
                    portalUrl: $base.'/ads',
                    again: $again,
                    locale: PortalLocale::for($person, $brand),
                ));
            } catch (Throwable $e) {
                Log::warning('client_ads.mail_failed', ['exception' => $e::class]);
            }
        }
    }

    /** The brand submitted a sending: the agency's bell and (at most once per 30 minutes per recipient and batch) mail. */
    public function submitted(int $submissionId): void
    {
        try {
            $s = ClientAdSubmission::query()->withoutGlobalScopes()->whereKey($submissionId)->first();
            $batch = $s === null ? null : ClientAdBatch::query()->withoutGlobalScopes()->whereKey($s->batch_id)->first();
            if ($s === null || $batch === null || ! ClientAdReviewEnabled::active()) {
                return;
            }
            $wave = Wave::query()->withoutGlobalScopes()->whereKey($batch->wave_id)->first();
            $brand = Brand::withTrashed()->withoutGlobalScopes()->whereKey($batch->brand_id)->first();
            if ($wave === null || $brand === null) {
                return;
            }
            $data = ['batch' => $batch->ulid, 'wave_ulid' => $wave->ulid, 'brand_ulid' => $brand->ulid, 'approved' => $s->approved_count, 'changes' => $s->changes_count];
            $url = rtrim((string) config('app.frontend_main_url', 'http://127.0.0.1:5173'), '/').'/brands/'.$brand->ulid.'/waves/'.$wave->ulid;
            $recipients = $this->agencyPeople($batch, $wave);
        } catch (Throwable $e) {
            Log::warning('client_ads.notify_failed', ['exception' => $e::class]);

            return;
        }
        foreach ($recipients as $user) {
            try {
                $this->notifications->notify(recipient: $user, type: NotificationType::ClientAdBatchSubmitted, subject: $wave, data: $data);
                if ($user->email === '' || ! $this->notifications->isEmailEnabled($user, NotificationType::ClientAdBatchSubmitted)) {
                    continue;
                }
                if (! Cache::add('client-ad-feedback-mail:'.$user->id.':'.$batch->id, 1, now()->addMinutes(self::MAIL_WINDOW_MINUTES))) {
                    continue;
                }
                Mail::to($user->email)->locale($user->mailLocale())->send(new ClientAdFeedbackMail(
                    recipientName: $user->name,
                    brandName: self::mailSafe($brand->name),
                    batchName: self::mailSafe($batch->name),
                    approved: $s->approved_count,
                    changes: $s->changes_count,
                    actionUrl: $url,
                ));
            } catch (Throwable $e) {
                Log::warning('client_ads.notify_failed', ['exception' => $e::class]);
            }
        }
    }

    /** A batch could not move a creator's card (moved by hand out of In edits): the agency's bell, no mail. */
    public function cardNotMoved(int $batchId, string $slotUlid): void
    {
        try {
            $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($batchId)->first();
            $wave = $batch === null ? null : Wave::query()->withoutGlobalScopes()->whereKey($batch->wave_id)->first();
            if ($batch === null || $wave === null || ! ClientAdReviewEnabled::active()) {
                return;
            }
            $brandUlid = Brand::withTrashed()->withoutGlobalScopes()->whereKey($batch->brand_id)->value('ulid');
            foreach ($this->agencyPeople($batch, $wave) as $user) {
                $this->notifications->notify(recipient: $user, type: NotificationType::ClientAdBatchCardNotMoved, subject: $wave,
                    data: ['batch' => $batch->ulid, 'wave_ulid' => $wave->ulid, 'brand_ulid' => $brandUlid, 'wave_creator' => $slotUlid]);
            }
        } catch (Throwable $e) {
            Log::warning('client_ads.notify_failed', ['exception' => $e::class]);
        }
    }

    /**
     * A name typed by a person, made safe for a Markdown mail: letters, digits, spaces and plain punctuation only, so a name can never
     * become a link, an image or a heading in the mail. At most 80 characters.
     */
    public static function mailSafe(string $text): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N} .,\'&+-]/u', '', $text)));

        return mb_substr($clean === '' ? '—' : $clean, 0, 80);
    }

    /**
     * The sender, the wave's creator, and the agency's admins and managers: active members only, each once.
     *
     * @return Collection<int, User>
     */
    private function agencyPeople(ClientAdBatch $batch, Wave $wave): Collection
    {
        $ids = AgencyMembership::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('agency_id', $batch->agency_id)
            ->whereNotNull('accepted_at')->whereNull('deleted_at')
            ->where(static function ($q) use ($batch, $wave): void {
                $q->whereIn('role', [AgencyRole::AgencyAdmin->value, AgencyRole::AgencyManager->value])
                    ->orWhereIn('user_id', array_values(array_filter([(int) $batch->sent_by_user_id, (int) $wave->created_by_user_id])));
            })
            ->where('role', '!=', AgencyRole::AgencyEditor->value)
            ->pluck('user_id')->unique()->all();

        return User::query()->whereIn('id', $ids)->orderBy('id')->get();
    }
}
