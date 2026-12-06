<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Portal\Questionnaire\Mail\QuestionnaireActivityMail;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaire;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * PL-6X.1 ruling 4: what the agency is told when the brand's people submit the questionnaire, and when they change it after submitting.
 *
 * WHO: every admin and manager of the agency (`Agency::notifiableMembers()`), in-app and by e-mail by their OWN preferences
 * ({@see NotificationService::notify()} honours `in_app`; {@see NotificationService::isEmailEnabled()} the e-mail).
 * WHAT: a data bag of ids and codes only (brand, questionnaire, a person's ulid): never an answer, a file name or an address. The e-mail
 * names the brand and links to the answers page.
 * WHEN: a SUBMIT always tells everyone (it happens once). A CHANGE after submit, or a client's COMMENT, is batched as in PL-5: one in-app row and one e-mail per
 * recipient and brand in {@see self::WINDOW_MINUTES} minutes, decided by an atomic conditional update on `brand_questionnaire_marks`.
 * A submit also sets the mark, so a change a minute later does not tell them again.
 */
final class QuestionnaireNotifier
{
    public const int WINDOW_MINUTES = 30;

    public function __construct(private readonly NotificationService $notifications) {}

    public function submitted(BrandQuestionnaire $questionnaire, ?string $personUlid): void
    {
        $this->deliver($questionnaire, NotificationType::QuestionnaireSubmitted, $personUlid, always: true);
    }

    public function changedAfterSubmit(BrandQuestionnaire $questionnaire, ?string $personUlid): void
    {
        $this->deliver($questionnaire, NotificationType::QuestionnaireChangedAfterSubmit, $personUlid, always: false);
    }

    /** A client person commented or replied on an answer: the agency is told, batched like a change after submit. The question key is a code. */
    public function commented(BrandQuestionnaire $questionnaire, ?string $personUlid, string $questionKey): void
    {
        $this->deliver($questionnaire, NotificationType::QuestionnaireCommentPosted, $personUlid, always: false, questionKey: $questionKey);
    }

    /** Where every questionnaire mail and notification leads: the brand's answers page in Client files (never `/brands/{ulid}`). */
    public static function answersUrl(string $brandUlid): string
    {
        return rtrim((string) config('app.frontend_main_url', 'http://127.0.0.1:5173'), '/').'/brands/'.$brandUlid.'/questionnaire';
    }

    private function deliver(BrandQuestionnaire $q, NotificationType $type, ?string $personUlid, bool $always, ?string $questionKey = null): void
    {
        $brand = Brand::withTrashed()->whereKey($q->brand_id)->first();
        $agency = Agency::query()->whereKey($q->agency_id)->first();
        if ($brand === null || $agency === null) {
            return;
        }
        foreach ($agency->notifiableMembers() as $user) {
            if (! $this->claim($user->id, $brand->id, $always)) {
                continue;
            }
            $this->notifications->notify(
                recipient: $user,
                type: $type,
                subject: $q,
                data: ['brand_ulid' => $brand->ulid, 'questionnaire_ulid' => $q->ulid, 'person' => $personUlid] + ($questionKey === null ? [] : ['question' => $questionKey]),
            );
            if ($user->email === '' || ! $this->notifications->isEmailEnabled($user, $type)) {
                continue;
            }
            Mail::to($user->email)->locale($user->mailLocale())->queue(new QuestionnaireActivityMail(
                recipientName: $user->name,
                brandName: $brand->name,
                kind: match ($type) {
                    NotificationType::QuestionnaireChangedAfterSubmit => 'changed',
                    NotificationType::QuestionnaireCommentPosted => 'comment',
                    default => 'submitted',
                },
                actionUrl: self::answersUrl($brand->ulid),
            ));
        }
    }

    /**
     * True for the one caller that may notify this recipient now. A submit (`always`) notifies and moves the mark to now. A change
     * notifies only when the mark is older than the window: the update is conditional, so two changes in the same second cannot both pass;
     * a first change inserts the mark (the unique key makes the loser of a race read as "someone else notifies").
     */
    private function claim(int $userId, int $brandId, bool $always): bool
    {
        $now = now();
        $table = DB::table('brand_questionnaire_marks');
        $row = (clone $table)->where('user_id', $userId)->where('brand_id', $brandId);
        if ($always) {
            $set = ['last_notified_at' => $now, 'last_emailed_at' => $now, 'updated_at' => $now];
            if ($row->update($set) > 0) {
                return true;
            }
        } else {
            $took = (clone $row)->where('last_notified_at', '<=', $now->copy()->subMinutes(self::WINDOW_MINUTES))
                ->update(['last_notified_at' => $now, 'last_emailed_at' => $now, 'updated_at' => $now]);
            if ($took > 0) {
                return true;
            }
            if ((clone $row)->exists()) {
                return false;
            }
        }
        try {
            DB::table('brand_questionnaire_marks')->insert(['user_id' => $userId, 'brand_id' => $brandId, 'last_notified_at' => $now, 'last_emailed_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        } catch (QueryException) {
            return $always;
        }

        return true;
    }
}
