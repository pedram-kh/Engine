<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Strategy\Mail\ClientActivityMail;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * PL-5.1 S10 (ruling 14): what an agency user is told when the brand's people answer or comment, and when a creator answer could not
 * move a card that is already past Selected.
 *
 * WHO: the user who created the wave, whoever sent THAT item to the client, and anyone already in that thread (an agency author of a
 * comment under the item); if that set is empty, every admin and manager of the agency. Only active members. The person who did the
 * thing is never an agency user here (a client answered), so nobody is skipped.
 *
 * WHAT: an in-app row per recipient ({@see NotificationService::notify()}, which honours the `in_app` preference) with a data bag of
 * IDS AND CODES ONLY (wave, brand, market, item, a status word): never a name, a reason or a comment. An e-mail per recipient, behind
 * the recipient's `email` preference, at most ONE per recipient and wave in {@see self::MAIL_WINDOW_MINUTES} minutes: an atomic
 * conditional update on `agency_activity_mail_marks` decides who sends, so two answers in a burst send one e-mail. The e-mail names
 * the brand and the wave and carries a link; it never carries text a client wrote.
 *
 * WHEN: after the commit, by the listeners the service provider registers; a failure here is reported and never fails the answer.
 * The client gets NO automatic e-mail (ruling 15): nothing in this class addresses a client person.
 */
final class ClientActivityNotifier
{
    public const int MAIL_WINDOW_MINUTES = 30;

    public function __construct(private readonly NotificationService $notifications) {}

    /** A client answer (or the undo of one). An answer an agency user recorded on the client's behalf is not news to the agency. */
    public function answered(WaveClientAnswer $answer, Wave $wave): void
    {
        if ($answer->by_kind !== WaveClientAnswer::BY_CLIENT) {
            return;
        }
        $market = $answer->market_id === null ? null : WaveMarket::query()->whereKey($answer->market_id)->first();
        $item = $this->itemUlid($answer);
        $this->deliver(
            $wave,
            NotificationType::WaveClientAnswerRecorded,
            $this->recipients($wave, $this->senderOf($answer), $this->threadAuthors($wave, $this->itemFilterOf($answer))),
            ['wave_ulid' => $wave->ulid, 'brand_ulid' => $this->brandUlid($wave), 'market' => $market?->ulid, 'subject' => (string) $answer->subject_kind, 'item' => $item, 'status' => (string) $answer->status, 'person' => $this->personUlid($answer->client_person_id)],
        );
    }

    public function commented(WaveClientComment $comment, Wave $wave): void
    {
        if ($comment->author_kind !== 'client') {
            return;
        }
        $root = $comment->parent_id === null ? $comment : WaveClientComment::query()->find($comment->parent_id);
        if ($root === null) {
            return;
        }
        $market = $root->market_id === null ? null : WaveMarket::query()->whereKey($root->market_id)->first();
        $this->deliver(
            $wave,
            NotificationType::WaveClientCommentPosted,
            $this->recipients($wave, $this->senderOfComment($root), $this->threadAuthors($wave, $this->itemFilterOfComment($root), $root->id)),
            ['wave_ulid' => $wave->ulid, 'brand_ulid' => $this->brandUlid($wave), 'market' => $market?->ulid, 'anchor' => (string) $root->anchor_kind, 'subject' => $this->subjectOfComment($root), 'item' => $this->itemOfComment($root), 'comment_ulid' => $comment->ulid, 'is_reply' => $comment->parent_id !== null, 'person' => $this->personUlid($comment->client_person_id), 'block_kind' => $root->block_kind, 'block_ref' => $root->block_ref, 'picture_kind' => $root->picture_kind],
        );
    }

    /** The warning of ruling 9: a client's creator answer, and the card is past Selected, so it did not move. */
    public function cardNotMoved(WaveClientAnswer $answer, Wave $wave, string $code): void
    {
        if ($answer->by_kind !== WaveClientAnswer::BY_CLIENT) {
            return;
        }
        $market = $answer->market_id === null ? null : WaveMarket::query()->whereKey($answer->market_id)->first();
        $slot = $this->itemUlid($answer);
        $recipients = $this->recipients($wave, $this->senderOf($answer), $this->threadAuthors($wave, $this->itemFilterOf($answer)));

        Audit::log(
            action: AuditAction::WaveClientCardNotMoved,
            subject: $wave,
            agencyId: $wave->agency_id,
            metadata: ['wave' => $wave->ulid, 'market' => $market?->ulid, 'subject' => 'creator', 'item' => $slot, 'cause' => $code],
        );
        $this->deliver(
            $wave,
            NotificationType::WaveClientCardNotMoved,
            $recipients,
            ['wave_ulid' => $wave->ulid, 'brand_ulid' => $this->brandUlid($wave), 'market' => $market?->ulid, 'item' => $slot, 'code' => $code, 'person' => $this->personUlid($answer->client_person_id)],
            mail: false,
        );
    }

    /**
     * @param  list<User>  $recipients
     * @param  array<string, mixed>  $data  ids and codes only
     */
    private function deliver(Wave $wave, NotificationType $type, array $recipients, array $data, bool $mail = true): void
    {
        $brand = Brand::query()->whereKey($wave->brand_id)->first();
        foreach ($recipients as $user) {
            $this->notifications->notify(recipient: $user, type: $type, subject: $wave, data: $data);
            if (! $mail || $brand === null || $user->email === '' || ! $this->notifications->isEmailEnabled($user, $type)) {
                continue;
            }
            if (! $this->claimMail($user, $wave)) {
                continue;
            }
            Mail::to($user->email)->locale($user->mailLocale())->queue(new ClientActivityMail(
                recipientName: $user->name,
                brandName: $brand->name,
                waveName: $wave->name,
                actionUrl: rtrim((string) config('app.frontend_main_url', 'http://127.0.0.1:5173'), '/').'/brands/'.$brand->ulid.'/waves/'.$wave->ulid.'/strategy',
            ));
        }
    }

    /**
     * One e-mail per recipient and wave in the window: true for the one caller that wins. The update is conditional on the mark being
     * older than the window, so two answers in the same second cannot both pass; a first mail inserts the mark (the unique key makes
     * the loser of a race fail, which reads as "someone else sends").
     */
    private function claimMail(User $user, Wave $wave): bool
    {
        $now = now();
        $took = DB::table('agency_activity_mail_marks')->where('user_id', $user->id)->where('wave_id', $wave->id)
            ->where('last_emailed_at', '<=', $now->copy()->subMinutes(self::MAIL_WINDOW_MINUTES))
            ->update(['last_emailed_at' => $now, 'updated_at' => $now]);
        if ($took > 0) {
            return true;
        }
        if (DB::table('agency_activity_mail_marks')->where('user_id', $user->id)->where('wave_id', $wave->id)->exists()) {
            return false;
        }
        try {
            DB::table('agency_activity_mail_marks')->insert(['user_id' => $user->id, 'wave_id' => $wave->id, 'last_emailed_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        } catch (QueryException) {
            return false;
        }

        return true;
    }

    /**
     * @param  list<int>  $senderIds
     * @param  list<int>  $participantIds
     * @return list<User>
     */
    private function recipients(Wave $wave, array $senderIds, array $participantIds): array
    {
        $ids = array_values(array_unique(array_filter([(int) $wave->created_by_user_id, ...$senderIds, ...$participantIds])));
        $active = $ids === [] ? [] : AgencyMembership::query()->where('agency_id', $wave->agency_id)->whereIn('user_id', $ids)
            ->whereNotNull('accepted_at')->whereNull('deleted_at')->pluck('user_id')->map(static fn ($i): int => (int) $i)->all();
        if ($active !== []) {
            return array_values(User::query()->whereIn('id', $active)->orderBy('id')->get()->all());
        }
        $agency = Agency::query()->whereKey($wave->agency_id)->first();

        return $agency === null ? [] : array_values($agency->notifiableMembers()->all());
    }

    /** @return list<int> */
    private function senderOf(WaveClientAnswer $a): array
    {
        $id = match ((string) $a->subject_kind) {
            'concept' => DB::table('wave_client_concepts')->where('concept_id', $a->concept_id)->value('put_forward_by_user_id'),
            'creator' => DB::table('wave_client_creators')->where('wave_creator_id', $a->wave_creator_id)->value('put_forward_by_user_id'),
            'script' => DB::table('wave_script_versions')->where('id', $a->script_version_id)->value('sent_by_user_id'),
            default => DB::table('wave_client_shares')->where('wave_id', $a->wave_id)->where('section', $a->section_key)->when($a->market_id === null, static fn ($q) => $q->whereNull('market_id'), static fn ($q) => $q->where('market_id', $a->market_id))->value('shared_by_user_id'),
        };

        return $id === null ? [] : [(int) $id];
    }

    /** @return list<int> */
    private function senderOfComment(WaveClientComment $root): array
    {
        $id = null;
        if ($root->concept_id !== null) {
            $id = DB::table('wave_client_concepts')->where('concept_id', $root->concept_id)->value('put_forward_by_user_id');
        } elseif ($root->script_version_id !== null) {
            $id = DB::table('wave_script_versions')->where('id', $root->script_version_id)->value('sent_by_user_id');
        } elseif ($root->wave_creator_id !== null) {
            $id = DB::table('wave_client_creators')->where('wave_creator_id', $root->wave_creator_id)->value('put_forward_by_user_id');
        } elseif ($root->section_key !== null) {
            $id = DB::table('wave_client_shares')->where('wave_id', $root->wave_id)->where('section', $root->section_key)->when($root->market_id === null, static fn ($q) => $q->whereNull('market_id'), static fn ($q) => $q->where('market_id', $root->market_id))->value('shared_by_user_id');
        }

        return $id === null ? [] : [(int) $id];
    }

    /** @return array{col: string, value: mixed} */
    private function itemFilterOf(WaveClientAnswer $a): array
    {
        return match ((string) $a->subject_kind) {
            'concept' => ['col' => 'concept_id', 'value' => $a->concept_id],
            'creator' => ['col' => 'wave_creator_id', 'value' => $a->wave_creator_id],
            'script' => ['col' => 'script_id', 'value' => $a->script_id],
            default => ['col' => 'section_key', 'value' => $a->section_key],
        };
    }

    /** @return array{col: string, value: mixed} */
    private function itemFilterOfComment(WaveClientComment $root): array
    {
        return match (true) {
            $root->concept_id !== null => ['col' => 'concept_id', 'value' => $root->concept_id],
            $root->script_id !== null => ['col' => 'script_id', 'value' => $root->script_id],
            $root->wave_creator_id !== null => ['col' => 'wave_creator_id', 'value' => $root->wave_creator_id],
            default => ['col' => 'section_key', 'value' => $root->section_key],
        };
    }

    /**
     * The agency authors already in the item's threads (for a comment: in THIS thread).
     *
     * @param  array{col: string, value: mixed}  $filter
     * @return list<int>
     */
    private function threadAuthors(Wave $wave, array $filter, ?int $rootId = null): array
    {
        if ($filter['value'] === null) {
            return [];
        }
        $q = WaveClientComment::query()->where('wave_id', $wave->id)->where('author_kind', 'agency')->whereNotNull('author_user_id');
        if ($rootId !== null) {
            $q->where(static fn ($w) => $w->where('id', $rootId)->orWhere('parent_id', $rootId));
        } else {
            $q->where($filter['col'], $filter['value']);
        }

        return array_values($q->pluck('author_user_id')->map(static fn ($i): int => (int) $i)->unique()->all());
    }

    private function itemUlid(WaveClientAnswer $a): ?string
    {
        return match ((string) $a->subject_kind) {
            'concept' => DB::table('wave_concepts')->where('id', $a->concept_id)->value('ulid'),
            'creator' => DB::table('wave_creators')->where('id', $a->wave_creator_id)->value('ulid'),
            'script' => DB::table('wave_scripts')->where('id', $a->script_id)->value('ulid'),
            default => (string) $a->section_key,
        };
    }

    private function subjectOfComment(WaveClientComment $c): string
    {
        return match (true) {
            $c->concept_id !== null => 'concept',
            $c->script_id !== null => 'script',
            $c->wave_creator_id !== null => 'creator',
            default => 'section',
        };
    }

    /** The ulid of what the comment hangs on (a concept, script or creator slot), or the section key. */
    private function itemOfComment(WaveClientComment $c): ?string
    {
        $v = match (true) {
            $c->concept_id !== null => DB::table('wave_concepts')->where('id', $c->concept_id)->value('ulid'),
            $c->script_id !== null => DB::table('wave_scripts')->where('id', $c->script_id)->value('ulid'),
            $c->wave_creator_id !== null => DB::table('wave_creators')->where('id', $c->wave_creator_id)->value('ulid'),
            default => $c->section_key,
        };

        return $v === null ? null : (string) $v;
    }

    /** The ulid of the client person (an id, never a name: the name is read when the row is shown). */
    private function personUlid(?int $id): ?string
    {
        $ulid = $id === null ? null : DB::table('client_people')->where('id', $id)->value('ulid');

        return $ulid === null ? null : (string) $ulid;
    }

    private function brandUlid(Wave $wave): ?string
    {
        $ulid = DB::table('brands')->where('id', $wave->brand_id)->value('ulid');

        return $ulid === null ? null : (string) $ulid;
    }
}
